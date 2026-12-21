<template>
  <section class="matched-mentors" aria-labelledby="matched-mentors-title">
    <PageHero
      title="Learning Progress"
      title-id="matched-mentors-title"
      description="Mentors you have been requested to learn with, your session status, and whether a session has been scheduled yet."
      :icon="Sparkles"
    />

    <BaseCard as="section" padded class="panel" aria-labelledby="matches-heading">
      <h2 id="matches-heading" class="sr-only">Mentor matches</h2>
      <div class="matches-toolbar">
        <label class="match-search-field">
          <Search :size="17" aria-hidden="true" />
          <span class="sr-only">Search mentors and learning topics</span>
          <input
            v-model="searchInput"
            type="search"
            maxlength="100"
            placeholder="Search mentors, posts, or topics..."
          />
        </label>
        <div class="match-filters" aria-label="Filter learning requests">
          <select v-model="matchStatus" aria-label="Filter by status">
            <option value="">All statuses</option>
            <option value="pending">Pending</option>
            <option value="accepted">Accepted</option>
            <option value="completed">Completed</option>
          </select>
          <select v-model="topicType" aria-label="Filter by topic type">
            <option value="">All topics</option>
            <option value="official">Official subjects</option>
            <option value="custom">Custom topics</option>
          </select>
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
          <ClearFiltersButton v-if="hasActiveFilters" @clear="clearFilters" />
        </div>
      </div>
      <div v-if="isMatchesLoaded" class="matches-summary" aria-live="polite">
        {{ matches.length }} {{ matches.length === 1 ? 'request' : 'requests' }}
      </div>

      <div v-if="error" class="error-state" role="alert">
        <strong>Mentor matches could not be loaded.</strong>
        <p>{{ loadErrorMessage }}</p>
        <BaseButton variant="outline" size="sm" @click="refetch">
          <RotateCcw :size="15" aria-hidden="true" />
          Try again
        </BaseButton>
      </div>

      <BaseEmptyState
        v-else-if="!loading && !matches.length"
        :title="hasActiveFilters ? 'No matching learning requests' : 'No mentor matches yet'"
        :description="hasActiveFilters
          ? 'Try changing your search or filters.'
          : 'Your pending requests and accepted matches will appear here.'"
      >
        <template #icon><Sparkles :size="38" /></template>
        <template #action>
          <BaseButton size="sm" @click="goToFindMentors">Find Mentors</BaseButton>
        </template>
      </BaseEmptyState>

      <ul v-else-if="!loading" class="match-list">
        <li v-for="match in visibleMatches" :key="match.id" class="match-card">
          <div class="match-card-top">
            <div class="mentor-identity">
              <span class="mentor-avatar" :class="{ 'mentor-avatar--empty': !match.mentor?.avatar_url }">
                <img
                  v-if="match.mentor?.avatar_url"
                  :src="match.mentor.avatar_url"
                  :alt="match.mentor.name"
                />
                <span v-else aria-hidden="true">{{ initials(match.mentor?.name) }}</span>
              </span>
              <div class="mentor-copy">
                <span class="mentor-name">{{ match.mentor?.name ?? 'Mentor' }}</span>
                <span class="mentor-topic">
                  {{ match.mentor_post?.title ?? 'Mentoring session' }}
                  <template v-if="match.topic_title"> · {{ match.topic_title }}</template>
                </span>
                <span
                  v-if="match.mentor_post?.status === 'paused'"
                  class="post-state-chip post-state-chip--paused"
                >
                  Mentor post paused
                </span>
                <span
                  v-else-if="match.mentor_post?.status === 'archived'"
                  class="post-state-chip post-state-chip--archived"
                >
                  Mentor post archived
                </span>
              </div>
            </div>
            <span class="status-badge" :class="`status-badge--${match.status}`">
              {{ match.status }}
            </span>
          </div>

          <div v-if="match.requires_confirmation" class="arrangement-alert" role="status">
            <span class="arrangement-alert-icon" aria-hidden="true">
              <TriangleAlert :size="20" />
            </span>
            <div class="arrangement-alert-copy">
              <strong>Mentor Post Updated</strong>
              <p>The mentor has changed the arrangement you originally agreed to.</p>
              <p v-if="hasActiveBooking(match)" class="arrangement-alert-note">
                Your existing booking is unchanged. Review this update separately.
              </p>
            </div>
            <BaseButton size="sm" variant="outline" @click="openReview(match)">
              Review Changes
            </BaseButton>
          </div>

          <dl class="match-meta">
            <div class="match-meta-item">
              <dt><CalendarCheck :size="14" aria-hidden="true" /> Booking</dt>
              <dd>
                <template v-if="match.booking">
                  <span class="status-badge status-badge--sm" :class="`status-badge--${match.booking.status}`">
                    {{ match.booking.status }}
                  </span>
                  <span class="match-meta-sub">{{ formatDateTime(match.booking.scheduled_at) }}</span>
                </template>
                <template v-else>No booking yet</template>
              </dd>
            </div>
            <div class="match-meta-item">
              <dt><Clock3 :size="14" aria-hidden="true" /> Status</dt>
              <dd>
                <span
                  v-if="requiresLearnerConfirmation(match)"
                  class="awaiting-chip awaiting-chip--confirmation"
                >
                  Awaiting Your Confirmation
                </span>
                <span v-else-if="match.awaiting_scheduling" class="awaiting-chip">
                  Awaiting scheduling
                </span>
                <template v-else-if="match.status === 'completed'">Session completed</template>
                <template v-else-if="match.status === 'pending'">Pending mentor response</template>
                <template v-else>Match {{ match.status }}</template>
                <span
                  v-if="requiresLearnerConfirmation(match)"
                  class="confirmation-help"
                >
                  Review and confirm the latest arrangement before your mentor can schedule a new session.
                </span>
                <!--
                  A paused or archived post does not invalidate anything you
                  already agreed to. It only means the mentor is not taking new
                  learners there, so the status is stated separately from the
                  match and booking status.
                -->
                <span
                  v-if="match.mentor_post?.status === 'paused'"
                  class="confirmation-help"
                >
                </span>
                <span
                  v-else-if="match.mentor_post?.status === 'archived' && match.archived_availability_expired"
                  class="confirmation-help confirmation-help--warning"
                >
                  This mentor post is archived and its availability has expired, so no further session can be scheduled. You can cancel this request if you no longer need it.
                </span>
                <span
                  v-else-if="match.mentor_post?.status === 'archived'"
                  class="confirmation-help"
                >
                  This mentor post is archived and no longer takes new learners. Your accepted match and any existing booking stay valid.
                </span>
              </dd>
            </div>
          </dl>

          <div class="match-card-actions">
            <BaseButton
              v-if="match.booking"
              variant="ghost"
              size="sm"
              @click="goToBookings"
            >
              View Booking
            </BaseButton>
            <span v-else-if="match.status === 'accepted'" class="awaiting-label">
              <template v-if="requiresLearnerConfirmation(match)">
                Confirm the latest arrangement first.
              </template>
              <template v-else>Your mentor will propose a session soon.</template>
            </span>
            <span v-else-if="match.status === 'completed'" class="awaiting-label">
              This mentoring match is complete.
            </span>
            <BaseButton
              v-if="match.status === 'pending' || match.status === 'accepted'"
              variant="danger"
              size="sm"
              @click="requestCancel(match)"
            >
              Cancel Request
            </BaseButton>
          </div>
        </li>
      </ul>

      <BasePagination
        v-if="matches.length > ITEMS_PER_PAGE"
        label="Learning progress pagination"
        :current-page="currentPage"
        :last-page="matchesLastPage"
        :total="matches.length"
        :per-page="ITEMS_PER_PAGE"
        item-label="requests"
        :busy="isBusy"
        @page="currentPage = $event"
      />
    </BaseCard>

    <ReviewArrangementDialog
      :open="reviewMatch !== null"
      :match="reviewMatch"
      :busy="isBusy"
      :notice="reviewNotice"
      :mentor-name="reviewMatch?.mentor?.name ?? 'Your mentor'"
      @confirm="onConfirmChanges"
      @cancel-request="onCancelRequest"
      @close="closeReview"
    />

    <ConfirmDialog
      :open="cancelTarget !== null"
      title="Cancel mentor request?"
      :message="cancelConfirmMessage"
      confirm-label="Cancel Request"
      cancel-label="Keep Request"
      confirm-variant="danger"
      :busy="isCancelling"
      @confirm="onConfirmCancel"
      @cancel="closeCancelConfirm"
    />
  </section>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useInitialLoadingOverlay } from '@/composables/loadingOverlay'
