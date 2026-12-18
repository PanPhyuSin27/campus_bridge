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
        <section v-if="conflictReview" class="conflict-review" aria-labelledby="conflict-review-title">
          <h2 id="conflict-review-title">
            {{ selectedMatchIds.length > 1 ? 'Group Session Conflict Review' : 'Individual Session Conflict' }}
          </h2>
          <dl v-if="selectedMatchIds.length > 1" class="conflict-summary">
            <div><dt>Total learners</dt><dd>{{ conflictReview.total_learners }}</dd></div>
            <div><dt>Available</dt><dd>{{ conflictReview.eligible_learners }}</dd></div>
            <div><dt>Conflicting</dt><dd>{{ conflictReview.conflicting_learners }}</dd></div>
          </dl>
          <p v-if="selectedMatchIds.length > 1 && conflictReview.conflicting_learners > 0" class="conflict-notice" role="status">
            {{ conflictReview.conflicting_learners }} learners have scheduling conflicts. Review the conflict details before confirming.
          </p>
          <p v-if="conflictReview.mentor_conflicts.length" class="conflict-notice conflict-notice--blocked" role="alert">
            Your schedule conflicts with this session. Resolve this conflict before scheduling any learners.
          </p>
          <ul v-if="conflictReview.mentor_conflicts.length" class="conflict-details-list">
            <li v-for="(booking, index) in conflictReview.mentor_conflicts" :key="`mentor-${index}`">
              {{ booking.title }} · {{ formatConflictBooking(booking) }}
            </li>
          </ul>
          <div class="conflict-table-wrap">
            <table class="conflict-table">
              <thead><tr><th>Learner</th><th>Status</th><th>Conflicting booking</th></tr></thead>
              <tbody>
                <tr v-for="match in selectedMatches" :key="match.id">
                  <td>{{ match.peer_learning_request?.learner?.name ?? 'Learner' }}</td>
                  <td>{{ learnerConflict(match.id) ? 'Conflict' : 'Available' }}</td>
                  <td>
                    <template v-if="learnerConflict(match.id)">
                      <span v-for="(booking, index) in learnerConflict(match.id)?.bookings" :key="`${match.id}-${index}`" class="conflict-booking-detail">
                        {{ booking.title }} · {{ formatConflictBooking(booking) }}
                      </span>
                    </template>
                    <span v-else>None</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="dialog-actions conflict-review-actions">
            <BaseButton variant="outline" :disabled="propose.isPending.value || review.isPending.value" @click="backToScheduling">
              {{ selectedMatchIds.length > 1 ? 'Back' : 'Choose a different time' }}
            </BaseButton>
            <BaseButton
              v-if="selectedMatchIds.length > 1"
              :disabled="Boolean(conflictReview.mentor_conflicts.length) || propose.isPending.value"
              @click="confirmReviewedSession"
            >
              {{ propose.isPending.value ? 'Scheduling...' : 'Confirm and Schedule' }}
            </BaseButton>
          </div>
        </section>
        <template v-else>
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
            <p v-if="availabilityErrors.length" class="field-error" role="alert">
              {{ availabilityErrors.join(' ') }}
            </p>
          </div>

          <div class="form-grid">
            <div class="form-field form-field--wide">
              <label class="field-label" for="schedule-date">Date</label>
              <input
                id="schedule-date"
                :value="date"
                type="date"
                class="field-control"
                :aria-invalid="Boolean(dateError)"
                :min="dateMin"
                :max="dateMax"
                @change="onDateChange(($event.target as HTMLInputElement).value)"
              />
              <p v-if="dateError" class="field-error" role="alert">{{ dateError }}</p>
            </div>
            <div class="form-field">
              <label class="field-label" for="schedule-start-time">Start Time</label>
              <input
                id="schedule-start-time"
                :value="startTime"
                type="time"
                class="field-control"
                :aria-invalid="Boolean(startTimeError || startError)"
                :min="earliestStart ?? undefined"
                :max="latestStart ?? undefined"
                :disabled="!date"
                @input="onStartTimeInput(($event.target as HTMLInputElement).value)"
              />
              <p v-if="startTimeError || startError" class="field-error" role="alert">{{ startTimeError || startError }}</p>
            </div>
            <div class="form-field">
              <label class="field-label" for="schedule-end-time">End Time</label>
              <input
                id="schedule-end-time"
                :value="endTime"
                type="time"
                class="field-control"
                :aria-invalid="Boolean(endTimeError || endError)"
                :min="startTime || undefined"
                :max="latestEnd ?? undefined"
                :disabled="!startTime"
                @input="onEndTimeInput(($event.target as HTMLInputElement).value)"
              />
              <p v-if="endTimeError || endError" class="field-error" role="alert">{{ endTimeError || endError }}</p>
            </div>
            <div class="form-field form-field--wide">
              <label class="field-label" for="schedule-duration">Duration (minutes)</label>
              <input
                id="schedule-duration"
                :value="startTimeError || endTimeError ? '' : (derivedDuration ?? '')"
                type="text"
                class="field-control"
                :aria-invalid="Boolean(durationError)"
                readonly
              />
              <p v-if="durationError" class="field-error" role="alert">{{ durationError }}</p>
            </div>
            <div class="form-field form-field--wide">
              <label class="field-label" for="schedule-mode">Mode</label>
              <select
                id="schedule-mode"
                v-model="mode"
                class="field-control"
                :aria-invalid="Boolean(modeError)"
              >
                <option v-for="option in modeOptions" :key="option.value" :value="option.value">
                  {{ option.label }}
                </option>
              </select>
              <p v-if="modeError" class="field-error" role="alert">{{ modeError }}</p>
            </div>
          </div>

          <p v-if="timeSectionError" class="field-error" role="alert">{{ timeSectionError }}</p>
          <p v-if="validationError" class="field-error" role="alert">{{ validationError }}</p>
          <p v-if="generalServerError" class="error-message" role="alert">
            {{ generalServerError }}
          </p>

          <div class="dialog-actions">
            <BaseButton :disabled="!canSubmit" @click="submit">
              {{ review.isPending.value ? 'Checking conflicts...' : propose.isPending.value ? 'Proposing...' : 'Review and Continue' }}
            </BaseButton>
          </div>
        </template>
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
import { useToast } from '@/composables/useToast'
import {
  useAvailableMatches,
  useProposeMentoringSession,
  useReviewMentoringSession,
} from '../queries/useMentoringBooking'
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
import type {
  BookingConflictDetail,
  BookingMode,
  AvailableMatch,
  ProposeSessionPayload,
  SessionConflictReview,
} from '../interfaces/mentoringBooking.interface'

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
const conflictReview = ref<SessionConflictReview | null>(null)
const reviewedPayload = ref<ProposeSessionPayload | null>(null)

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
const review = useReviewMentoringSession()
const toast = useToast()
const proposeErrorMessage = computed(() =>
  getPeerLearningApiErrorMessage(propose.error.value, 'propose the session'),
)

