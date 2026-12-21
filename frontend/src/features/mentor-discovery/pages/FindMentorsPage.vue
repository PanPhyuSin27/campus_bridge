<script setup lang="ts">
import BasePagination from '@/components/ui/BasePagination.vue'
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { isHttpNotFoundError, redirectToNotFound } from '@/router/notFoundHandling'
import { isPositiveSafeIntegerRouteId } from '@/router/routeValidation'
import { useInitialLoadingOverlay } from '@/composables/loadingOverlay'
import {
  GraduationCap,
  Handshake,
  Sparkles,
  UsersRound,
} from '@lucide/vue'
import PageHero from '@/components/layout/PageHero.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import MentorCard from '../components/MentorCard.vue'
import MentorFilters from '../components/MentorFilters.vue'
import MentorProfileDetails from '../components/MentorProfileDetails.vue'
import PublicMentorPostDetails from '../components/PublicMentorPostDetails.vue'
import RecommendedMentorCard from '../components/RecommendedMentorCard.vue'
import type {
  MentorDiscoveryFilters,
  MentorTopicType,
} from '../interfaces/mentorDiscovery.interface'
import {
  useMentorDiscovery,
  useMentorFilterOptions,
  useMentorRecommendations,
} from '../queries/useMentorDiscovery'
import {
  getMentorDiscoveryApiError,
  isMentorRecommendationNotOpenError,
} from '../utils/apiErrorMessage'

const route = useRoute()
const router = useRouter()

/**
 * Recommendation context: set when arriving from "View Recommended Mentors"
 * on a Learning Request. Absent for the normal discovery experience.
 */
const recommendationRequestId = computed<number | null>(() =>
  isPositiveSafeIntegerRouteId(route.query.learningRequest),
)
const isRecommendationMode = computed(() => recommendationRequestId.value !== null)

const search = ref('')
const searchTerm = ref('')
const topicType = ref<MentorTopicType | ''>('')
const academicYearId = ref<number | null>(null)
const yearLevelId = ref<number | null>(null)
const availabilityDate = ref('')
const currentPage = ref(1)

const profileDialog = ref<HTMLDialogElement | null>(null)
const postDialog = ref<HTMLDialogElement | null>(null)
const selectedMentorId = ref<number | null>(null)
const selectedPostId = ref<number | null>(null)

let searchDebounce: ReturnType<typeof setTimeout> | undefined

const filters = computed<MentorDiscoveryFilters>(() => ({
  search: searchTerm.value || undefined,
  topic_type: topicType.value || undefined,
  academic_year_id: academicYearId.value ?? undefined,
  year_level_id: yearLevelId.value ?? undefined,
  availability_date: availabilityDate.value || undefined,
  per_page: 12,
  page: currentPage.value,
}))

const {
  data: mentorPage,
  isPending,
  isLoading,
  isError,
  error,
} = useMentorDiscovery(filters)

const {
  data: filterOptions,
  isPending: filtersPending,
  isLoading: filtersLoading,
  isError: filtersError,
  error: filterOptionsError,
  refetch: refetchFilterOptions,
} = useMentorFilterOptions()

const {
  data: recommendationResult,
  isPending: recommendationsPending,
  isLoading: recommendationsLoading,
  isError: recommendationsError,
  error: recommendationsErrorValue,
  refetch: refetchRecommendations,
} = useMentorRecommendations(recommendationRequestId)
useInitialLoadingOverlay(computed(() =>
  isLoading.value
  || filtersLoading.value
  || (isRecommendationMode.value && recommendationsLoading.value),
))

const recommendationsNotOpen = computed(() =>
  isMentorRecommendationNotOpenError(recommendationsErrorValue.value),
)
const recommendationsNotFound = computed(() =>
  isHttpNotFoundError(recommendationsErrorValue.value),
)

// A learning request the backend does not recognize (missing, foreign or
// deleted) is a dead deep link: send it to the full-screen not-found route
// instead of showing a retryable error for a resource that will never exist.
watch(
  recommendationsNotFound,
  (missing) => {
    if (missing) redirectToNotFound(router)
  },
  { immediate: true },
)
const recommendationsErrorMessage = computed(() =>
  getMentorDiscoveryApiError(
    recommendationsErrorValue.value,
    'load recommended mentors',
  ),
)

