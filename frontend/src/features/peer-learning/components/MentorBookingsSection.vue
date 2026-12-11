<template>
  <BaseCard as="section" padded class="panel" aria-labelledby="mentor-bookings-heading">

    <div class="booking-filter-toolbar" role="group" aria-label="Search and filter mentor bookings">
      <label class="booking-search-field">
        <Search :size="16" aria-hidden="true" />
        <span class="sr-only">Search mentor bookings</span>
        <input
          v-model="searchInput"
          type="search"
          maxlength="100"
          placeholder="Search learners, topics, or posts..."
        />
      </label>

      <div class="booking-filter-controls">
        <label class="booking-filter-field">
          <span class="sr-only">Filter by session mode</span>
          <select v-model="modeFilter" aria-label="Filter by session mode">
            <option value="">All modes</option>
            <option value="online">Online</option>
            <option value="in_person">In person</option>
          </select>
        </label>
        <label class="booking-filter-field">
          <span class="sr-only">Filter by booking status</span>
          <select v-model="statusFilter" aria-label="Filter by booking status">
            <option value="">All statuses</option>
            <option v-for="status in bookingStatuses" :key="status" :value="status">
              {{ formatStatus(status) }}
            </option>
          </select>
        </label>
        <label class="booking-filter-field">
          <span class="sr-only">Filter by topic type</span>
          <select v-model="topicType" aria-label="Filter by topic type">
            <option value="">All topics</option>
            <option value="official">Official topics</option>
            <option value="custom">Custom topics</option>
          </select>
        </label>
        <label class="booking-filter-field">
          <span class="sr-only">Filter by academic year</span>
          <select
            v-model="academicYearId"
            aria-label="Filter by academic year"
            :disabled="topicType === 'custom' || !academicYearOptions.length"
          >
            <option :value="null">All years</option>
            <option v-for="option in academicYearOptions" :key="option.id" :value="option.id">
              {{ option.name }}
            </option>
          </select>
        </label>
        <label class="booking-filter-field">
          <span class="sr-only">Filter by year level</span>
          <select
            v-model="yearLevelId"
            aria-label="Filter by year level"
            :disabled="topicType === 'custom' || !academicYearId || !yearLevelOptions.length"
          >
            <option :value="null">All levels</option>
            <option v-for="option in yearLevelOptions" :key="option.id" :value="option.id">
              {{ option.name }}
            </option>
          </select>
        </label>
        <ClearFiltersButton v-if="hasActiveFilters" @clear="clearFilters" />
      </div>
    </div>
    <div v-if="!loading && !error" class="bookings-summary" aria-live="polite">
      {{ bookings.length }} {{ hasActiveFilters ? 'matching' : 'total' }}
      {{ bookings.length === 1 ? 'booking' : 'bookings' }}
    </div>

    <BaseEmptyState
      v-if="loading"
      title="Loading bookings..."
      description="Your proposed sessions will appear here shortly."
    />

    <div v-else-if="error" class="error-state" role="alert">
      <strong>Mentor bookings could not be loaded.</strong>
      <p>{{ loadErrorMessage }}</p>
      <BaseButton variant="outline" size="sm" @click="refetch">
        <RotateCcw :size="15" aria-hidden="true" />
        Try again
      </BaseButton>
    </div>

    <BaseEmptyState
      v-else-if="!bookings.length"
      :title="hasActiveFilters ? 'No matching bookings' : 'No bookings yet'"
      :description="hasActiveFilters
        ? 'Try changing your search or filters.'
        : 'Propose a session to an accepted learner from the Mentor Center.'"
    >
      <template #icon><CalendarCheck :size="38" /></template>
    </BaseEmptyState>

    <ul v-else class="booking-list" ref="listElement">
      <li
        v-for="booking in visibleBookings"
        :key="booking.id"
        class="booking-card"
        :class="{ 'booking-card--focused': booking.id === focusedBookingId }"
        :data-booking-id="booking.id"
        :tabindex="booking.id === focusedBookingId ? -1 : undefined"
      >
        <div class="booking-card-top">
          <div class="booking-topic">
            <span class="booking-topic-title">{{ booking.learner?.name ?? 'Learner' }}</span>
            <span class="booking-mentor">{{ booking.mentor_post?.title ?? 'Mentoring session' }}</span>
            <span class="booking-post-topics">
              {{ booking.mentor_post?.topic_titles?.join(', ') || 'No post topic specified' }}
            </span>
          </div>
          <span class="status-badge" :class="`status-badge--${booking.status}`">
            {{ booking.status }}
          </span>
        </div>

        <dl class="booking-meta">
          <div class="booking-meta-item">
            <dt><CalendarDays :size="14" aria-hidden="true" /> Date</dt>
            <dd>{{ formatDateTime(booking.scheduled_at) }}</dd>
          </div>
          <div class="booking-meta-item">
            <dt><Clock3 :size="14" aria-hidden="true" /> Duration</dt>
            <dd>{{ booking.duration_minutes }} minutes</dd>
          </div>
          <div class="booking-meta-item">
            <dt><MapPin :size="14" aria-hidden="true" /> Mode</dt>
            <dd>{{ formatMode(booking.mode) }}</dd>
          </div>
        </dl>

        <div class="booking-card-actions">
          <BaseButton
            v-if="booking.status === 'pending' || booking.status === 'confirmed'"
            size="sm"
            variant="danger"
            :disabled="isPending"
            @click="onCancel(booking)"
          >
            Cancel Booking
          </BaseButton>
          <BaseButton
            v-if="booking.status === 'confirmed'"
            size="sm"
            :disabled="isPending || !canComplete(booking)"
            :title="completeTitle(booking)"
            @click="onComplete(booking)"
          >
            Complete
          </BaseButton>
          <BaseButton
            v-if="canReschedule(booking)"
            size="sm"
            variant="outline"
            :disabled="isPending"
            @click="onReschedule(booking)"
          >
            <CalendarPlus :size="15" aria-hidden="true" />
            Reschedule
          </BaseButton>

          <a
            v-if="booking.status === 'confirmed' && booking.mode === 'online' && booking.location_or_link"
            class="join-link"
            :href="booking.location_or_link"
            target="_blank"
            rel="noopener noreferrer"
          >
            <Video :size="15" aria-hidden="true" />
            Meeting Link
          </a>
          <span
            v-if="booking.status === 'confirmed' && booking.mode === 'in_person' && booking.location_or_link"
            class="location-chip"
          >
            <MapPin :size="15" aria-hidden="true" />
            {{ booking.location_or_link }}
          </span>
        </div>

        <p v-if="booking.status === 'confirmed'" class="completion-hint">
          <Clock3 :size="13" aria-hidden="true" />
          {{ completionHint(booking) }}
        </p>
      </li>
    </ul>

    <BasePagination
      v-if="!loading && !error && bookings.length > ITEMS_PER_PAGE"
      label="Mentor bookings pagination"
      :current-page="currentPage"
      :last-page="bookingsLastPage"
      :total="bookings.length"
      :per-page="ITEMS_PER_PAGE"
      item-label="bookings"
      :busy="loading || isPending"
      @page="currentPage = $event"
    />

    <ConfirmDialog
      :open="cancelDialogOpen"
      title="Cancel Mentoring Booking?"
      message="This will cancel the mentoring booking and its associated request. Neither party will be able to reschedule it. Other participants' bookings will not be affected."
      confirm-label="Cancel Booking"
      cancel-label="Keep Booking"
      confirm-variant="danger"
      :busy="isPending"
      @confirm="onConfirmCancel"
      @cancel="onDismissCancel"
    />
  </BaseCard>
