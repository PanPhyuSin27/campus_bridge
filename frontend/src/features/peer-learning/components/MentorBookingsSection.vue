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

    <ul v-else class="booking-list booking-list--current" ref="listElement">
      <li
        v-for="card in visibleCards"
        :key="card.key"
        class="booking-card"
        :class="{ 'booking-card--focused': cardContains(card, focusedBookingId) }"
        :data-booking-id="card.kind === 'individual' ? card.booking.id : undefined"
        :tabindex="card.kind === 'individual' && card.booking.id === focusedBookingId ? -1 : undefined"
      >
        <div v-if="card.kind === 'group'" class="booking-card-top">
          <div class="booking-topic">
            <span class="booking-topic-title">{{ card.booking.mentor_post?.title ?? 'Mentoring session' }}</span>
            <span class="booking-post-topics">
              {{ card.booking.mentor_post?.topic_titles?.join(', ') || 'No post topic specified' }}
            </span>
            <span class="booking-mentor">
              {{ card.learnerCount }} {{ card.learnerCount === 1 ? 'learner' : 'learners' }} shown
            </span>
          </div>
          <span class="status-badge">Group Session</span>
        </div>

        <div v-else class="booking-card-top">
          <div class="booking-topic">
            <span class="booking-topic-title">{{ card.booking.learner?.name ?? 'Learner' }}</span>
            <span class="booking-mentor">{{ card.booking.mentor_post?.title ?? 'Mentoring session' }}</span>
            <span class="booking-post-topics">
              {{ card.booking.mentor_post?.topic_titles?.join(', ') || 'No post topic specified' }}
            </span>
          </div>
          <span class="status-badge" :class="`status-badge--${card.booking.status}`">
            {{ card.booking.status }}
          </span>
        </div>

        <div class="booking-card-body">
          <dl class="booking-meta">
            <div class="booking-meta-item">
              <dt><MapPin :size="14" aria-hidden="true" /> Mode</dt>
              <dd>{{ formatMode(card.booking.mode) }}</dd>
            </div>
            <div class="booking-meta-item">
              <dt><CalendarDays :size="14" aria-hidden="true" /> Date</dt>
              <dd>{{ formatSessionDate(card.booking) }}</dd>
            </div>
            <div class="booking-meta-item">
              <dt><Clock3 :size="14" aria-hidden="true" /> Time</dt>
              <dd class="booking-meta-time">
                <span class="booking-meta-time-range">{{ formatSessionTime(card.booking) }}</span>
                <span class="booking-meta-duration">{{ card.booking.duration_minutes }} minutes</span>
              </dd>
            </div>
          </dl>
        </div>

        <div class="booking-card-footer">
          <div v-if="card.kind === 'group'" class="booking-group-actions">
            <BaseButton
              class="view-participants"
              variant="outline"
              size="sm"
              @click="openParticipants(card)"
            >
              <Users :size="15" aria-hidden="true" />
              View Participants
            </BaseButton>
          </div>
          <p
            v-else-if="closedStatusMessage(card.booking.status)"
            class="booking-card-status"
          >
            {{ closedStatusMessage(card.booking.status) }}
          </p>
          <MentorBookingActions
            v-else
            :booking="card.booking"
            :busy="isPending"
            :can-reschedule="canReschedule(card.booking)"
            @cancel="onCancel(card.booking)"
            @reschedule="onReschedule(card.booking)"
          />
        </div>
      </li>
    </ul>

    <section v-if="!loading && !error && visibleHistoryCards.length" class="booking-history" aria-labelledby="booking-history-heading">
      <h3 id="booking-history-heading" class="history-heading">
        <button
          type="button"
          class="history-toggle"
          :aria-expanded="historyExpanded"
          aria-controls="booking-history-list"
          @click="historyExpanded = !historyExpanded"
        >
          <span class="history-toggle-label">
            Previous Booking Attempts ({{ visibleHistoryCards.length }})
          </span>
          <ChevronDown
            class="history-chevron"
            :class="{ 'history-chevron--expanded': historyExpanded }"
            :size="16"
            aria-hidden="true"
          />
        </button>
      </h3>
      <ul v-show="historyExpanded" id="booking-history-list" class="booking-list booking-list--history">
        <li
          v-for="card in visibleHistoryCards"
          :key="card.key"
          class="booking-card booking-card--history"
          :class="{ 'booking-card--focused': cardContains(card, focusedBookingId) }"
          :data-booking-id="card.kind === 'individual' ? card.booking.id : undefined"
          :tabindex="card.kind === 'individual' && card.booking.id === focusedBookingId ? -1 : undefined"
        >
          <div class="booking-card-top">
            <div class="booking-topic">
              <span class="booking-topic-title">{{ card.booking.learner?.name ?? 'Learner' }}</span>
              <span class="booking-mentor">{{ card.booking.mentor_post?.title ?? 'Mentoring session' }}</span>
              <span class="booking-post-topics">
                {{ card.booking.mentor_post?.topic_titles?.join(', ') || 'No post topic specified' }}
              </span>
            </div>
            <span class="status-badge" :class="`status-badge--${card.booking.status}`">
              {{ card.booking.status }}
            </span>
          </div>

          <div class="booking-card-body">
            <dl class="booking-meta">
              <div class="booking-meta-item">
                <dt><MapPin :size="14" aria-hidden="true" /> Mode</dt>
                <dd>{{ formatMode(card.booking.mode) }}</dd>
              </div>
              <div class="booking-meta-item">
                <dt><CalendarDays :size="14" aria-hidden="true" /> Date</dt>
                <dd>{{ formatSessionDate(card.booking) }}</dd>
              </div>
              <div class="booking-meta-item">
                <dt><Clock3 :size="14" aria-hidden="true" /> Time</dt>
                <dd class="booking-meta-time">
                  <span class="booking-meta-time-range">{{ formatSessionTime(card.booking) }}</span>
                  <span class="booking-meta-duration">{{ card.booking.duration_minutes }} minutes</span>
                </dd>
              </div>
            </dl>
          </div>
          <div v-if="closedStatusMessage(card.booking.status)" class="booking-card-footer">
            <p class="booking-card-status">{{ closedStatusMessage(card.booking.status) }}</p>
          </div>
        </li>
      </ul>
    </section>

    <BasePagination
      v-if="!loading && !error && currentCards.length > ITEMS_PER_PAGE"
      label="Mentor bookings pagination"
      :current-page="currentPage"
      :last-page="bookingsLastPage"
      :total="currentCards.length"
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

    <BaseModal
      :model-value="activeGroup !== null"
      :title="activeGroup?.booking.mentor_post?.title ?? 'Group Session'"
      eyebrow="MENTOR CENTER · GROUP SESSION"
      :subtitle="activeGroupSubtitle"
      manage-focus
      @update:model-value="(open) => { if (!open) closeParticipants() }"
    >
      <ul v-if="activeGroup" class="group-participants" aria-label="Group session learners">
        <li
          v-for="booking in activeGroup.participants"
          :key="booking.id"
          class="group-participant"
          :data-booking-id="booking.id"
        >
          <div class="booking-card-top">
            <span class="booking-topic-title">{{ booking.learner?.name ?? 'Learner' }}</span>
            <span class="status-badge" :class="`status-badge--${booking.status}`">
              {{ booking.status }}
            </span>
          </div>
          <MentorBookingActions
            :booking="booking"
            :busy="isPending"
            :can-reschedule="canReschedule(booking)"
            @cancel="onCancel(booking)"
            @reschedule="onReschedule(booking)"
          />
        </li>
      </ul>
    </BaseModal>
  </BaseCard>