/** Topic shown above the ranked cards in recommendation mode. */
const recommendationTopic = computed(() => {
  const firstPost = recommendationResult.value?.data[0]?.compatible_posts[0]

  return firstPost?.topics[0]?.title ?? null
})

function exitRecommendationMode(): void {
  void router.replace({ name: 'find-mentors' })
}

const errorMessage = computed(() =>
  getMentorDiscoveryApiError(error.value, 'load mentors'),
)
const filterOptionsErrorMessage = computed(() =>
  getMentorDiscoveryApiError(filterOptionsError.value, 'load mentor filters'),
)
const hasActiveFilters = computed(() =>
  Boolean(
    searchTerm.value
      || topicType.value
      || academicYearId.value
      || yearLevelId.value
      || availabilityDate.value,
  ),
)

watch(search, () => {
  if (searchDebounce) clearTimeout(searchDebounce)
  searchDebounce = setTimeout(() => {
    searchTerm.value = search.value.trim()
    currentPage.value = 1
  }, 250)
})

watch(
  [topicType, academicYearId, yearLevelId, availabilityDate],
  () => {
    currentPage.value = 1
  },
)

watch(topicType, (type) => {
  if (type !== 'official') {
    academicYearId.value = null
    yearLevelId.value = null
  }
}, { flush: 'sync' })

watch(academicYearId, () => {
  yearLevelId.value = null
})

onBeforeUnmount(() => {
  if (searchDebounce) clearTimeout(searchDebounce)
})

function clearFilters(): void {
  search.value = ''
  searchTerm.value = ''
  topicType.value = ''
  academicYearId.value = null
  yearLevelId.value = null
  availabilityDate.value = ''
  currentPage.value = 1
}

async function openProfile(mentorId: number): Promise<void> {
  selectedMentorId.value = mentorId
  await nextTick()

  if (profileDialog.value && !profileDialog.value.open) {
    profileDialog.value.showModal()
  }
}

/** Pass the recommendation request ID when in recommendation mode. */
const profileRecommendationRequestId = computed(() =>
  isRecommendationMode.value ? recommendationRequestId.value : null,
)

function closeProfile(): void {
  profileDialog.value?.close()
}

async function openPost(postId: number): Promise<void> {
  closeProfile()
  selectedPostId.value = postId
  await nextTick()

  if (postDialog.value && !postDialog.value.open) {
    postDialog.value.showModal()
  }
}

function closePost(): void {
  postDialog.value?.close()
}

/**
 * Recommendation context only applies to posts actually offered as compatible
 * for the learner's request. A post opened from an ordinary profile browse
 * still uses the recommendation context, so the request is anchored to the
 * learning request; everything else goes through the direct-request path.
 */
const postRecommendationRequestId = computed(() => recommendationRequestId.value)

function closeOnBackdrop(
  event: MouseEvent,
  dialog: HTMLDialogElement | null,
  close: () => void,
): void {
  if (event.target === dialog) close()
}
</script>