/** Reads the API's own message for a rejection. */
function apiErrorMessage(error: unknown): string {
  const data = (error as { response?: { data?: { message?: unknown } } })?.response?.data
  return typeof data?.message === 'string' ? data.message : ''
}

/** Server errors that do not belong to any field stay at the bottom of the dialog. */
const generalServerError = computed(() => {
  if (!propose.isError.value) return ''
  const placed = Object.values(serverFieldErrors.value).filter(Boolean)
  if (placed.length === 0) return proposeErrorMessage.value
  const raw = apiErrorMessage(propose.error.value)
  if (!raw) return proposeErrorMessage.value
  return placed.some((message) => message.includes(raw)) ? '' : proposeErrorMessage.value
})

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
  if (duration === null || duration < MIN_DURATION_MINUTES) {
    const unit = MIN_DURATION_MINUTES === 1 ? 'minute' : 'minutes'
    return `End time must be later than the start time. A session must last at least ${MIN_DURATION_MINUTES} ${unit}.`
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

type ServerField = 'date' | 'start' | 'end' | 'duration' | 'mode' | 'availability' | 'conflict'

/** Where a server validation message belongs, by backend field name or by its text. */
const SERVER_FIELD_RULES: Array<{ patterns: RegExp[]; field: ServerField }> = [
  { patterns: [/conflict/i, /overlap/i], field: 'conflict' },
  {
    patterns: [
      /^the selected time does not fit/i,
      /^this session no longer fits/i,
      /availab.*expir/i,
      /availability has expired/i,
    ],
    field: 'availability',
  },
  { patterns: [/duration/i, /minute/i], field: 'duration' },
  { patterns: [/\bmode\b/i, /in[- ]person/i, /online/i], field: 'mode' },
  { patterns: [/end time/i, /unavailable time/i, /availability window/i], field: 'end' },
  { patterns: [/in the future/i, /already (?:passed|started)/i], field: 'start' },
  { patterns: [/^the selected date/i, /date/i, /time format/i], field: 'date' },
]

const SERVER_FIELD_BY_NAME: Record<string, ServerField> = {
  mode: 'mode',
  duration_minutes: 'duration',
  end_time: 'end',
  start_time: 'start',
  scheduled_at: 'date',
  date: 'date',
}

function serverFieldFor(message: string): ServerField | null {
  return SERVER_FIELD_RULES.find((rule) => rule.patterns.some((pattern) => pattern.test(message)))?.field ?? null
}

/**
 * Server validation messages placed beside the field they describe. Laravel
 * validation replies carry field names in `errors`; the backend's domain
 * rejections carry only a message, so the message text is classified instead.
 */
const serverFieldErrors = computed(() => {
  const error = propose.error.value
  const empty: Record<ServerField, string> = {
    date: '', start: '', end: '', duration: '', mode: '', availability: '', conflict: '',
  }
  if (!error) return empty

  const raw = apiErrorMessage(error)
  const fields = (error as { response?: { data?: { errors?: Record<string, unknown> } } })?.response?.data?.errors
  const placed: Record<ServerField, string[]> = {
    date: [], start: [], end: [], duration: [], mode: [], availability: [], conflict: [],
  }
  const add = (field: ServerField, message: string) => {
    if (message && !placed[field].includes(message)) placed[field].push(message)
  }

  if (!raw) return empty

  if (fields && typeof fields === 'object' && Object.keys(fields).length > 0) {
    for (const [name, value] of Object.entries(fields)) {
      const messages = (Array.isArray(value) ? value : [value])
        .filter((item): item is string => typeof item === 'string' && item.length > 0)
      for (const message of messages) {
        const field = serverFieldFor(message) ?? SERVER_FIELD_BY_NAME[name]
        if (field) add(field, message)
      }
    }
  } else {
    const field = serverFieldFor(raw)
    if (field) add(field, raw)
  }

  return Object.fromEntries(
    Object.entries(placed).map(([key, messages]) => [key, messages.join(' ')]),
  ) as Record<ServerField, string>
})

/** Availability restrictions shown inside the Post availability panel. */
const availabilityErrors = computed(() => [
  noTimesMessage.value,
  !preview.value.fitsAvailability && preview.value.endTime
    ? 'This session no longer fits inside the post\'s availability.'
    : null,
  serverFieldErrors.value.availability,
].filter((message): message is string => Boolean(message)))

/** Date errors below Date; the availability notice itself stays in Post availability. */
const dateError = computed(() => {
  const message = serverFieldErrors.value.date
  if (!noTimesMessage.value) return message
  return availabilityErrors.value.includes(message) ? '' : message
})

/** A scheduling conflict reported by the server sits below the time selection. */
const timeSectionError = computed(() => serverFieldErrors.value.conflict)

/** Server duration rejection, shown under Duration when no local end-time error covers it. */
const durationError = computed(() => {
  if (!startTime.value || !endTime.value) return ''
  if (derivedDuration.value === null) return ''
  if (derivedDuration.value > MAX_DURATION_MINUTES) return ''
  if (startTimeError.value || endTimeError.value) return ''
  return serverFieldErrors.value.duration
})

const startError = computed(() => startTimeError.value ? '' : serverFieldErrors.value.start)
const endError = computed(() => endTimeError.value ? '' : serverFieldErrors.value.end)
const modeError = computed(() => serverFieldErrors.value.mode)

/** A server rejection clears the moment the mentor edits a value it was about. */
const formSignature = computed(() => JSON.stringify([
  selectedMatchIds.value, date.value, startTime.value, endTime.value, mode.value,
]))
watch(formSignature, () => {
  if (propose.isError.value) propose.reset()
})

watch([startTimeError, endTimeError, date, startTime, endTime, mode], () => {
  if (startTimeError.value || endTimeError.value) validationError.value = ''
})

const canSubmit = computed(() => {
  return matches.value.length > 0
    && selectedMatchIds.value.length > 0
    && Boolean(date.value)
    && dateHasAvailability(windows.value, date.value)
    && Boolean(startTime.value)
    && startTimeError.value === null
    && Boolean(endTime.value)
    && endTimeError.value === null
    && preview.value.fitsAvailability
    && !propose.isPending.value
    && !review.isPending.value
})

const selectedMatches = computed(() => matches.value.filter((match) => selectedMatchIds.value.includes(match.id)))

function learnerConflict(matchId: number) {
  return conflictReview.value?.learners.find((conflict) => conflict.match_id === matchId)
}

function formatConflictBooking(booking: BookingConflictDetail): string {
  const start = new Date(booking.scheduled_at)
  const end = new Date(start.getTime() + booking.duration_minutes * 60_000)
  const formatter = new Intl.DateTimeFormat('en', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Asia/Yangon',
  })
  return `${formatter.format(start)}–${formatter.format(end)} (Myanmar Time)`
}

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
  if (duration === null) {
    validationError.value = 'Choose a start time and an end time after it.'
    return
  }
  if (endTimeError.value) {
    return
  }
  if (!preview.value.fitsAvailability) {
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

  const payload: ProposeSessionPayload = {
    match_ids: [...selectedMatchIds.value],
    scheduled_at: scheduledAt,
    duration_minutes: duration,
    mode: mode.value,
  }
  reviewedPayload.value = payload
  review.mutate({ matchId: routeMatchId, payload }, {
    onSuccess: (report) => {
      conflictReview.value = report

      if (payload.match_ids.length > 1) {
        if (report.conflicting_learners > 0) {
          toast.error(`${report.conflicting_learners} learners have scheduling conflicts. Review the conflict details before confirming.`)
        }
        return
      }

      if (report.mentor_conflicts.length > 0) {
        toast.error('This session conflicts with an existing booking on your schedule. Review the booking details and choose a different time.')
        return
      }

      if (report.learners.length > 0) {
        const name = report.learners[0]?.learner_name ?? 'the learner'
        toast.error(`This session conflicts with an existing booking for ${name}. Review the booking details and choose a different time.`)
        return
      }

      sendProposal(payload, routeMatchId, report.review_token)
    },
    onError: (error) => {
      validationError.value = getPeerLearningApiErrorMessage(error, 'review scheduling conflicts')
    },
  })
}