</template>

<script setup lang="ts">
import '../styles/groupParticipants.css'
import { computed, nextTick, ref, watch } from 'vue'
import {
  CalendarCheck,
  CalendarDays,
  ChevronDown,
  Clock3,
  MapPin,
  RotateCcw,
  Search,
  Users,
} from '@lucide/vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import { ITEMS_PER_PAGE } from '@/constants/pagination'
import { useDebouncedSearch } from '@/composables/useDebouncedSearch'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import ClearFiltersButton from '@/components/ui/ClearFiltersButton.vue'
import MentorBookingActions from './MentorBookingActions.vue'
import {
  useMentorBookings,
  useCancelBooking,
  useMentorAcceptedMatches,
} from '../queries/useMentoringBooking'
import { getPeerLearningApiErrorMessage } from '../utils/apiErrorMessage'
import { sortBookingsByLatestActivity } from '../utils/sortBookingsByLatestActivity'
import { groupMentorBookings, getSupersededBookingIds } from '../utils/groupMentorBookings'
import type { MentorBookingCard } from '../utils/groupMentorBookings'
import { useSubjectOfferings } from '../queries/useSubjectOfferings'
import type {
  BookingMode,
  BookingStatus,
  MentorBookingFilters,
  MentoringBooking,
} from '../interfaces/mentoringBooking.interface'

