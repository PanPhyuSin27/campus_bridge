<template>
  <section class="my-bookings" aria-labelledby="my-bookings-title">
    <PageHero
      title="My Mentoring Bookings"
      title-id="my-bookings-title"
      description="Review the mentoring sessions you have been invited to, confirm your place, and join your meetings."
      :icon="CalendarDays"
    />

    <BaseCard as="section" padded class="panel" aria-labelledby="bookings-heading">
      <div class="booking-filter-toolbar" role="group" aria-label="Search and filter my bookings">
        <label class="booking-search-field">
          <Search :size="16" aria-hidden="true" />
          <span class="sr-only">Search my bookings</span>
          <input
            v-model="searchInput"
            type="search"
            maxlength="100"
            placeholder="Search mentors, topics, or posts..."
          />
        </label>

        <div class="booking-filter-controls">
          <label class="booking-filter-field">
            <span class="sr-only">Filter by post</span>
            <select v-model="mentorPostId" aria-label="Filter by post">
              <option :value="null">All posts</option>
              <option v-for="option in postFilterOptions" :key="option.id" :value="option.id">
                {{ option.label }}
              </option>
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
            <span class="sr-only">Filter by session mode</span>
            <select v-model="modeFilter" aria-label="Filter by session mode">
              <option value="">All modes</option>
              <option value="online">Online</option>
              <option value="in_person">In person</option>
            </select>
          </label>
          <label class="booking-filter-field">
            <span class="sr-only">Bookings on or after this date</span>
            <input
              v-model="dateFrom"
              :max="dateTo || undefined"
              type="date"
              aria-label="Bookings on or after this date"
            />
          </label>
          <label class="booking-filter-field">
            <span class="sr-only">Bookings on or before this date</span>
            <input
              v-model="dateTo"
              :min="dateFrom || undefined"
              type="date"
              aria-label="Bookings on or before this date"
            />
          </label>
          <ClearFiltersButton v-if="hasActiveFilters" @clear="clearFilters" />
        </div>
      </div>
      <div v-if="!loading && !error" class="bookings-summary" aria-live="polite">
        {{ bookings.length }} {{ hasActiveFilters ? 'matching' : 'total' }}
        {{ bookings.length === 1 ? 'booking' : 'bookings' }}
      </div>

      <div v-if="error" class="error-state" role="alert">
        <strong>Mentoring bookings could not be loaded.</strong>
        <p>{{ loadErrorMessage }}</p>
        <BaseButton variant="outline" size="sm" @click="refetch">
          <RotateCcw :size="15" aria-hidden="true" />
          Try again
        </BaseButton>
      </div>

      <BaseEmptyState
        v-else-if="!loading && !bookings.length"
        :title="hasActiveFilters ? 'No matching bookings' : 'No bookings yet'"
        :description="hasActiveFilters
          ? 'Try changing your search or filters.'
          : 'When a mentor proposes a session, it will appear here for you to confirm.'"
      >
        <template #icon><CalendarDays :size="38" /></template>
      </BaseEmptyState>

      <ul v-else-if="!loading" class="booking-list">
        <li
          v-for="booking in visibleBookings"
          :id="`learner-booking-${booking.id}`"
          :key="booking.id"
          class="booking-card"
          :class="{ 'booking-card--focused': booking.id === focusedBookingId }"
        >
          <div class="booking-card-top">
            <div class="booking-topic">
              <span class="booking-topic-title">{{ booking.mentor_post?.title ?? 'Mentoring session' }}</span>
              <span class="booking-mentor">with {{ booking.mentor?.name ?? 'your mentor' }}</span>
              <span class="booking-post-topics">
                {{ booking.mentor_post?.topic_titles?.join(', ') || 'No post topic specified' }}
              </span>
            </div>
            <span class="status-badge" :class="`status-badge--${booking.status}`">
              {{ booking.status }}
            </span>
          </div>

          <div class="booking-card-body">
            <dl class="booking-meta">
              <div class="booking-meta-item">
                <dt><MapPin :size="14" aria-hidden="true" /> Mode</dt>
                <dd>{{ formatMode(booking.mode) }}</dd>
              </div>
              <div class="booking-meta-item">
                <dt><CalendarDays :size="14" aria-hidden="true" /> Date</dt>
                <dd>{{ formatSessionDate(booking) }}</dd>
              </div>
              <div class="booking-meta-item">
                <dt><Clock3 :size="14" aria-hidden="true" /> Time</dt>
                <dd class="booking-meta-time">
                  <span class="booking-meta-time-range">{{ formatSessionTime(booking) }}</span>
                  <span class="booking-meta-duration">{{ booking.duration_minutes }} minutes</span>
                </dd>
              </div>
            </dl>
          </div>

          <div class="booking-card-footer">
            <p v-if="closedHint(booking.status)" class="closed-hint">
              {{ closedHint(booking.status) }}
            </p>
            <div class="booking-card-actions">
              <template v-if="booking.status === 'pending'">
                <BaseButton
                  size="sm"
                  :disabled="isPending"
                  @click="onConfirm(booking.id)"
                >
                  {{ pendingId === booking.id ? 'Confirming...' : 'Confirm' }}
                </BaseButton>
                <BaseButton
                  size="sm"
                  variant="danger"
                  :disabled="isPending"
                  @click="onReject(booking.id)"
                >
                  Decline Session
                </BaseButton>
              </template>

              <BaseButton
                v-if="booking.status === 'pending' || booking.status === 'confirmed'"
                size="sm"
                variant="danger"
                :disabled="isPending"
                @click="onCancel(booking.id)"
              >
                Cancel Booking
              </BaseButton>

              <a
                v-if="booking.status === 'confirmed' && booking.mode === 'online' && booking.location_or_link"
                class="join-link"
                :href="booking.location_or_link"
                target="_blank"
                rel="noopener noreferrer"
              >
                <Video :size="15" aria-hidden="true" />
                Join Meeting
              </a>

              <span
                v-if="booking.status === 'confirmed' && booking.mode === 'in_person' && booking.location_or_link"
                class="location-chip"
              >
                <MapPin :size="15" aria-hidden="true" />
                {{ booking.location_or_link }}
              </span>
            </div>
          </div>
        </li>
      </ul>

      <BasePagination
        v-if="!loading && !error && bookings.length > ITEMS_PER_PAGE"
        label="My mentoring bookings pagination"
        :current-page="currentPage"
        :last-page="bookingsLastPage"
        :total="bookings.length"
        :per-page="ITEMS_PER_PAGE"
        item-label="bookings"
        :busy="isPending"
        @page="currentPage = $event"
      />
    </BaseCard>

    <ConfirmDialog
      :open="confirmDialogOpen"
      :title="confirmDialogTitle"
      :message="confirmDialogMessage"
      :confirm-label="confirmDialogConfirmLabel"
      :cancel-label="confirmDialogCancelLabel"
      confirm-variant="danger"
      :busy="isPending"
      @confirm="onConfirmDialog"
      @cancel="onCancelDialog"
    />
  </section>
