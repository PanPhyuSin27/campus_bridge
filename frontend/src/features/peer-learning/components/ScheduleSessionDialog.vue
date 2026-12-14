<template>
  <dialog
    ref="dialog"
    class="booking-dialog"
    aria-labelledby="schedule-session-title"
    @close="handleNativeClose"
    @cancel.prevent
  >
    <section class="dialog-shell">
      <FormDialogHeader
        eyebrow="MENTOR CENTER · SESSION"
        title="Schedule Session"
        title-id="schedule-session-title"
        close-label="Close schedule session"
        :disabled="propose.isPending.value"
        @close="close"
      />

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

          <div class="availability-summary">
            <p class="availability-title">Post availability</p>
            <p v-if="windows.length === 0" class="field-hint">
              This post has no upcoming availability. Update the post's availability before scheduling.
            </p>
            <ul v-else class="availability-dates">
              <li v-for="window in windows" :key="window.startDate + window.startTime">
                {{ formatWindowRange(window) }}
              </li>
            </ul>
            <p v-if="latestEndHint" class="field-hint">Latest end time for this start: {{ latestEndHint }}.</p>
            <p v-else-if="dateRangeHint" class="field-hint">{{ dateRangeHint }}</p>
          </div>

          <div class="form-grid">
            <div class="form-field form-field--wide">
              <label class="field-label" for="schedule-date">Date</label>
              <input
                id="schedule-date"
                :value="date"
                type="date"
                class="field-control"
                :min="dateMin"
                :max="dateMax"
                @change="onDateChange(($event.target as HTMLInputElement).value)"
              />
            </div>
            <div class="form-field">
              <label class="field-label" for="schedule-start-time">Start Time</label>
              <input
                id="schedule-start-time"
                :value="startTime"
                type="time"
                class="field-control"
                :min="earliestStart ?? undefined"
                :max="latestStart ?? undefined"
                :disabled="!date"
                @input="onStartTimeInput(($event.target as HTMLInputElement).value)"
              />
            </div>
            <div class="form-field">
              <label class="field-label" for="schedule-end-time">End Time</label>
              <input
                id="schedule-end-time"
                :value="endTime"
                type="time"
                class="field-control"
                :min="startTime || undefined"
                :max="latestEnd ?? undefined"
                :disabled="!startTime"
                @input="onEndTimeInput(($event.target as HTMLInputElement).value)"
              />
            </div>
            <div class="form-field form-field--wide">
              <label class="field-label" for="schedule-mode">Mode</label>
              <select id="schedule-mode" v-model="mode" class="field-control">
                <option v-for="option in modeOptions" :key="option.value" :value="option.value">
                  {{ option.label }}
                </option>
              </select>
            </div>
          </div>

          <p v-if="noTimesMessage" class="field-error" role="alert">{{ noTimesMessage }}</p>
          <p v-if="startTimeError" class="field-error" role="alert">{{ startTimeError }}</p>
          <p v-if="endTimeError" class="field-error" role="alert">{{ endTimeError }}</p>
          <p v-if="validationError" class="field-error" role="alert">{{ validationError }}</p>
          <p v-if="propose.isError.value" class="error-message" role="alert">
            {{ proposeErrorMessage }}
          </p>

          <section v-if="preview" class="session-preview" aria-label="Session preview" aria-live="polite">
            <p class="preview-title">
              Session preview
              <span class="preview-kind">{{ selectedMatchIds.length > 1 ? 'Group session' : 'Individual session' }}</span>
            </p>
            <dl class="preview-grid">
              <div><dt>Date</dt><dd>{{ preview.dateLabel }}</dd></div>
              <div><dt>Start</dt><dd>{{ preview.startLabel }}</dd></div>
              <div>
                <dt>End</dt>
                <dd>
                  <template v-if="preview.endTime">
                    {{ formatYangonTime(preview.endTime) }}<template v-if="preview.endsNextDay"> (next day)</template>
                  </template>
                  <template v-else>Not available</template>
                  <span class="preview-zone"> · {{ TIME_ZONE_LABEL }}</span>
                </dd>
              </div>
              <div><dt>Duration</dt><dd>{{ preview.durationLabel }}</dd></div>
              <div><dt>Session type</dt><dd>{{ preview.modeLabel }}</dd></div>
              <div><dt>Learners</dt><dd>{{ preview.learnerLabel }}</dd></div>
            </dl>
            <p v-if="!preview.fitsAvailability && preview.endTime" class="field-error" role="alert">
              This session no longer fits inside the post's availability.
            </p>
          </section>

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
import BaseButton from '@/components/ui/BaseButton.vue'
import FormDialogHeader from '@/components/ui/FormDialogHeader.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import { useAvailableMatches, useProposeMentoringSession } from '../queries/useMentoringBooking'
import { getPeerLearningApiErrorMessage } from '../utils/apiErrorMessage'
import {
  MAX_DURATION_MINUTES,
  MIN_DURATION_MINUTES,
  TIME_ZONE_LABEL,
  availableDateRange,
  dateHasAvailability,
  describeSession,
  durationBetween,
  formatWindowRange,
  formatYangonTime,
  latestEndTime,
  noTimesReason,
  startTimeBounds,
  timeInputValue,
  todayInYangon,
  usableWindows,
  yangonDateTimeToMs,
} from '../utils/sessionAvailability'
import type { BookingMode, AvailableMatch } from '../interfaces/mentoringBooking.interface'

