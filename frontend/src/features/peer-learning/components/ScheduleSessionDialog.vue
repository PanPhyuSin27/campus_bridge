<template>
  <dialog
    ref="dialog"
    class="booking-dialog"
    aria-labelledby="schedule-session-title"
    @close="handleNativeClose"
    @cancel.prevent="close"
  >
    <section class="dialog-shell">
      <header class="dialog-heading">
        <div>
          <p class="dialog-eyebrow">MENTOR CENTER · SESSION</p>
          <h2 id="schedule-session-title">Schedule Session</h2>
        </div>
        <BaseButton variant="ghost" aria-label="Close schedule session" :disabled="propose.isPending.value" @click="close">
          <X :size="20" aria-hidden="true" />
        </BaseButton>
      </header>

      <div class="dialog-content">
        <BaseEmptyState
          v-if="matchesLoading"
          title="Loading accepted learners..."
          description="Learners waiting for a session will appear here."
        />
        <div v-else-if="matchesError" class="error-state" role="alert">
          <strong>Accepted learners could not be loaded.</strong>
          <p>{{ loadErrorMessage }}</p>
          <BaseButton variant="outline" size="sm" @click="matchesQuery.refetch()">Try again</BaseButton>
        </div>
        <BaseEmptyState
          v-else-if="matches.length === 0"
          title="No learners available to schedule"
          description="Only accepted learners without a pending or confirmed session can be scheduled."
        />
        <template v-else>
          <div class="form-field">
            <span class="field-label">Accepted learners</span>
            <p class="field-hint">
              Select every learner joining this session. One learner schedules an individual session;
              several schedule the same group session.
            </p>
            <div class="learner-options">
              <label v-for="m in matches" :key="m.id" class="learner-row">
                <input
                  type="checkbox"
                  :value="m.id"
                  :checked="selectedMatchIds.includes(m.id)"
                  @change="toggleMatch(m.id, ($event.target as HTMLInputElement).checked)"
                />
                <span class="learner-name">{{ m.peer_learning_request?.learner?.name ?? 'Learner' }}</span>
                <span v-if="m.peer_learning_request?.topic_title" class="learner-topic">
                  {{ m.peer_learning_request.topic_title }}
                </span>
              </label>
            </div>
            <p v-if="selectionError" class="field-error" role="alert">{{ selectionError }}</p>
          </div>

          <div class="form-grid">
            <div class="form-field">
              <label class="field-label" for="schedule-date">Date</label>
              <input
                id="schedule-date"
                :value="date"
                type="date"
                class="field-control"
                :min="todayDate"
                @change="onDateChange(($event.target as HTMLInputElement).value)"
              />
            </div>
            <div class="form-field">
              <label class="field-label" for="schedule-time">Start time</label>
              <select
                id="schedule-time"
                :value="startTime"
                class="field-control"
                :disabled="!timeOptions.length"
                @change="startTime = ($event.target as HTMLSelectElement).value"
              >
                <option value="" disabled>
                  {{ date ? 'Select a time' : 'Select a date first' }}
                </option>
                <option v-for="option in timeOptions" :key="option.value" :value="option.value">
                  {{ option.label }}
                </option>
              </select>
            </div>
            <div class="form-field">
              <label class="field-label" for="schedule-duration">Duration (minutes)</label>
              <input
                id="schedule-duration"
                v-model.number="duration"
                type="number"
                min="1"
                max="480"
                class="field-control"
              />
            </div>
            <div class="form-field">
              <label class="field-label" for="schedule-mode">Mode</label>
              <select id="schedule-mode" v-model="mode" class="field-control">
                <option v-for="option in modeOptions" :key="option.value" :value="option.value">
                  {{ option.label }}
                </option>
              </select>
            </div>
          </div>

          <p v-if="availabilityHint" class="field-hint">{{ availabilityHint }}</p>
          <p v-if="validationError" class="field-error" role="alert">{{ validationError }}</p>
          <p v-if="propose.isError.value" class="error-message" role="alert">
            {{ proposeErrorMessage }}
          </p>

          <div class="dialog-actions">
            <BaseButton variant="outline" :disabled="propose.isPending.value" @click="close">Cancel</BaseButton>
            <BaseButton :disabled="!canSubmit" @click="submit">
              {{ propose.isPending.value ? 'Proposing...' : 'Propose Session' }}
            </BaseButton>
          </div>
        </template>
      </div>
    </section>
  </dialog>