const emit = defineEmits<{
  (e: 'reschedule', mentorPostId: number): void
  /** The deep-linked booking is absent from a successful unfiltered lookup. */
  (e: 'missing-booking'): void
}>()

const props = withDefaults(
  defineProps<{
    /** Booking to focus when arriving from a deep link. */
    focusBookingId?: number | null
  }>(),
  { focusBookingId: null },
)

const listElement = ref<HTMLElement | null>(null)

/**
 * The group whose participants are open in the modal. Only its KEY is stored, so
 * the modal always reads the live card: participant statuses update in place
 * after a cancel/complete without reopening it.
 */
const activeGroupKey = ref<string | null>(null)
const activeGroup = computed(() => {
  if (activeGroupKey.value === null) return null
  const card = bookingCards.value.find((candidate) => candidate.key === activeGroupKey.value)
  return card?.kind === 'group' ? card : null
})
const activeGroupSubtitle = computed(() => {
  const group = activeGroup.value
  if (group === null) return ''
  return `${group.learnerCount} ${group.learnerCount === 1 ? 'learner' : 'learners'} · ${formatDateTime(group.booking.scheduled_at)}`
})

function openParticipants(card: MentorBookingCard) {
  if (card.kind !== 'group') return
  activeGroupKey.value = card.key
}

function closeParticipants() {
  activeGroupKey.value = null
}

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
const historyExpanded = ref(false)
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
const hasAppliedFilters = computed(() => Object.values(filters.value).some((value) => value !== undefined))
// Keep groups identifiable when a search or status filter shows just one learner.
const unfilteredQuery = useMentorBookings({}, { enabled: hasAppliedFilters })
const cancel = useCancelBooking()

/**
 * The backend's accepted-matches endpoint excludes matches with pending or
 * confirmed bookings. Use that same match-level eligibility to hide stale
 * reschedule actions while retaining rejected attempts as history.
 */
const acceptedMatchesQuery = useMentorAcceptedMatches()
const acceptedMatches = computed(() => acceptedMatchesQuery.data.value ?? [])