</template>

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useInitialLoadingOverlay } from '@/composables/loadingOverlay'
import { useRoute, useRouter } from 'vue-router'
import { isHttpNotFoundError, redirectToNotFound } from '@/router/notFoundHandling'
import { isPositiveSafeIntegerRouteId } from '@/router/routeValidation'
import {
  CalendarDays,
  Clock3,
  MapPin,
  RotateCcw,
  Search,
  Video,
} from '@lucide/vue'
import PageHero from '@/components/layout/PageHero.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import { ITEMS_PER_PAGE } from '@/constants/pagination'
import { useDebouncedSearch } from '@/composables/useDebouncedSearch'
import ClearFiltersButton from '@/components/ui/ClearFiltersButton.vue'
import {
  useLearnerBookings,
  useConfirmBooking,
  useRejectBooking,
  useCancelBooking,
} from '../queries/useMentoringBooking'
import { getPeerLearningApiErrorMessage } from '../utils/apiErrorMessage'
import { sortBookingsByLatestActivity } from '../utils/sortBookingsByLatestActivity'
import type {
  BookingMode,
  BookingStatus,
  LearnerBookingFilters,
  MentoringBooking,
} from '../interfaces/mentoringBooking.interface'

const { searchInput, searchTerm, clearSearch } = useDebouncedSearch()
const route = useRoute()
const router = useRouter()
const focusedBookingId = computed<number | null>(() =>
  isPositiveSafeIntegerRouteId(route.query.booking),
)
const mentorPostId = ref<number | null>(null)
const modeFilter = ref<BookingMode | ''>('')
const statusFilter = ref<BookingStatus | ''>('')
const dateFrom = ref('')
const dateTo = ref('')
const currentPage = ref(1)
const bookingStatuses: BookingStatus[] = [
  'pending', 'confirmed', 'completed', 'cancelled', 'rejected',
]
const filters = computed<LearnerBookingFilters>(() => ({
  search: searchTerm.value || undefined,
  mentor_post_id: mentorPostId.value ?? undefined,
  mode: modeFilter.value || undefined,
  status: statusFilter.value || undefined,
  date_from: dateFrom.value || undefined,
  date_to: dateTo.value || undefined,
}))
watch(
  [searchTerm, mentorPostId, modeFilter, statusFilter, dateFrom, dateTo],
  () => {
    currentPage.value = 1
  },
  { flush: 'sync' },
)
const hasActiveFilters = computed(() => Boolean(
  searchInput.value.trim() || searchTerm.value || mentorPostId.value !== null
  || modeFilter.value || statusFilter.value
  || dateFrom.value || dateTo.value,
))