</template>

<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { X } from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import { useAvailableMatches, useProposeMentoringSession } from '../queries/useMentoringBooking'
import { getPeerLearningApiErrorMessage } from '../utils/apiErrorMessage'
import type { BookingMode, AvailableMatch } from '../interfaces/mentoringBooking.interface'
import { formatTime } from '@/features/mentor-discovery/utils/format'

const props = defineProps<{
  mentorPostId: number | null
  /** When opened from one learner's row, preselect exactly that match. */
  preselectedMatchId?: number | null
}>()
const emit = defineEmits<{ (e: 'close'): void }>()

/** Asia/Yangon offset. Availability windows and the API are defined in this zone. */
const YANGON_OFFSET_MS = 6.5 * 60 * 60 * 1000

const dialog = ref<HTMLDialogElement | null>(null)
const selectedMatchIds = ref<number[]>([])
const date = ref('')
const startTime = ref('')
const duration = ref<number>(60)
const mode = ref<BookingMode>('online')
const selectionError = ref('')
const validationError = ref('')

/**
 * Ticking clock (ms) so start-time options and the selected value are
 * re-evaluated while the dialog stays open. A slot that becomes past is
 * dropped and any now-invalid selection is cleared.
 */
const NOW_REFRESH_MS = 1000
const nowMs = ref(Date.now())
let nowTimer: ReturnType<typeof setInterval> | null = null

const matchesQuery = useAvailableMatches(() => props.mentorPostId)
const matches = computed<AvailableMatch[]>(() => matchesQuery.data.value?.matches ?? [])

// Learner-specific scheduling preselects the correct match exactly once. Later
// query refetches must not overwrite the mentor's own selection.
let preselectApplied = false

watch(
  matches,
  (list) => {
    const target = props.preselectedMatchId ?? null

    if (target === null) return

    if (!preselectApplied) {
      if (!list.some((match) => match.id === target)) return
      preselectApplied = true
      selectedMatchIds.value = [target]
      return
    }

    // The preselected match became ineligible while the dialog was open (for
    // example it was cancelled in another session). Drop it from the selection
    // and surface the reason instead of submitting an invalid payload.
    const stillEligible = list.some((match) => match.id === target)

    if (!stillEligible && selectedMatchIds.value.includes(target)) {
      selectedMatchIds.value = selectedMatchIds.value.filter((id) => id !== target)
      selectionError.value = 'The selected learner is no longer eligible for this session.'
    }
  },
  { immediate: true },
)
const availabilityWindows = computed(() => matchesQuery.data.value?.meta?.availability_slots ?? [])
const matchesLoading = computed(() => matchesQuery.isPending.value)
const matchesError = computed(() => matchesQuery.isError.value)
const loadErrorMessage = computed(() =>
  getPeerLearningApiErrorMessage(matchesQuery.error.value, 'load accepted learners'),
)

const propose = useProposeMentoringSession()
const proposeErrorMessage = computed(() =>
  getPeerLearningApiErrorMessage(propose.error.value, 'propose the session'),
)

/** Today's date in Yangon — the smallest date a future session can use. */
const todayDate = computed(() => {
  const nowInYangon = new Date(Date.now() + YANGON_OFFSET_MS)
  return nowInYangon.toISOString().slice(0, 10)
})

/** The modes this post actually supports, so the server never has to reject one. */
const modeOptions = computed<Array<{ value: BookingMode; label: string }>>(() => {
  const postMode = matches.value[0]?.mentor_post?.teaching_mode
  const options: Array<{ value: BookingMode; label: string }> = []
  if (!postMode || postMode === 'online' || postMode === 'both') {
    options.push({ value: 'online', label: 'Online' })
  }
  if (postMode === 'in_person' || postMode === 'both') {
    options.push({ value: 'in_person', label: 'In person' })
  }
  return options
})