function canReschedule(booking: MentoringBooking): boolean {
  if (booking.status !== 'rejected' || booking.mentor_post === null) return false

  const postStatus = booking.mentor_post.status
  if (postStatus && !['published', 'paused', 'archived'].includes(postStatus)) return false

  return acceptedMatches.value.some((match) =>
    match.id === booking.peer_learning_match_id
    && match.mentor_post_id === booking.mentor_post?.id
    && match.status === 'accepted'
    && match.requires_confirmation !== true,
  )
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
const bookingCards = computed(() =>
  groupMentorBookings(bookings.value, hasAppliedFilters.value ? unfilteredQuery.data.value : undefined),
)
const allBookings = computed<MentoringBooking[]>(() => [
  ...(query.data.value ?? []),
  ...(hasAppliedFilters.value ? unfilteredQuery.data.value ?? [] : []),
])
// Closed attempts that a newer row for the same learner on the same session
// replaced. They remain in the list as history and never count in a group head.
const supersededIds = computed(() => getSupersededBookingIds(allBookings.value))
const currentCards = computed(() =>
  bookingCards.value.filter((card) => card.kind === 'group'
    || !supersededIds.value.has(card.booking.id)))
const historyCards = computed(() =>
  bookingCards.value.filter((card) => card.kind === 'individual' && supersededIds.value.has(card.booking.id)))
const bookingsLastPage = computed(() =>
  Math.max(1, Math.ceil(currentCards.value.length / ITEMS_PER_PAGE)),
)
const visibleCards = computed(() => {
  const start = (currentPage.value - 1) * ITEMS_PER_PAGE
  return currentCards.value.slice(start, start + ITEMS_PER_PAGE)
})
// History is not paginated with the current list: it is a separate, collapsed
// section, so a superseded attempt stays reachable regardless of the page.
const visibleHistoryCards = computed(() => historyCards.value)

watch(bookingsLastPage, () => {
  if (currentPage.value > bookingsLastPage.value) {
    currentPage.value = bookingsLastPage.value
  }
})
const loading = computed(() =>
  query.isPending.value || (hasAppliedFilters.value && unfilteredQuery.isPending.value),
)
const error = computed(() => query.isError.value)
// Only an unfiltered successful lookup is authoritative about a booking's
// existence; a filtered list naturally omits it.
const unfilteredReady = computed(() =>
  !hasAppliedFilters.value && query.isSuccess.value && !query.isFetching.value,
)
const unfilteredBookingIds = computed(() => {
  const source = hasAppliedFilters.value ? unfilteredQuery : query
  return new Set((source.data.value ?? []).map((booking) => booking.id))
})
const isPending = computed(() => pendingId.value !== null)

const loadErrorMessage = computed(() =>
  getPeerLearningApiErrorMessage(query.error.value, 'load your mentor bookings'),
)

function cardContains(card: (typeof bookingCards.value)[number], id: number | null | undefined): boolean {
  return card.kind === 'group'
    ? card.participants.some((booking) => booking.id === id)
    : card.booking.id === id
}

/**
 * Locate the requested booking in the two rendered collections. Current cards
 * are paginated, so their page is derived from their own index; superseded
 * attempts live in the separate (unpaginated) history list and must never have
 * a current-list page index applied to them.
 */
const linkedCard = computed<{
  card: MentorBookingCard
  kind: 'current' | 'history'
  index: number
} | null>(() => {
  const id = props.focusBookingId
  if (id == null) return null

  const currentIndex = currentCards.value.findIndex((card) => cardContains(card, id))
  if (currentIndex >= 0) {
    return { card: currentCards.value[currentIndex]!, kind: 'current', index: currentIndex }
  }

  const historyIndex = historyCards.value.findIndex((card) => cardContains(card, id))
  if (historyIndex >= 0) {
    return { card: historyCards.value[historyIndex]!, kind: 'history', index: historyIndex }
  }

  return null
})
const linkedCardKey = computed(() => linkedCard.value?.card.key)
const linkedCardKind = computed(() => linkedCard.value?.kind)
const linkedCardPage = computed(() =>
  linkedCard.value?.kind === 'current'
    ? Math.floor(linkedCard.value.index / ITEMS_PER_PAGE) + 1
    : null,
)

/**
 * Resolve the requested booking only once the booking lists (including the
 * unfiltered list used to keep groups identifiable while filtering, which the
 * section reports as loading) have finished loading. A stale or foreign id is
 * simply ignored rather than erroring.
 */
const linkedCardResolved = computed(() => {
  if (loading.value) return null
  const id = props.focusBookingId
  const linked = linkedCard.value
  if (id == null || linked === null || linkedCardKey.value === undefined) return null
  return {
    id,
    linked,
    key: linkedCardKey.value,
    kind: linked.kind,
    page: linkedCardPage.value,
    // Including the counts in the watch key makes a filter change that moves
    // the booking between rendered cards (or removes it entirely) re-run
    // focusing and clear a stale highlight.
    currentCount: currentCards.value.length,
    historyCount: historyCards.value.length,
  }
})

watch(
  linkedCardResolved,
  async (resolved) => {
    if (resolved === null) {
      focusedBookingId.value = null
      // A filter can hide the deep-linked booking from the rendered cards; once
      // the unfiltered lookup is authoritative the missing-booking watcher
      // below decides whether this is a dead link or merely filtered out.
      return
    }

    const { id, linked, kind, page } = resolved
    focusedBookingId.value = id

    if (kind === 'current' && page !== null) {
      currentPage.value = page
    } else if (kind === 'history') {
      // Superseded attempts are rendered in the unpaginated history section.
      historyExpanded.value = true
    }

    await nextTick()

    // A group participant is always present in the modal; open the group only
    // when the participant is actually among its current cards (never for a
    // superseded booking that fell back to the history list).
    if (kind === 'current' && linked.card.kind === 'group') activeGroupKey.value = linked.card.key
    await nextTick()

    const target = linked.card.kind === 'group' && kind === 'current'
      ? document.querySelector<HTMLElement>(`dialog[open] [data-booking-id="${id}"]`)
      : kind === 'history'
        ? document.querySelector<HTMLElement>(`.booking-history [data-booking-id="${id}"]`)
        : listElement.value?.querySelector<HTMLElement>(`[data-booking-id="${id}"]`)

    target?.scrollIntoView({ behavior: 'smooth', block: 'center' })
    target?.focus({ preventScroll: true })
  },
  { immediate: true },
)

/**
 * Report a dead booking deep link only after the unfiltered list has loaded
 * successfully and confirmed the booking is not owned by this mentor. A 401,
 * 403 or generic load failure is left to the section's existing error state.
 */
watch(
  [
    () => props.focusBookingId,
    unfilteredReady,
    unfilteredBookingIds,
    error,
  ],
  ([id, ready, ids, loadError]) => {
    if (id === null || !ready || loadError) return
    if (ids.has(id)) return
    emit('missing-booking')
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
    hour12: true,
  }).format(date)
}