<template>
  <section class="find-mentors" aria-labelledby="find-mentors-title">
    <PageHero
      title="Available Mentors"
      title-id="find-mentors-title"
      description="Discover experienced CampusBridge learners who are ready to guide you through subjects and topics you want to master."
      :icon="Handshake"
    />

    <BaseCard
      v-if="isRecommendationMode"
      as="section"
      padded
      class="find-mentors__panel"
      aria-labelledby="recommended-mentors-title"
    >
      <div class="mentor-toolbar">
        <div>
          <h2 id="recommended-mentors-title">
            <Sparkles :size="17" aria-hidden="true" />
            Recommended mentors
          </h2>
          <p v-if="recommendationTopic">
            Ranked for your learning request: {{ recommendationTopic }}
          </p>
          <p v-else>Ranked mentors for your selected learning request.</p>
        </div>
        <BaseButton variant="outline" size="sm" @click="exitRecommendationMode">
          Browse all mentors
        </BaseButton>
      </div>

      <div v-if="recommendationsNotOpen" class="mentor-notice" role="status">
        <strong>This learning request is no longer open for recommendations.</strong>
        <p>You can check its progress from My Learning Needs or Sent Learning Requests.</p>
      </div>

      <div v-else-if="recommendationsError && !recommendationsNotFound" class="mentor-error" role="alert">
        <strong>Recommended mentors could not be loaded.</strong>
        <p>{{ recommendationsErrorMessage }}</p>
        <BaseButton variant="outline" size="sm" @click="refetchRecommendations()">
          Try again
        </BaseButton>
      </div>

      <BaseEmptyState
        v-else-if="!recommendationsPending && !recommendationResult?.data.length"
        title="No mentors match this request yet"
        description="Try browsing all mentors, or check back later as more posts are published."
      >
        <template #icon><UsersRound :size="38" /></template>
      </BaseEmptyState>

      <ul v-else-if="recommendationResult" class="mentor-list">
        <li
          v-for="item in recommendationResult.data"
          :key="item.mentor.mentor_profile_id"
        >
          <RecommendedMentorCard
            :recommendation="item"
            @view="openProfile"
          />
        </li>
      </ul>
    </BaseCard>

    <BaseCard
      v-else
      as="section"
      padded
      class="find-mentors__panel"
      aria-label="Available mentors"
    >
      <MentorFilters
        v-model:search="search"
        v-model:topic-type="topicType"
        v-model:academic-year-id="academicYearId"
        v-model:year-level-id="yearLevelId"
        v-model:availability-date="availabilityDate"
        :options="filterOptions ?? null"
        :loading="filtersPending"
        @clear="clearFilters"
      />

      <div v-if="mentorPage && !isPending" class="mentor-results-summary" aria-live="polite">
        {{ mentorPage.meta.total }} {{ mentorPage.meta.total === 1 ? 'mentor' : 'mentors' }}
      </div>

      <div v-if="filtersError" class="mentor-error" role="alert">
        <strong>Mentor filters could not be loaded.</strong>
        <p>{{ filterOptionsErrorMessage }}</p>
        <BaseButton
          variant="outline"
          size="sm"
          @click="refetchFilterOptions()"
        >
          Try again
        </BaseButton>
      </div>

      <div v-if="isError" class="mentor-error" role="alert">
        <strong>Mentors could not be loaded.</strong>
        <p>{{ errorMessage }}</p>
      </div>

      <BaseEmptyState
        v-else-if="!isPending && mentorPage?.data.length === 0"
        :title="hasActiveFilters ? 'No mentors match these filters' : 'No mentors are available yet'"
        :description="hasActiveFilters
          ? 'Try a different topic, mode, or date, or clear the filters.'
          : 'Check back later as more learners publish mentor posts.'"
      >
        <template #icon><UsersRound :size="38" /></template>
      </BaseEmptyState>

      <template v-else-if="mentorPage">
        <ul class="mentor-list">
          <li v-for="mentor in mentorPage.data" :key="mentor.id">
            <MentorCard :mentor="mentor" @view="openProfile(mentor.id)" />
          </li>
        </ul>

        <BasePagination
          v-if="mentorPage.meta.last_page > 1"
          class="pagination"
          label="Mentor pages"
          :current-page="currentPage"
          :last-page="mentorPage.meta.last_page"
          :total="mentorPage.meta.total"
          :per-page="mentorPage.meta.per_page"
          item-label="mentors"
          :busy="isPending"
          @page="currentPage = $event"
        />
      </template>
    </BaseCard>

    <dialog
      ref="profileDialog"
      class="mentor-dialog mentor-dialog--profile"
      aria-labelledby="mentor-profile-details-title"
      @close="selectedMentorId = null"
      @click="closeOnBackdrop($event, profileDialog, closeProfile)"
    >
      <section
        v-if="selectedMentorId"
        class="mentor-dialog__shell mentor-dialog__shell--profile"
      >
        <div
          class="mentor-dialog__body"
          tabindex="0"
          aria-label="Mentor profile details"
        >
          <MentorProfileDetails
            :mentor-id="selectedMentorId"
            :recommendation-request-id="profileRecommendationRequestId"
            @close="closeProfile"
            @view-post="openPost"
          />
        </div>
      </section>
    </dialog>

    <dialog
      ref="postDialog"
      class="mentor-dialog mentor-dialog--post"
      aria-labelledby="mentor-post-details-title"
      @close="selectedPostId = null"
      @click="closeOnBackdrop($event, postDialog, closePost)"
    >
      <section
        v-if="selectedPostId"
        class="mentor-dialog__shell mentor-dialog__shell--post"
      >
        <div
          class="mentor-dialog__body"
          tabindex="0"
          aria-label="Mentor post details"
        >
          <PublicMentorPostDetails
            :post-id="selectedPostId"
            :recommendation-request-id="postRecommendationRequestId"
            @close="closePost"
          />
        </div>
      </section>
    </dialog>
  </section>