</template>

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import {
  CalendarCheck,
  CalendarDays,
  CalendarPlus,
  Clock3,
  MapPin,
  RotateCcw,
  Search,
  Video,
} from '@lucide/vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import { ITEMS_PER_PAGE } from '@/constants/pagination'
import { useDebouncedSearch } from '@/composables/useDebouncedSearch'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import ClearFiltersButton from '@/components/ui/ClearFiltersButton.vue'
import {
  useMentorBookings,
  useCancelBooking,
  useCompleteBooking,
  useMentorAcceptedMatches,
} from '../queries/useMentoringBooking'
import { getPeerLearningApiErrorMessage } from '../utils/apiErrorMessage'
import { sortBookingsByLatestActivity } from '../utils/sortBookingsByLatestActivity'
import { useSubjectOfferings } from '../queries/useSubjectOfferings'
import type {
  BookingMode,
  BookingStatus,
  MentorBookingFilters,
  MentoringBooking,
} from '../interfaces/mentoringBooking.interface'

const emit = defineEmits<{ (e: 'reschedule', mentorPostId: number): void }>()

const props = withDefaults(
  defineProps<{
    /** Booking to focus when arriving from a deep link. */
    focusBookingId?: number | null
  }>(),
  { focusBookingId: null },
)

const listElement = ref<HTMLElement | null>(null)