const props = defineProps<{
  mentorPostId: number | null
  /** When opened from one learner's row, preselect exactly that match. */
  preselectedMatchId?: number | null
}>()
const emit = defineEmits<{ (e: 'close'): void }>()

const dialog = ref<HTMLDialogElement | null>(null)
const selectedMatchIds = ref<number[]>([])
const date = ref('')
const startTime = ref('')
/** Picked with the same `<input type="time">` the Mentor Post uses for its end time. */
const endTime = ref('')
const mode = ref<BookingMode>('online')
const selectionError = ref('')
const validationError = ref('')

/**
 * Ticking clock (ms) so the start-time bounds and the selected values are
 * re-evaluated while the dialog stays open: a start that passes is cleared.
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

/** The post's still-usable windows, exactly as the API reports them. */
const windows = computed(() =>
  usableWindows(matchesQuery.data.value?.meta?.availability_slots ?? []))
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
const todayDate = computed(() => todayInYangon(nowMs.value))

/**
 * The date input is restricted to the post's own availability: it cannot go
 * before today, nor outside the first/last day any window covers.
 */
const dateMin = computed(() => {
  const range = availableDateRange(windows.value)
  return range && range.min > todayDate.value ? range.min : todayDate.value
})
const dateMax = computed(() => availableDateRange(windows.value)?.max)