function sendProposal(payload: ProposeSessionPayload, routeMatchId: number, token: string): void {
  propose.mutate({
    matchId: routeMatchId,
    payload: { ...payload, conflict_review_token: token },
  }, {
    onSuccess: () => close(),
    onError: (error) => {
      const response = (error as { response?: { data?: { code?: string; conflict_review?: SessionConflictReview } } })
        ?.response?.data
      if (response?.conflict_review) {
        conflictReview.value = response.conflict_review
        if (response.code === 'learner_booking_conflict') {
          const name = response.conflict_review.learners[0]?.learner_name ?? 'the learner'
          toast.error(`This session conflicts with an existing booking for ${name}. Review the booking details and choose a different time.`)
        } else if (response.code === 'mentor_booking_conflict') {
          toast.error('This session conflicts with an existing booking on your schedule. Review the booking details and choose a different time.')
        } else if (response.code === 'conflict_review_changed') {
          toast.error('Scheduling conflicts changed. Review the updated details before confirming.')
        }
      }
    },
  })
}

function confirmReviewedSession(): void {
  if (!conflictReview.value || !reviewedPayload.value || conflictReview.value.mentor_conflicts.length > 0) return
  const routeMatchId = reviewedPayload.value.match_ids[0]
  if (routeMatchId === undefined) return
  sendProposal(reviewedPayload.value, routeMatchId, conflictReview.value.review_token)
}