/**
 * The booking currently highlighted. Only ever set to a booking that exists in
 * this mentor's own list, so a stale or foreign id simply produces no
 * highlight rather than an error.
 */
const focusedBookingId = ref<number | null>(null)

const { searchInput, searchTerm, clearSearch } = useDebouncedSearch()
const modeFilter = ref<BookingMode | ''>('')
const statusFilter = ref<BookingStatus | ''>('')
const topicType = ref<'official' | 'custom' | ''>('')
const academicYearId = ref<number | null>(null)
const yearLevelId = ref<number | null>(null)
const currentPage = ref(1)
const bookingStatuses: BookingStatus[] = [
  'pending', 'confirmed', 'completed', 'cancelled', 'rejected',
]
const { data: subjectOfferingPage } = useSubjectOfferings()

const academicYearOptions = computed(() => {
  const options = new Map<number, string>()

  for (const offering of subjectOfferingPage.value?.data ?? []) {
    if (offering.academic_year.id !== null) {
      options.set(offering.academic_year.id, offering.academic_year.name ?? 'Unnamed')
    }
  }

  return [...options].map(([id, name]) => ({ id, name }))
})
const yearLevelOptions = computed(() => {
  const options = new Map<number, string>()

  for (const offering of subjectOfferingPage.value?.data ?? []) {
    if (
      offering.year_level.id !== null
      && (!academicYearId.value || offering.academic_year.id === academicYearId.value)
    ) {
      options.set(offering.year_level.id, offering.year_level.name ?? 'Unnamed')
    }
  }

  return [...options].map(([id, name]) => ({ id, name }))
})
const filters = computed<MentorBookingFilters>(() => ({
  search: searchTerm.value || undefined,
  mode: modeFilter.value || undefined,
  status: statusFilter.value || undefined,
  topic_type: topicType.value || undefined,
  academic_year_id: academicYearId.value ?? undefined,
  year_level_id: yearLevelId.value ?? undefined,
}))
watch(
  [searchTerm, modeFilter, statusFilter, topicType, academicYearId, yearLevelId],
  () => {
    currentPage.value = 1
  },
  { flush: 'sync' },
)
const hasActiveFilters = computed(() => Boolean(
  searchInput.value.trim() || searchTerm.value || modeFilter.value || statusFilter.value
  || topicType.value || academicYearId.value || yearLevelId.value,
))

watch(topicType, (type) => {
  if (type !== 'official') {
    academicYearId.value = null
    yearLevelId.value = null
  }
}, { flush: 'sync' })
watch(academicYearId, () => {
  yearLevelId.value = null
})

function clearFilters(): void {
  clearSearch()
  modeFilter.value = ''
  statusFilter.value = ''
  topicType.value = ''
  academicYearId.value = null
  yearLevelId.value = null
}