const timeOptions = computed<Array<{ value: string; label: string }>>(() => {
  if (!date.value) return []
  const windows = availabilityWindows.value
  if (windows.length === 0) return []

  const values = new Set<string>()
  const [year, month, day] = date.value.split('-').map(Number)
  for (const slot of windows) {
    if (!slot.start_date || !slot.end_date || !slot.start_time || !slot.end_time) continue
    if (date.value < slot.start_date || date.value > slot.end_date) continue
    const [startHour, startMinute] = slot.start_time.split(':').map(Number)
    const [endHour, endMinute] = slot.end_time.split(':').map(Number)
    if ([startHour, startMinute, endHour, endMinute].some((v) => v === undefined || Number.isNaN(v))) continue
    let cursor = (startHour as number) * 60 + (startMinute as number)
    let end = (endHour as number) * 60 + (endMinute as number)
    // Overnight window: the end time belongs to the next day.
    if (end <= cursor) end += 24 * 60
    while (cursor + duration.value <= end) {
      const h = Math.floor((cursor % (24 * 60)) / 60)
      const m = cursor % 60
      // Exclude start times that are not strictly in the future, using the
      // same Yangon wall-clock basis the submit payload is built from.
      const candidateMs = Date.UTC(
        year as number,
        (month as number) - 1,
        day as number,
        h,
        m,
      ) - YANGON_OFFSET_MS
      if (candidateMs > nowMs.value) {
        values.add(`${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}`)
      }
      cursor += 30
    }
  }

  return [...values].sort().map((value) => ({ value, label: formatTime(value) }))
})

/** Availability windows exposed by the post summary, when the API provides them. */

const selectedTimeValues = computed(() => timeOptions.value.map((option) => option.value))

const availabilityHint = computed(() => {
  if (!availabilityWindows.value.length) {
    return 'This post has no upcoming availability. Update the post\'s availability before scheduling.'
  }
  if (!date.value) return 'Pick a date inside one of the post\'s availability windows shown below.'
  if (timeOptions.value.length === 0) {
    return 'No available future time slots for this date and duration. Please select another date or adjust the duration.'
  }
  return 'Times are Asia/Yangon and fit inside the post\'s availability.'
})

const canSubmit = computed(() =>
  matches.value.length > 0
  && selectedMatchIds.value.length > 0
  && Boolean(date.value)
  && Boolean(startTime.value)
  && selectedTimeValues.value.includes(startTime.value)
  && Number.isInteger(duration.value)
  && duration.value >= 1
  && duration.value <= 480
  && !propose.isPending.value,
)

function toggleMatch(matchId: number, checked: boolean): void {
  selectionError.value = ''
  selectedMatchIds.value = checked
    ? [...new Set([...selectedMatchIds.value, matchId])]
    : selectedMatchIds.value.filter((id) => id !== matchId)
}

function onDateChange(value: string): void {
  date.value = value
  // The previously selected time may not exist on the new date.
  if (!selectedTimeValues.value.includes(startTime.value)) startTime.value = ''
}

/** Convert a Yangon wall-clock date/time into the ISO string the API validates. */
function toIsoString(): string | null {
  if (!date.value || !startTime.value) return null
  const [year, month, day] = date.value.split('-').map(Number)
  const [hour, minute] = startTime.value.split(':').map(Number)
  if ([year, month, day, hour, minute].some((v) => v === undefined || Number.isNaN(v))) return null
  const utcMs = Date.UTC(year as number, (month as number) - 1, day as number, hour as number, minute as number) - YANGON_OFFSET_MS
  return new Date(utcMs).toISOString()
}

function submit(): void {
  selectionError.value = ''
  validationError.value = ''

  if (selectedMatchIds.value.length === 0) {
    selectionError.value = 'Select at least one accepted learner.'
    return
  }
  if (!props.mentorPostId) {
    // Fall back to a selected match's post when the dialog was opened globally.
    const fallbackPostId = matches.value.find((m) => selectedMatchIds.value.includes(m.id))?.mentor_post_id
    if (fallbackPostId === null || fallbackPostId === undefined) {
      validationError.value = 'This learner is not linked to a mentor post.'
      return
    }
  }
  if (!Number.isInteger(duration.value) || duration.value < 1 || duration.value > 480) {
    validationError.value = 'Duration must be between 1 and 480 minutes.'
    return
  }

  const scheduledAt = toIsoString()
  if (!scheduledAt) {
    validationError.value = 'Choose a date and start time.'
    return
  }
  if (new Date(scheduledAt).getTime() <= Date.now()) {
    validationError.value = 'The session must be scheduled in the future.'
    return
  }

  const routeMatchId = matches.value.some((m) => m.id === selectedMatchIds.value[0])
    ? (selectedMatchIds.value[0] as number)
    : (matches.value[0]?.id as number)

  propose.mutate(
    {
      matchId: routeMatchId,
      payload: {
        match_ids: selectedMatchIds.value,
        scheduled_at: scheduledAt,
        duration_minutes: duration.value,
        mode: mode.value,
      },
    },
    { onSuccess: () => close() },
  )
}