import { useRoute, useRouter } from 'vue-router'
import {
  CalendarCheck,
  CalendarDays,
  Clock3,
  RotateCcw,
  Search,
  Sparkles,
  TriangleAlert,
} from '@lucide/vue'
import PageHero from '@/components/layout/PageHero.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import ClearFiltersButton from '@/components/ui/ClearFiltersButton.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import { ITEMS_PER_PAGE } from '@/constants/pagination'
import { useDebouncedSearch } from '@/composables/useDebouncedSearch'
import {
  useLearnerMatches,
  useConfirmArrangement,
  useCancelLearnerMatch,
} from '../queries/useMentoringBooking'
import { getPeerLearningApiErrorMessage } from '../utils/apiErrorMessage'
import ReviewArrangementDialog from '../components/ReviewArrangementDialog.vue'
import type { LearnerMatch } from '../interfaces/mentoringBooking.interface'
import { useSubjectOfferings } from '../queries/useSubjectOfferings'

const router = useRouter()
const route = useRoute()
const { searchInput, searchTerm, clearSearch } = useDebouncedSearch()
const matchStatus = ref<'pending' | 'accepted' | 'completed' | ''>('')
const topicType = ref<'official' | 'custom' | ''>('')
const academicYearId = ref<number | null>(null)
const yearLevelId = ref<number | null>(null)
const currentPage = ref(1)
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
const matchFilters = computed(() => ({
  search: searchTerm.value || undefined,
  status: matchStatus.value || undefined,
  topic_type: topicType.value || undefined,
  academic_year_id: academicYearId.value || undefined,
  year_level_id: yearLevelId.value || undefined,
}))
const hasActiveFilters = computed(() => Boolean(
  searchInput.value.trim()
  || searchTerm.value
  || matchStatus.value
  || topicType.value
  || academicYearId.value
  || yearLevelId.value,
))
watch(
  [searchTerm, matchStatus, topicType, academicYearId, yearLevelId],
  () => {
    currentPage.value = 1
  },
  { flush: 'sync' },
)
const query = useLearnerMatches(matchFilters)
const confirmArrangement = useConfirmArrangement()
const cancelLearnerMatch = useCancelLearnerMatch()
const isMatchesLoaded = computed(() => query.isSuccess.value)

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
  matchStatus.value = ''
  topicType.value = ''
  academicYearId.value = null
  yearLevelId.value = null
}