function clearFilters(): void {
  clearSearch()
  mentorPostId.value = null
  modeFilter.value = ''
  statusFilter.value = ''
  dateFrom.value = ''
  dateTo.value = ''
}

function formatStatus(status: BookingStatus): string {
  return status.replace('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase())
}

const allBookingsQuery = useLearnerBookings()
const query = useLearnerBookings(filters)
const confirm = useConfirmBooking()
const reject = useRejectBooking()
const cancel = useCancelBooking()

const pendingId = ref<number | null>(null)

/** Which confirmation the learner is currently answering, if any. */
const pendingAction = ref<{ id: number; action: 'reject' | 'cancel' } | null>(null)

const confirmDialogOpen = computed(() => pendingAction.value !== null)
const confirmDialogIsCancel = computed(() => pendingAction.value?.action === 'cancel')
const confirmDialogTitle = computed(() => (
  confirmDialogIsCancel.value ? 'Cancel Mentoring Booking?' : 'Decline Proposed Session?'
))
const confirmDialogMessage = computed(() => (
  confirmDialogIsCancel.value
    ? 'This will cancel the mentoring booking and its associated request. '
      + 'Neither party will be able to reschedule it. '
      + 'Other participants\' bookings will not be affected.'
    : 'Your mentoring request will remain accepted. '
      + 'Your mentor can propose another session time.'
))
const confirmDialogConfirmLabel = computed(() => (
  confirmDialogIsCancel.value ? 'Cancel Booking' : 'Decline Session'
))
const confirmDialogCancelLabel = computed(() => (
  confirmDialogIsCancel.value ? 'Keep Booking' : 'Go Back'
))

const allBookings = computed<MentoringBooking[]>(() =>
  sortBookingsByLatestActivity(allBookingsQuery.data.value ?? []),
)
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
let lastScrolledBookingId: number | null = null

watch(
  [focusedBookingId, bookings, loading],
  async ([bookingId, currentBookings, isLoading]) => {
    if (isLoading || bookingId === null || bookingId === lastScrolledBookingId) return
    const bookingIndex = currentBookings.findIndex((booking) => booking.id === bookingId)
    if (bookingIndex < 0) return

    currentPage.value = Math.floor(bookingIndex / ITEMS_PER_PAGE) + 1
    // Pagination is a separate render step; wait for it before scrolling.
    await nextTick()
    await nextTick()
    document.getElementById(`learner-booking-${bookingId}`)?.scrollIntoView({
      behavior: 'smooth',
      block: 'center',
    })
    lastScrolledBookingId = bookingId
  },
  { immediate: true },
)

/**
 * A booking deep link that is absent from an authoritative successful unfiltered
 * lookup is a dead link. Authorization (401/403) and generic failures keep the
 * page's retryable error state instead of being flattened into a 404.
 */
const unfilteredBookingsReady = computed(() =>
  allBookingsQuery.isSuccess.value && !allBookingsQuery.isFetching.value,
)

watch(
  [
    focusedBookingId,
    unfilteredBookingsReady,
    () => allBookingsQuery.isError.value,
    () => allBookingsQuery.error.value,
    allBookings,
  ],
  ([bookingId, ready, isError, loadError, loadedBookings]) => {
    if (bookingId === null) return
    if (isError) {
      // Only a real backend 404 is a dead link; 401/403 and generic failures
      // keep the page's authorization and retryable error behavior.
      if (isHttpNotFoundError(loadError)) redirectToNotFound(router)
      return
    }
    if (!ready) return
    if (!loadedBookings.some((booking) => booking.id === bookingId)) {
      redirectToNotFound(router)
    }
  },
  { immediate: true },
)
const postFilterOptions = computed(() => {
  const options = new Map<number, string>()

  for (const booking of allBookingsQuery.data.value ?? []) {
    const post = booking.mentor_post
    if (!post || options.has(post.id)) continue

    const topics = post.topic_titles.join(', ') || 'No topic specified'
    const mentorName = booking.mentor?.name ?? 'Mentor'
    options.set(post.id, `${topics} — ${mentorName} (${post.title})`)
  }

  return [...options].map(([id, label]) => ({ id, label }))
})

useInitialLoadingOverlay(loading)
const error = computed(() => query.isError.value)
const isPending = computed(() => pendingId.value !== null)

const loadErrorMessage = computed(() =>
  getPeerLearningApiErrorMessage(query.error.value, 'load your mentoring bookings'),
)

function refetch() {
  void query.refetch()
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

  const end = new Date(start.getTime() + booking.duration_minutes * 60_000)
  return `${sessionTimeFormatter.format(start)} – ${sessionTimeFormatter.format(end)}`
}

function formatMode(mode: string): string {
  return mode === 'in_person' ? 'In person' : 'Online'
}

/** Explains why a closed booking shows no actions. */
function closedHint(status: BookingStatus): string {
  switch (status) {
    case 'rejected':
      return 'This proposal was declined. Your mentor can propose a new time.'
    case 'cancelled':
      return 'This session was cancelled. Your mentor can propose a new time.'
    case 'completed':
      return 'This session is complete.'
    default:
      return ''
  }
}

function runMutation(
  id: number,
  action: 'confirm' | 'reject' | 'cancel',
) {
  if (pendingId.value !== null) return

  // Confirming needs no confirmation step. Declining and cancelling do, and
  // their dialog is only shown here; the mutation runs from onConfirm.
  if (action !== 'confirm') {
    pendingAction.value = { id, action }
    return
  }

  pendingId.value = id
  confirm.mutate(id, {
    onSettled: () => {
      pendingId.value = null
    },
  })
}

/** Dialog confirmed: perform the mutation. Dismissal never reaches here. */
function onConfirmDialog() {
  const action = pendingAction.value
  if (action === null || pendingId.value !== null) return

  pendingAction.value = null
  pendingId.value = action.id

  const mutation = action.action === 'reject' ? reject : cancel
  mutation.mutate(action.id, {
    onSettled: () => {
      pendingId.value = null
    },
  })
}

/** Dialog dismissed: no mutation is performed. */
function onCancelDialog() {
  if (pendingId.value !== null) return
  pendingAction.value = null
}

function onConfirm(id: number) {
  runMutation(id, 'confirm')
}

function onReject(id: number) {
  runMutation(id, 'reject')
}

function onCancel(id: number) {
  runMutation(id, 'cancel')
}
</script>

<style scoped>
.my-bookings {
  display: grid;
  gap: 18px;
  color: var(--text);
}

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

.booking-filter-toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  margin: 0;
}