function formatStatus(status: BookingStatus): string {
  return status.replace('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase())
}

const query = useMentorBookings(filters)
const cancel = useCancelBooking()
const complete = useCompleteBooking()

/**
 * Completing a booking also closes the match. Subscribing to that query here
 * refreshes the accepted learners list (and the match surface on this page)
 * as soon as the completion succeeds.
 */
useMentorAcceptedMatches()

/**
 * Only a *declined* proposal is reschedulable. Cancelling ended the match, so
 * that participant needs a new mentoring request instead of a new time.
 */
function canReschedule(booking: MentoringBooking): boolean {
  return booking.status === 'rejected'
    && booking.mentor_post !== null
}

function onReschedule(booking: MentoringBooking) {
  if (booking.mentor_post === null) return
  emit('reschedule', booking.mentor_post.id)
}

const pendingId = ref<number | null>(null)
const confirmCancelId = ref<number | null>(null)
const cancelDialogOpen = computed(() => confirmCancelId.value !== null)

const bookings = computed<MentoringBooking[]>(() =>
  sortBookingsByLatestActivity(query.data.value ?? []),
)
const bookingsLastPage = computed(() =>
  Math.max(1, Math.ceil(bookings.value.length / ITEMS_PER_PAGE)),
)
const visibleBookings = computed(() => {
  const start = (currentPage.value - 1) * ITEMS_PER_PAGE
  return bookings.value.slice(start, start + ITEMS_PER_PAGE)
})

watch(bookings, () => {
  if (currentPage.value > bookingsLastPage.value) {
    currentPage.value = bookingsLastPage.value
  }
})
const loading = computed(() => query.isPending.value)
const error = computed(() => query.isError.value)
const isPending = computed(() => pendingId.value !== null)

const loadErrorMessage = computed(() =>
  getPeerLearningApiErrorMessage(query.error.value, 'load your mentor bookings'),
)

/**
 * Focus the requested booking once it is present in the loaded list.
 *
 * Ownership is inherent: this list is scoped server-side to the authenticated
 * mentor's posts, so an id belonging to another mentor (or a deleted booking)
 * is never found and is silently ignored.
 */
watch(
  [() => props.focusBookingId, bookings, loading],
  async ([id, list, isPending]) => {
    if (id === null || id === undefined || isPending) return
    const bookingIndex = list.findIndex((booking) => booking.id === id)
    if (bookingIndex < 0) {
      focusedBookingId.value = null
      return
    }

    focusedBookingId.value = id
    currentPage.value = Math.floor(bookingIndex / ITEMS_PER_PAGE) + 1

    await nextTick()

    const target = listElement.value?.querySelector<HTMLElement>(
      `[data-booking-id="${id}"]`,
    )

    target?.scrollIntoView({ behavior: 'smooth', block: 'center' })
    target?.focus({ preventScroll: true })
  },
  { immediate: true },
)

function refetch() {
  void query.refetch()
}

function formatDateTime(value: string): string {
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return 'Not available'

  return new Intl.DateTimeFormat('en-US', {
    timeZone: 'Asia/Yangon',
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(date)
}

function formatMode(mode: string): string {
  return mode === 'in_person' ? 'In person' : 'Online'
}

/**
 * The instant a session is over: its UTC start plus its duration. API
 * timestamps carry an explicit offset; a bare value is treated as UTC, which
 * is what the backend stores. This must stay identical to the backend rule in
 * MentoringBookingService::completeBooking(), which compares the session end
 * in Asia/Yangon against now.
 */
function sessionEnd(booking: MentoringBooking): Date | null {
  const raw = booking.scheduled_at.trim()
  if (!raw) return null

  // API timestamps carry an explicit offset; a bare value is treated as UTC,
  // which is what the backend stores in scheduled_at.
  const hasOffset = /Z$|[+-]\d{2}:?\d{2}$/.test(raw)
  const start = new Date(hasOffset ? raw : `${raw.replace(' ', 'T')}Z`).getTime()
  if (Number.isNaN(start)) return null

  return new Date(start + booking.duration_minutes * 60_000)
}

/**
 * Ticks every 15 seconds so a confirmed booking's Complete button becomes
 * usable the moment its session ends, without a full page reload.
 *
 * Confirmed bookings are also completed server-side by the scheduled
 * `mentoring-bookings:complete-elapsed` command. Once a tick crosses a session
 * end, the list is refetched so the persisted status appears without the mentor
 * clicking anything.
 */
const currentTime = ref(Date.now())
let clockTimer: ReturnType<typeof setInterval> | null = null

onMounted(() => {
  clockTimer = setInterval(() => {
    currentTime.value = Date.now()
  }, 15_000)
})

onBeforeUnmount(() => {
  if (clockTimer !== null) clearInterval(clockTimer)
  clockTimer = null
})

function canComplete(booking: MentoringBooking): boolean {
  const end = sessionEnd(booking)
  return end !== null && end.getTime() <= currentTime.value
}

function completionHint(booking: MentoringBooking): string {
  const end = sessionEnd(booking)
  if (end === null) return 'Completion opens once the scheduled session ends.'

  if (canComplete(booking)) return 'The session has ended. You can mark it as completed.'

  return `Completion opens after the session ends at ${formatDateTime(end.toISOString())} (Asia/Yangon).`
}

function completeTitle(booking: MentoringBooking): string {
  return canComplete(booking)
    ? 'Mark this session as completed'
    : completionHint(booking)
}

function runMutation(
  id: number,
  action: 'cancel' | 'complete',
  options: { onSuccess?: () => void } = {},
) {
  if (pendingId.value !== null) return
  pendingId.value = id
  const mutation = action === 'cancel' ? cancel : complete
  mutation.mutate(id, {
    onSuccess: options.onSuccess,
    onSettled: () => {
      pendingId.value = null
    },
  })
}

function onCancel(booking: MentoringBooking) {
  if (pendingId.value !== null) return
  confirmCancelId.value = booking.id
}

/** Dialog confirmed: run the cancellation. */
function onConfirmCancel() {
  const id = confirmCancelId.value
  if (id === null || pendingId.value !== null) return

  confirmCancelId.value = null
  runMutation(id, 'cancel')
}

/** Dialog dismissed: nothing is cancelled. */
function onDismissCancel() {
  if (pendingId.value !== null) return
  confirmCancelId.value = null
}

function onComplete(booking: MentoringBooking) {
  if (!canComplete(booking)) return

  runMutation(booking.id, 'complete', {
    onSuccess: () => {
      // The mutation hook already invalidates the booking namespace; refetch
      // explicitly so this section shows the new status immediately.
      void query.refetch()
    },
  })
}
</script>

<style scoped>
.panel {
  min-width: 0;
}

.panel-heading {
  display: flex;
  align-items: center;
  gap: 11px;
  margin-bottom: 17px;
}

.panel-heading h2 {
  margin: 0;
  font-size: 18px;
}

.panel-heading p {
  margin: 3px 0 0;
  color: var(--muted);
  font-size: 12px;
}

.heading-icon {
  display: grid;
  flex: none;
  width: 40px;
  height: 40px;
  place-items: center;
  border-radius: 12px;
  background: #f3edff;
  color: var(--purple);
}

.total-count {
  margin-left: auto;
  padding: 4px 9px;
  border-radius: 999px;
  background: #f6f3ff;
  color: #6541bb;
  font-size: 11px;
  font-weight: 700;
  white-space: nowrap;
}

.panel :deep(.booking-filter-toolbar) {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  margin: 0;
}

.panel :deep(.bookings-summary) {
  display: flex;
  justify-content: flex-end;
  margin: 10px 0 18px;
  color: var(--muted);
  font-size: 12px;
  font-weight: 650;
  text-align: right;
}

.panel :deep(.booking-search-field) {
  display: flex;
  flex: 1 1 240px;
  align-items: center;
  gap: 8px;
  min-width: 180px;
  max-width: 330px;
  height: 38px;
  padding: 0 11px;
  border: 1px solid #e2dcf2;
  border-radius: 9px;
  background: #fff;
  color: #85809a;
}

.panel :deep(.booking-search-field:focus-within) {
  border-color: #9b79ed;
  box-shadow: 0 0 0 3px #7435ec14;
}

.panel :deep(.booking-search-field input) {
  width: 100%;
  min-width: 0;
  padding: 0;
  border: 0;
  outline: 0;
  background: transparent;
  color: var(--text);
  font: inherit;
  font-size: 12px;
}

.panel :deep(.booking-filter-controls) {
  display: flex;
  flex: 0 1 auto;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  margin-left: auto;
}

.panel :deep(.booking-filter-field select) {
  width: 132px;
  min-width: 125px;
  height: 36px;
  padding: 0 26px 0 9px;
  border: 1px solid #e2dcf2;
  border-radius: 8px;
  background-color: #fff;
  color: var(--text);
  font: inherit;
  font-size: 12px;
}

.panel :deep(.booking-filter-field select:focus) {
  border-color: #9b79ed;
  outline: 2px solid #7435ec20;
}

.panel :deep(.booking-filter-field select:disabled) {
  background-color: #f7f6fa;
  color: #9994a9;
  cursor: not-allowed;
}

.error-state {
  color: var(--danger);
}

.error-state p {
  margin: 5px 0 10px;
}

.booking-list {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 15px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.booking-card {
  display: flex;
  flex-direction: column;
  gap: 13px;
  min-width: 0;
  padding: 18px;
  border: 1px solid #e9e3f7;
  border-radius: 15px;
  background: linear-gradient(160deg, #fff, #fcfaff);
  box-shadow: 0 7px 20px #2617480a;
}

.booking-card:hover {
  transform: translateY(-2px);
  border-color: #cfc4e7;
  box-shadow: 0 5px 14px rgb(25 20 45 / 8%);
}

.booking-card.selected {
  border-color: var(--purple);
  box-shadow: 0 0 0 2px rgb(114 70 219 / 12%);
}

/* Deep-linked booking: same card, emphasised border. */
.booking-card--focused {
  border-color: var(--purple);
  box-shadow: 0 0 0 3px rgb(108 45 234 / 14%), 0 7px 20px #2617480a;
  scroll-margin-block: 24px;
}

.booking-card--focused:focus-visible {
  outline: 2px solid var(--purple);
  outline-offset: 2px;
}

.booking-card-top {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px;
}

.booking-topic {
  min-width: 0;
}

.booking-topic-title {
  display: block;
  font-size: 14px;
  font-weight: 700;
  overflow-wrap: anywhere;
}

.booking-mentor {
  display: block;
  margin-top: 2px;
  color: var(--muted);
  font-size: 12px;
}

.booking-post-topics {
  color: #736d86;
  font-size: 11px;
  overflow-wrap: anywhere;
}

.status-badge {
  padding: 4px 9px;
  border-radius: 999px;
  background: #f3edff;
  color: #6541bb;
  font-size: 11px;
  font-weight: 750;
  text-transform: capitalize;
  white-space: nowrap;
}

.status-badge--confirmed {
  background: #e9f7f1;
  color: #197b5d;
}

.status-badge--completed {
  background: #e7f0ff;
  color: #1f5fbf;
}

.status-badge--rejected,
.status-badge--cancelled {
  background: #fff1f3;
  color: #b43a52;
}


.booking-meta {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 10px;
  margin: 0;
  padding-top: 11px;
  border-top: 1px solid #f0ecfa;
}

.booking-meta-item {
  min-width: 0;
}

.booking-meta-item dt {
  display: flex;
  align-items: center;
  gap: 5px;
  color: var(--muted);
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

.booking-meta-item dd {
  margin: 5px 0 0;
  font-size: 13px;
  overflow-wrap: anywhere;
}

.booking-card-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin-top: auto;
  padding-top: 11px;
  border-top: 1px solid #f0ecfa;
}

.completion-hint {
  display: flex;
  align-items: center;
  gap: 5px;
  margin: 0;
  color: var(--muted);
  font-size: 12px;
}

.join-link {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 7px 12px;
  border-radius: 9px;
  background: #197b5d;
  color: #fff;
  font-size: 13px;
  font-weight: 700;
  text-decoration: none;
}

.location-chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 7px 12px;
  border: 1px solid #e9e3f7;
  border-radius: 9px;
  background: #fff;
  color: var(--text);
  font-size: 13px;
  overflow-wrap: anywhere;
}

@media (max-width: 760px) {
  .panel :deep(.booking-filter-toolbar) {
    align-items: stretch;
    flex-direction: column;
  }

  .panel :deep(.booking-search-field) {
    flex-basis: auto;
    max-width: 330px;
  }

  .panel :deep(.booking-filter-controls) {
    justify-content: flex-start;
    margin-left: 0;
  }

  .panel :deep(.booking-filter-field) {
    flex: 1 1 145px;
    min-width: 125px;
  }

  .panel :deep(.booking-filter-field select) {
    width: 100%;
  }

  .booking-list {
    grid-template-columns: 1fr;
  }

  .booking-meta {
    grid-template-columns: 1fr;
  }
}
</style>