const reviewMatch = ref<LearnerMatch | null>(null)
const reviewNotice = ref('')
const cancelTarget = ref<LearnerMatch | null>(null)
const isConfirming = computed(() => confirmArrangement.isPending.value)
const isCancelling = computed(() => cancelLearnerMatch.isPending.value)
const isBusy = computed(() => isConfirming.value || isCancelling.value)

/** A proposed or confirmed booking is the only booking that still pins a seat. */
function hasActiveBooking(match: LearnerMatch | null): boolean {
  return match?.booking?.status === 'pending' || match?.booking?.status === 'confirmed'
}

/**
 * An accepted learner with no active booking must acknowledge the latest
 * arrangement before the mentor can propose a new session. This is separate
 * from the normal "awaiting scheduling" state.
 */
function requiresLearnerConfirmation(match: LearnerMatch): boolean {
  return match.status === 'accepted'
    && match.requires_confirmation === true
    && !hasActiveBooking(match)
}

const cancelConfirmMessage = computed(() => {
  if (hasActiveBooking(cancelTarget.value)) {
    return 'This withdraws your request and releases the seat. '
      + 'Your active booking for this mentor will also be cancelled, releasing the occupied capacity.'
  }

  return 'This withdraws your request and releases the seat. '
    + 'Any pending or confirmed session for this match will also be cancelled.'
})