.bookings-summary {
  display: flex;
  justify-content: flex-end;
  margin: 10px 0 18px;
  color: var(--muted);
  font-size: 12px;
  font-weight: 650;
  text-align: right;
}

.booking-search-field {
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

.booking-search-field:focus-within {
  border-color: #9b79ed;
  box-shadow: 0 0 0 3px #7435ec14;
}

.booking-search-field input {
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

.booking-filter-controls {
  display: flex;
  flex: 0 1 auto;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  margin-left: auto;
}

.booking-filter-field select,
.booking-filter-field input {
  box-sizing: border-box;
  height: 36px;
  border: 1px solid #e2dcf2;
  border-radius: 8px;
  background: #fff;
  color: var(--text);
  font: inherit;
  font-size: 12px;
}

.booking-filter-field select {
  width: 132px;
  min-width: 125px;
  padding: 0 26px 0 9px;
}

.booking-filter-field input {
  width: 140px;
  min-width: 125px;
  padding: 0 8px;
}

.booking-filter-field select:focus,
.booking-filter-field input:focus {
  border-color: #9b79ed;
  outline: 2px solid #7435ec20;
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
  color: var(--text);
  font-family: inherit;
  font-size: 15px;
  line-height: 1.4;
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
.booking-card--focused {
  border-color: var(--primary, #7137e8);
  background: #fbf8ff;
  box-shadow: 0 0 0 3px #7137e81a, 0 8px 22px #26174812;
}

.booking-card-top {
  display: flex;
  align-items: center;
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
  grid-template-columns: minmax(0, 0.8fr) minmax(0, 1fr) minmax(0, 1.45fr);
  align-items: start;
  gap: 8px;
  margin: 0;
  padding-top: 10px;
  border-top: 1px solid #f0ecfa;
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

.booking-card-actions {
  display: flex;
  width: 100%;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  margin-top: 0;
  padding-top: 0;
  border-top: 0;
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

.closed-hint {
  margin: 0;
  color: var(--muted);
  font-size: 12px;
  line-height: 1.4;
}

@media (max-width: 760px) {
  .booking-filter-toolbar {
    align-items: stretch;
    flex-direction: column;
  }

  .booking-search-field {
    flex-basis: auto;
    max-width: 330px;
  }

  .booking-filter-controls {
    justify-content: flex-start;
    margin-left: 0;
  }

  .booking-filter-field {
    flex: 1 1 135px;
  }

  .booking-filter-field select,
  .booking-filter-field input {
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