const sessionDateFormatter = new Intl.DateTimeFormat('en-US', {
  timeZone: 'Asia/Yangon',
  dateStyle: 'medium',
})

const sessionTimeFormatter = new Intl.DateTimeFormat('en-US', {
  timeZone: 'Asia/Yangon',
  timeStyle: 'short',
  hour12: true,
})

function sessionStart(booking: MentoringBooking): Date | null {
  const raw = booking.scheduled_at.trim()
  if (!raw) return null

  const hasOffset = /Z$|[+-]\d{2}:?\d{2}$/.test(raw)
  const start = new Date(hasOffset ? raw : `${raw.replace(' ', 'T')}Z`)
  return Number.isNaN(start.getTime()) ? null : start
}

function formatSessionDate(booking: MentoringBooking): string {
  const start = sessionStart(booking)
  return start === null ? 'Not available' : sessionDateFormatter.format(start)
}

function formatSessionTime(booking: MentoringBooking): string {
  const start = sessionStart(booking)
  if (start === null) return 'Not available'

  const end = sessionEnd(booking)
  if (end === null) return sessionTimeFormatter.format(start)

  return `${sessionTimeFormatter.format(start)} – ${sessionTimeFormatter.format(end)}`
}

function closedStatusMessage(status: BookingStatus): string {
  if (status === 'completed') return 'Session completed'
  if (status === 'cancelled') return 'Session cancelled'
  return ''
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

function runCancellation(id: number) {
  if (pendingId.value !== null) return
  pendingId.value = id
  cancel.mutate(id, {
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
  runCancellation(id)
}

/** Dialog dismissed: nothing is cancelled. */
function onDismissCancel() {
  if (pendingId.value !== null) return
  confirmCancelId.value = null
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
  grid-auto-rows: 1fr;
  align-items: stretch;
  gap: 15px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.booking-card {
  display: flex;
  flex-direction: column;
  gap: 11px;
  min-width: 0;
  height: 100%;
  box-sizing: border-box;
  padding: 15px;
  border: 1px solid #e9e3f7;
  border-radius: 15px;
  background: linear-gradient(160deg, #fff, #fcfaff);
  box-shadow: 0 7px 20px #2617480a;
  overflow-wrap: anywhere;
}

.booking-card--history {
  background: #fbfafc;
  box-shadow: none;
}

.booking-history {
  display: grid;
  gap: 10px;
  margin-top: 22px;
  padding-top: 16px;
  border-top: 1px dashed #e9e3f7;
}

.history-heading {
  margin: 0;
}

.history-toggle {
  display: flex;
  align-items: center;
  gap: 8px;
  width: 100%;
  padding: 0;
  border: 0;
  background: none;
  color: var(--text);
  font: inherit;
  font-size: 13px;
  font-weight: 800;
  text-align: left;
  cursor: pointer;
}

.history-toggle:focus-visible {
  outline: 2px solid var(--purple);
  outline-offset: 3px;
}

.history-chevron {
  flex: none;
  margin-left: auto;
  color: var(--muted);
  transition: transform 0.2s ease;
}

.history-chevron--expanded {
  transform: rotate(180deg);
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
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

/* Row styles for the teleported modal live in styles/groupParticipants.css. */
.group-participant:focus-visible,
.view-participants:focus-visible {
  outline: 2px solid var(--purple);
  outline-offset: 3px;
}

.booking-card-body {
  display: flex;
  flex: 1 1 auto;
  flex-direction: column;
  min-width: 0;
}

.booking-card-body > .booking-meta {
  margin-top: auto;
  padding-top: 0;
  border-top: 0;
}

.booking-card-footer {
  display: flex;
  flex-direction: column;
  gap: 9px;
  min-width: 0;
  padding-top: 11px;
  border-top: 1px solid #f0ecfa;
}

.booking-card-footer > :deep(.booking-card-actions) {
  margin-top: 0;
  padding-top: 0;
  border-top: 0;
}

.booking-group-actions > .view-participants {
  width: 100%;
}

.booking-card-status {
  margin: 0;
  color: var(--muted);
  font-size: 12px;
  line-height: 1.4;
}

.booking-group-actions {
  display: flex;
}

.booking-group-actions > .view-participants,
.booking-card-footer > :deep(.booking-card-actions > *) {
  max-width: 100%;
  white-space: normal;
}

.group-participant {
  display: grid;
  gap: 8px;
  min-width: 0;
  padding: 12px;
  border: 1px solid #e9e3f7;
  border-radius: 9px;
  background: #fff;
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
  grid-template-columns: minmax(0, 0.8fr) minmax(0, 1fr) minmax(0, 1.45fr);
  align-items: start;
  gap: 8px;
  margin: 0;
  padding-top: 10px;
  border-top: 1px solid #f0ecfa;
}

.booking-meta-item {
  display: flex;
  min-width: 0;
  flex-direction: column;
  align-items: center;
  gap: 5px;
  text-align: center;
}

.booking-meta-item dt {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  color: var(--muted);
  font-size: 10px;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  white-space: nowrap;
}

.booking-meta-item dt svg {
  flex: none;
  color: #7545ce;
}

.booking-meta-item dd {
  margin: 0;
  font-size: 12px;
  font-weight: 700;
  line-height: 1.4;
  overflow-wrap: anywhere;
}

.booking-meta-time {
  display: flex;
  min-width: 0;
  flex-direction: column;
  align-items: center;
  gap: 2px;
}

.booking-meta-time-range {
  font-size: 11px;
  font-weight: 700;
  line-height: 1.35;
}

.booking-meta-duration {
  color: var(--muted);
  font-size: 11px;
  font-weight: 500;
  line-height: 1.35;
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
    grid-template-columns: minmax(0, 1fr);
  }

  .booking-meta {
    grid-template-columns: 1fr;
  }
}
</style>