function openReview(match: LearnerMatch): void {
  reviewNotice.value = ''
  reviewMatch.value = match
}

function closeReview(): void {
  if (isBusy.value) return
  reviewNotice.value = ''
  reviewMatch.value = null
}

/** Runs only from an explicit Confirm Changes click, never automatically. */
function onConfirmChanges(): void {
  const match = reviewMatch.value
  const version = match?.arrangement_version

  if (!match || typeof version !== 'number' || isBusy.value) return

  confirmArrangement.mutate(
    { matchId: match.id, version },
    {
      onSuccess: () => {
        reviewNotice.value = ''
        reviewMatch.value = null
      },
      onError: () => {
        // A stale version means the mentor edited again. Keep the dialog open so
        // the learner re-reads the refreshed arrangement instead of silently
        // acknowledging a change they never saw. Polling alone never replaces
        // the version shown in the open dialog; only this explicit refetch does.
        reviewNotice.value = 'The mentor updated this arrangement again. '
          + 'Review the latest details before confirming.'
        void query.refetch().then((result) => {
          const latest = result.data?.find((item) => item.id === match.id)

          if (latest && reviewMatch.value?.id === match.id) {
            reviewMatch.value = latest
          }
        })
      },
    },
  )
}

function requestCancel(match: LearnerMatch): void {
  if (isBusy.value) return
  cancelTarget.value = match
}

/** The dialog's Cancel Request button asks the learner to confirm first. */
function onCancelRequest(): void {
  if (reviewMatch.value) {
    requestCancel(reviewMatch.value)
  }
}

function closeCancelConfirm(): void {
  if (isCancelling.value) return
  cancelTarget.value = null
}

function onConfirmCancel(): void {
  const match = cancelTarget.value
  if (!match || isCancelling.value) return

  cancelLearnerMatch.mutate(match.id, {
    onSuccess: () => {
      cancelTarget.value = null
      reviewMatch.value = null
    },
    onError: () => {
      cancelTarget.value = null
      void query.refetch()
    },
  })
}

const matches = computed<LearnerMatch[]>(() => query.data.value ?? [])
const matchesLastPage = computed(() =>
  Math.max(1, Math.ceil(matches.value.length / ITEMS_PER_PAGE)),
)
const visibleMatches = computed(() => {
  const start = (currentPage.value - 1) * ITEMS_PER_PAGE
  return matches.value.slice(start, start + ITEMS_PER_PAGE)
})

watch(matches, () => {
  if (currentPage.value > matchesLastPage.value) {
    currentPage.value = matchesLastPage.value
  }
})

const deepLinkedMatchId = computed<number | null>(() => {
  const raw = route.query.match
  const value = Array.isArray(raw) ? raw[0] : raw

  if (typeof value !== 'string' || !/^\d+$/.test(value)) return null

  const id = Number(value)
  return Number.isSafeInteger(id) && id > 0 ? id : null
})
let lastOpenedDeepLinkedMatchId: number | null = null