</template>

<style scoped>
.find-mentors {
  display: grid;
  gap: 18px;
  color: var(--text);
}

.find-mentors__panel {
  display: grid;
  gap: 16px;
}

.mentor-toolbar {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 14px;
}

.mentor-results-summary {
  display: flex;
  justify-content: flex-end;
  margin: 0;
  color: var(--muted);
  font-size: 12px;
  font-weight: 650;
  text-align: right;
}

.mentor-toolbar h2 {
  margin: 0;
  font-size: 19px;
}

.mentor-toolbar p {
  margin: 4px 0 0;
  color: var(--muted);
  font-size: 13px;
}

.mentor-list {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  width: 100%;
  gap: 15px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.mentor-list li {
  min-width: 0;
  display: flex;
  height: 100%;
  width: 100%;
}

.mentor-list li > :deep(.mentor-card) {
  flex: 1 1 auto;
  width: 100%;
  max-width: 100%;
}

.mentor-error {
  padding: 15px;
  border: 1px solid #ffd4dc;
  border-radius: 12px;
  background: #fff7f8;
  color: #b4233a;
}

.mentor-error p {
  margin: 5px 0 0;
}

.mentor-notice {
  padding: 15px;
  border: 1px solid #dfd5f8;
  border-radius: 12px;
  background: #fbf8ff;
  color: #4e3a7a;
}

.mentor-notice p {
  margin: 5px 0 0;
}

.pagination {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 14px;
  padding-top: 2px;
  color: var(--muted);
  font-size: 13px;
  text-align: center;
}

.mentor-dialog {
  position: fixed;
  inset: 0;
  width: min(760px, calc(100vw - 28px));
  max-width: none;
  height: fit-content;
  max-height: calc(100dvh - 28px);
  margin: auto;
  padding: 0;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  border: 0;
  border-radius: 19px;
  background: transparent;
}

.mentor-dialog--post {
  width: min(680px, calc(100vw - 28px));
}

.mentor-dialog__shell {
  display: flex;
  flex: 1 1 auto;
  flex-direction: column;
  min-height: 0;
  max-height: 100%;
  overflow: hidden;
  border: 1px solid #e7e0f5;
  border-radius: 19px;
  background: linear-gradient(105deg, #f3edff, #e6ddff);
  box-shadow: 0 24px 80px #21134230;
}

.mentor-dialog::backdrop {
  background: #17112b75;
  backdrop-filter: blur(7px);
}

.mentor-dialog__body {
  --mentor-dialog-body-inset: 22px;
  --mentor-dialog-body-inset-negative: -22px;
  flex: 1 1 auto;
  min-height: 0;
  max-height: calc(100dvh - 76px);
  overflow-x: hidden;
  overflow-y: auto;
  overscroll-behavior: contain;
  -webkit-overflow-scrolling: touch;
  scrollbar-color: #9b9b9b #eeeeee;
  background: #fff;
  padding: 0 var(--mentor-dialog-body-inset) var(--mentor-dialog-body-inset);
}

.mentor-dialog__body::-webkit-scrollbar {
  width: 8px;
}

.mentor-dialog__body::-webkit-scrollbar-track {
  border-radius: 8px;
  background: #eeeeee;
}

.mentor-dialog__body::-webkit-scrollbar-thumb {
  border: 2px solid #eeeeee;
  border-radius: 8px;
  background: #9b9b9b;
}

.mentor-dialog__body::-webkit-scrollbar-thumb:hover {
  background: #7e7e7e;
}

.mentor-dialog__body:focus-visible {
  outline: 2px solid #7a55d1;
  outline-offset: -3px;
}

:global(body:has(dialog.mentor-dialog[open])) {
  overflow: hidden;
}

@media (max-width: 850px) {
  .mentor-list {
    grid-template-columns: minmax(0, 1fr);
  }

  .mentor-list li > :deep(.mentor-card) {
    min-width: 0;
  }
}

</style>