function close(): void {
  emit('close')
}

function handleNativeClose(): void {
  emit('close')
}

watch(timeOptions, (options) => {
  // Clear a selection that is no longer offered (date, duration, availability
  // or elapsed-time change).
  if (startTime.value && !options.some((option) => option.value === startTime.value)) {
    startTime.value = ''
  }
})

onMounted(async () => {
  await nextTick()
  if (dialog.value && !dialog.value.open) dialog.value.showModal()
  nowTimer = setInterval(() => {
    nowMs.value = Date.now()
  }, NOW_REFRESH_MS)
})

onUnmounted(() => {
  if (nowTimer !== null) {
    clearInterval(nowTimer)
    nowTimer = null
  }
})
</script>

<style scoped>
.booking-dialog {
  position: fixed;
  inset: 0;
  width: min(640px, calc(100vw - 28px));
  max-width: none;
  height: fit-content;
  /* Never taller than the viewport: content scrolls and the actions stay
     reachable instead of being clipped below the fold. */
  max-height: calc(100dvh - 28px);
  margin: auto;
  padding: 0;
  border: 0;
  border-radius: 16px;
  background: transparent;
  overflow-y: auto;
  overscroll-behavior: contain;
}

.booking-dialog::backdrop {
  background: #17112b75;
  backdrop-filter: blur(6px);
}

.dialog-shell {
  display: grid;
  gap: 16px;
  padding: 20px;
  border-radius: 16px;
  background: #fff;
  box-shadow: 0 24px 70px #21134233;
}

.dialog-heading {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
}

.dialog-heading h2 {
  margin: 0;
  font-size: 20px;
}

.dialog-eyebrow {
  margin: 0 0 4px;
  color: #6a43cc;
  font-size: 10px;
  font-weight: 850;
  letter-spacing: 0.12em;
}

.dialog-content {
  display: grid;
  gap: 14px;
}

.form-field {
  display: grid;
  gap: 6px;
}

.field-label {
  font-weight: 700;
  font-size: 13px;
}

.field-hint {
  margin: 0;
  color: var(--muted);
  font-size: 12px;
}

.field-control {
  width: 100%;
  min-height: 38px;
  box-sizing: border-box;
  padding: 8px 10px;
  border: 1px solid #d8d1e6;
  border-radius: 10px;
  font: inherit;
  background: #fff;
}

.learner-options {
  display: grid;
  gap: 6px;
}

.learner-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  padding: 9px 11px;
  border: 1px solid #eee8fa;
  border-radius: 10px;
  background: #fdfbff;
  cursor: pointer;
}

.learner-name {
  font-weight: 650;
  font-size: 13px;
}

.learner-topic {
  color: var(--muted);
  font-size: 12px;
}

.form-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
}

.field-error {
  margin: 0;
  color: #b4233a;
  font-size: 12px;
}

.error-message {
  margin: 0;
  padding: 9px 11px;
  border: 1px solid #ffd4dc;
  border-radius: 10px;
  background: #fff7f8;
  color: #b4233a;
  font-size: 13px;
}

.error-state {
  color: var(--danger);
}

.dialog-actions {
  display: flex;
  gap: 8px;
  justify-content: flex-end;
  position: sticky;
  bottom: -20px;
  margin: 0 -20px -20px;
  padding: 12px 20px;
  background: #fff;
  border-top: 1px solid #f0ecfa;
  border-radius: 0 0 16px 16px;
}

@media (max-width: 560px) {
  .form-grid {
    grid-template-columns: 1fr;
  }
}
</style>