function matchPage(matchId: number, currentMatches: LearnerMatch[]): number {
  const index = currentMatches.findIndex((item) => item.id === matchId)
  return index < 0 ? 1 : Math.floor(index / ITEMS_PER_PAGE) + 1
}

watch(
  [deepLinkedMatchId, matches],
  ([matchId, currentMatches]) => {
    if (matchId === null) {
      lastOpenedDeepLinkedMatchId = null
      return
    }
    if (matchId === lastOpenedDeepLinkedMatchId) return

    const match = currentMatches.find((item) => item.id === matchId)
    if (!match) return

    lastOpenedDeepLinkedMatchId = matchId
    currentPage.value = matchPage(matchId, currentMatches)
    if (match.requires_confirmation) {
      openReview(match)
    }
  },
  { immediate: true, flush: 'post' },
)
const loading = computed(() => query.isLoading.value)
useInitialLoadingOverlay(loading)
const error = computed(() => query.isError.value)

const loadErrorMessage = computed(() =>
  getPeerLearningApiErrorMessage(query.error.value, 'load your mentor matches'),
)

function refetch() {
  void query.refetch()
}

function goToBookings() {
  void router.push({ name: 'peer-learning-bookings' })
}

function goToFindMentors() {
  void router.push({ name: 'find-mentors' })
}