function backToScheduling(): void {
  conflictReview.value = null
  reviewedPayload.value = null
  if (propose.isError.value) propose.reset()
}

function close(): void {
  conflictReview.value = null
  reviewedPayload.value = null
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

.field-control[aria-invalid="true"] {
  border-color: var(--danger);
}

.field-control[aria-invalid="true"]:focus-visible {
  border-color: var(--danger);
  outline-color: var(--danger);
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

.conflict-review h2 {
  margin: 0;
  font-size: 20px;
}

.conflict-summary {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 10px;
  margin: 0;
}

.conflict-summary div {
  padding: 12px;
  border: 1px solid #e7e0f5;
  border-radius: 10px;
  background: #faf9ff;
}

.conflict-summary dt {
  color: var(--muted);
  font-size: 12px;
}

.conflict-summary dd {
  margin: 4px 0 0;
  font-weight: 700;
  font-size: 20px;
}

.conflict-notice {
  margin: 0;
  padding: 10px 12px;
  border: 1px solid #f2d5a2;
  border-radius: 10px;
  background: #fff9ed;
  color: #80520b;
}

.conflict-notice--blocked {
  border-color: #ffd4dc;
  background: #fff7f8;
  color: #b4233a;
}

.conflict-details-list {
  margin: 0;
  padding-left: 22px;
}

.conflict-table-wrap {
  overflow-x: auto;
}

.conflict-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 13px;
}

.conflict-table th,
.conflict-table td {
  padding: 10px 8px;
  border-bottom: 1px solid #eeeaf5;
  text-align: left;
  vertical-align: top;
}

.conflict-table th {
  color: var(--muted);
}

.conflict-booking-detail {
  display: block;
}

.conflict-review-actions {
  justify-content: space-between;
}

@media (max-width: 560px) {
  .form-grid {
    grid-template-columns: 1fr;
  }
}
</style>