/** Compact statement of the dates the pickers accept, in Myanmar Time. */
const dateRangeHint = computed(() => {
  const min = dateMin.value
  const max = dateMax.value
  if (!max) return ''
  return min === max ? `Available date: ${min}` : `Available dates: ${min} – ${max} (${TIME_ZONE_LABEL})`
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

/**
 * Duration is never typed: it is the picked end time minus the start time.
 * The backend receives this derived number, so the payload shape is unchanged.
 */
const derivedDuration = computed(() => durationBetween(startTime.value, endTime.value))

/**
 * Manual start-time picker bounds: first and last minute the availability
 * windows allow on the chosen date. Empty when the date offers nothing.
 */
const startBounds = computed(() => startTimeBounds(windows.value, date.value))
const earliestStart = computed(() => startBounds.value?.min ?? null)
const latestStart = computed(() => startBounds.value?.max ?? null)

/** Why the typed start time cannot be used (before the end time is considered). */
const startTimeError = computed(() => {
  if (!date.value) return null
  if (!startTime.value) {
    return dateHasAvailability(windows.value, date.value)
      ? 'Choose a start time inside the availability windows listed above.'
      : null
  }
  if (latestEnd.value === null) {
    return 'The start time is outside this post\'s availability on that date. Choose a time inside one of the windows.'
  }
  if (isPast(date.value, startTime.value)) {
    return 'The start time must be in the future.'
  }
  return null
})

/** Start-side message; availability first, so "no availability" is never disguised. */
const noTimesMessage = computed(() =>
  dateHasAvailability(windows.value, date.value)
    ? null
    : noTimesReason(windows.value, date.value, derivedDuration.value))

/** Latest end time the chosen start allows inside its own availability window. */
const latestEnd = computed(() => latestEndTime(windows.value, date.value, startTime.value))

const latestEndHint = computed(() => {
  if (!startTime.value || !latestEnd.value) return ''
  return `${formatYangonTime(latestEnd.value)} (${TIME_ZONE_LABEL})`
})

/**
 * The one reason the picked end time cannot be used, if any. Distinct cases get
 * distinct advice, e.g. an end that crosses the window must be moved back.
 */
const endTimeError = computed(() => {
  if (!startTime.value || startTimeError.value !== null) return null
  if (!endTime.value) {
    return `Choose an end time after ${formatYangonTime(startTime.value)}.`
  }

  const duration = derivedDuration.value
  if (duration === null) {
    return 'End time must be later than the start time.'
  }
  if (duration > MAX_DURATION_MINUTES) {
    return `A session cannot last longer than ${MAX_DURATION_MINUTES} minutes. Choose an earlier end time.`
  }

  const limit = latestEnd.value
  if (!limit) {
    return 'The selected start time is outside this post\'s availability on that date.'
  }

  const endMinutes = endTime.value === '00:00' ? 24 * 60 : Number(endTime.value.slice(0, 2)) * 60 + Number(endTime.value.slice(3, 5))
  const limitMinutes = Number(limit.slice(0, 2)) * 60 + Number(limit.slice(3, 5))

  if (endMinutes > limitMinutes) {
    return `This end time crosses unavailable time. The latest end for this start is ${formatYangonTime(limit)} (${TIME_ZONE_LABEL}); a session must stay inside one availability window.`
  }

  return null
})

const preview = computed(() => describeSession({
  date: date.value,
  startTime: startTime.value,
  endTime: endTime.value,
  mode: mode.value,
  learnerCount: selectedMatchIds.value.length,
  windows: windows.value,
}))

const canSubmit = computed(() => {
  const duration = derivedDuration.value
  return matches.value.length > 0
    && selectedMatchIds.value.length > 0
    && Boolean(date.value)
    && dateHasAvailability(windows.value, date.value)
    && Boolean(startTime.value)
    && startTimeError.value === null
    && Boolean(endTime.value)
    && duration !== null
    && duration >= MIN_DURATION_MINUTES
    && duration <= MAX_DURATION_MINUTES
    && endTimeError.value === null
    && preview.value.fitsAvailability
    && !propose.isPending.value
})

function toggleMatch(matchId: number, checked: boolean): void {
  selectionError.value = ''
  selectedMatchIds.value = checked
    ? [...new Set([...selectedMatchIds.value, matchId])]
    : selectedMatchIds.value.filter((id) => id !== matchId)
}

/**
 * A date change can invalidate the chosen times: a start outside the new
 * date's windows, or one that has already passed, is cleared here.
 */
function isPast(dateValue: string, timeValue: string): boolean {
  const startMs = yangonDateTimeToMs(dateValue, timeValue)
  return startMs === null || startMs <= nowMs.value
}

function clearIfNoLongerAvailable(): void {
  if (startTime.value && (latestEndTime(windows.value, date.value, startTime.value) === null || isPast(date.value, startTime.value))) {
    startTime.value = ''
  }
}

function onDateChange(value: string): void {
  date.value = value
  clearIfNoLongerAvailable()
  endTime.value = ''
  validationError.value = ''
}

/** Keep the picker's value normalised to `HH:mm`, as the Mentor Post's picker is. */
function onStartTimeInput(value: string): void {
  startTime.value = timeInputValue(value)
  // An end left over from a different start is no longer meaningful.
  endTime.value = ''
  validationError.value = ''
}

/** Keep the picker's value normalised to `HH:mm`, as the Mentor Post's picker is. */
function onEndTimeInput(value: string): void {
  endTime.value = timeInputValue(value)
  validationError.value = ''
}

/** Live expiry: a start that passes while the dialog stays open is cleared. */
watch(nowMs, () => {
  clearIfNoLongerAvailable()
})

/** Convert a Yangon wall-clock date/time into the ISO string the API validates. */
function toIsoString(): string | null {
  if (!date.value || !startTime.value) return null
  const utcMs = yangonDateTimeToMs(date.value, startTime.value)
  return utcMs === null ? null : new Date(utcMs).toISOString()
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
  const duration = derivedDuration.value
  if (duration === null || endTimeError.value !== null) {
    validationError.value = endTimeError.value ?? 'Choose a start time and an end time after it.'
    return
  }
  if (duration < MIN_DURATION_MINUTES || duration > MAX_DURATION_MINUTES) {
    validationError.value = `A session must last between ${MIN_DURATION_MINUTES} and ${MAX_DURATION_MINUTES} minutes.`
    return
  }
  if (!preview.value.fitsAvailability) {
    validationError.value = 'This session no longer fits inside the post\'s availability.'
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
        duration_minutes: duration,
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
  grid-template-rows: auto minmax(0, 1fr);
  gap: 0;
  padding: 0;
  overflow: hidden;
  border: 1px solid #e7e0f5;
  border-radius: 22px;
  background: linear-gradient(105deg, #f3edff, #e6ddff);
  box-shadow: 0 24px 80px #21134230;
}

.dialog-content {
  display: grid;
  gap: 14px;
  padding: 20px;
  overflow-y: auto;
  background: #fff;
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

.availability-summary {
  display: grid;
  gap: 6px;
  padding: 11px 13px;
  border: 1px solid #e7e0f5;
  border-radius: 10px;
  background: #f8f5ff;
}

.availability-title {
  margin: 0;
  color: #4b3677;
  font-size: 12px;
  font-weight: 800;
  letter-spacing: 0.02em;
  text-transform: uppercase;
}

.availability-dates {
  display: grid;
  gap: 3px;
  margin: 0;
  padding-left: 18px;
  color: var(--text);
  font-size: 12px;
}

.form-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
}

.form-field--wide {
  grid-column: 1 / -1;
}

.session-preview {
  display: grid;
  gap: 8px;
  padding: 12px 14px;
  border: 1px solid #e2d7fb;
  border-radius: 12px;
  background: linear-gradient(160deg, #faf7ff, #f4eeff);
}

.preview-title {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  margin: 0;
  color: #3d2a6b;
  font-size: 13px;
  font-weight: 800;
}

.preview-kind {
  padding: 3px 9px;
  border-radius: 999px;
  background: #ece3ff;
  color: #6541bb;
  font-size: 11px;
  font-weight: 750;
}

.preview-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px 14px;
  margin: 0;
}

.preview-grid dt {
  color: var(--muted);
  font-size: 10px;
  font-weight: 750;
  letter-spacing: 0.05em;
  text-transform: uppercase;
}

.preview-grid dd {
  margin: 2px 0 0;
  font-size: 13px;
  font-weight: 650;
  overflow-wrap: anywhere;
}

.preview-zone {
  color: var(--muted);
  font-size: 11px;
  font-weight: 500;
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
  .form-grid,
  .preview-grid {
    grid-template-columns: 1fr;
  }
}
</style>