function initials(name?: string): string {
  if (!name) return '?'
  return name
    .split(' ')
    .map((part) => part.charAt(0))
    .join('')
    .slice(0, 2)
    .toUpperCase()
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
</script>

<style scoped>
.matched-mentors {
  display: grid;
  gap: 18px;
  color: var(--text);
}

.panel {
  display: grid;
  gap: 12px;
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

.matches-summary {
  width: 100%;
  margin: 0 0 6px;
  color: var(--muted);
  font-size: 12px;
  font-weight: 650;
  text-align: right;
}

.matches-toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 10px 14px;
}

.match-search-field {
  display: flex;
  flex: 1 1 240px;
  width: 100%;
  min-width: 180px;
  max-width: 330px;
  min-height: 38px;
  align-items: center;
  gap: 8px;
  padding: 0 11px;
  border: 1px solid #e2dcf2;
  border-radius: 9px;
  background: #fff;
  color: #817998;
  font: inherit;
  font-size: 12px;
}

.match-search-field:focus-within {
  border-color: #966cf0;
  box-shadow: 0 0 0 3px #966cf01a;
}

.match-search-field input {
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

.match-filters {
  display: flex;
  flex: 0 1 auto;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
  margin-left: auto;
}

.match-filters select {
  min-width: 125px;
  min-height: 36px;
  padding: 6px 9px;
  border: 1px solid #dcd8ef;
  border-radius: 8px;
  background: #fff;
  color: var(--text);
  font: inherit;
  font-size: 12px;
}

.match-filters select:disabled {
  border-color: #e7e3ed;
  background: #f5f4f8;
  color: #9994a6;
  cursor: not-allowed;
}

.error-state {
  color: var(--danger);
}

.error-state p {
  margin: 5px 0 10px;
}

.match-list {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 15px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.match-card {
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

.match-card:hover {
  transform: translateY(-2px);
  border-color: #cfc4e7;
  box-shadow: 0 5px 14px rgb(25 20 45 / 8%);
}

.match-card.selected {
  border-color: var(--purple);
  box-shadow: 0 0 0 2px rgb(114 70 219 / 12%);
}


.match-card-top {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px;
}

.mentor-identity {
  display: flex;
  align-items: center;
  gap: 11px;
  min-width: 0;
}

.mentor-avatar {
  display: grid;
  flex: none;
  width: 42px;
  height: 42px;
  place-items: center;
  overflow: hidden;
  border-radius: 50%;
  background: #ede6ff;
  color: #6541bb;
  font-size: 14px;
  font-weight: 800;
}

.mentor-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.mentor-avatar--empty {
  background: #f3edff;
}

.mentor-copy {
  min-width: 0;
}

.mentor-name {
  display: block;
  font-size: 14px;
  font-weight: 700;
  overflow-wrap: anywhere;
}

.mentor-topic {
  display: block;
  margin-top: 2px;
  color: var(--muted);
  font-size: 12px;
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

.status-badge--sm {
  padding: 2px 8px;
  font-size: 10px;
}

.status-badge--accepted {
  background: #e7f0ff;
  color: #1f5fbf;
}

.status-badge--completed {
  background: #e9f7f1;
  color: #197b5d;
}

.status-badge--pending {
  background: #fff6e5;
  color: #9a6a00;
}

.status-badge--confirmed {
  background: #e9f7f1;
  color: #197b5d;
}

.status-badge--rejected,
.status-badge--cancelled {
  background: #fff1f3;
  color: #b43a52;
}

.arrangement-alert {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: start;
  gap: 10px;
  padding: 12px 14px;
  border: 1px solid #f0dcae;
  border-radius: 11px;
  background: #fffaf0;
  color: #7d5a00;
}

.arrangement-alert-icon {
  display: grid;
  width: 30px;
  height: 30px;
  place-items: center;
  border-radius: 50%;
  background: #fff1cf;
  color: #9a6a00;
}

.arrangement-alert-copy {
  min-width: 0;
}

.arrangement-alert-copy strong {
  display: block;
  font-size: 13px;
}

.arrangement-alert-copy p {
  margin: 3px 0 0;
  font-size: 12px;
  line-height: 1.5;
}

.arrangement-alert-note {
  color: #8a6100;
  font-weight: 600;
}

.arrangement-alert :deep(button) {
  align-self: center;
  white-space: nowrap;
}

.awaiting-chip--confirmation {
  background: #fff1cf;
  color: #8a6100;
}

.confirmation-help {
  display: block;
  margin-top: 5px;
  color: var(--muted);
  font-size: 11px;
  line-height: 1.45;
}

.confirmation-help--warning {
  color: #8a5a00;
  font-weight: 600;
}

.post-state-chip {
  display: inline-block;
  margin-top: 4px;
  padding: 2px 8px;
  border-radius: 999px;
  font-size: 10px;
  font-weight: 750;
}

.post-state-chip--paused {
  background: #fff6df;
  color: #9a7112;
}

.post-state-chip--archived {
  background: #f0eff5;
  color: #77718f;
}

.match-meta {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px;
  margin: 0;
  padding-top: 11px;
  border-top: 1px solid #f0ecfa;
}

.match-meta-item {
  min-width: 0;
}

.match-meta-item dt {
  display: flex;
  align-items: center;
  gap: 5px;
  color: var(--muted);
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

.match-meta-item dd {
  margin: 5px 0 0;
  font-size: 13px;
  overflow-wrap: anywhere;
}

.match-meta-sub {
  display: inline-block;
  margin-left: 6px;
  color: var(--muted);
  font-size: 11px;
}

.awaiting-chip {
  display: inline-flex;
  align-items: center;
  padding: 3px 9px;
  border-radius: 999px;
  background: #fff6e5;
  color: #9a6a00;
  font-size: 11px;
  font-weight: 700;
}

.match-card-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  margin-top: auto;
  padding-top: 11px;
  border-top: 1px solid #f0ecfa;
}

.awaiting-label {
  color: var(--muted);
  font-size: 12px;
}

@media (max-width: 760px) {
  .matches-toolbar {
    align-items: flex-start;
  }

  .match-filters {
    width: 100%;
    justify-content: flex-end;
  }

  .match-filters select {
    flex: 1 1 125px;
  }

  .match-list {
    grid-template-columns: 1fr;
  }

  .match-meta {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 560px) {
  .arrangement-alert {
    grid-template-columns: auto minmax(0, 1fr);
  }

  .arrangement-alert :deep(button) {
    grid-column: 1 / -1;
    justify-self: start;
  }
}
</style>
