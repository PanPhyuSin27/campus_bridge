<script setup lang="ts">
import BasePagination from '@/components/ui/BasePagination.vue'
import { computed, nextTick, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useQueryClient } from '@tanstack/vue-query'
import axios from 'axios'
import {
  CalendarDays,
  Clock3,
  GraduationCap,
  Handshake,
  Inbox,
  Search,
  UsersRound,
  Video,
  X,
} from '@lucide/vue'
import PageHero from '@/components/layout/PageHero.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import ClearFiltersButton from '@/components/ui/ClearFiltersButton.vue'
import { authSession, isAuthSessionCurrent } from '@/modules/auth/authToken'
import { mentorProfileQueryOptions, useMentorProfile } from '@/features/mentor/queries/useMentor'
import { useDebouncedSearch } from '@/composables/useDebouncedSearch'
import LearningNeedFeedCard from '../components/LearningNeedFeedCard.vue'
import type { LearningNeedFeedItem } from '../interfaces/peerLearningRequest.interface'
import { useLearningNeedsFeed } from '../queries/useLearningNeedsFeed'
import { peerLearningQueryKeys } from '../queries/peerLearningQueryKeys'
import { getPeerLearningApiErrorMessage } from '../utils/apiErrorMessage'
import { isMentorFeedDenied } from '../utils/mentorFeedAccess'
import { useSubjectOfferings } from '../queries/useSubjectOfferings'

const { searchInput: search, searchTerm, clearSearch } = useDebouncedSearch()
const academicYearId = ref<number | null>(null)
const yearLevelId = ref<number | null>(null)
const topicType = ref<'custom' | 'official' | ''>('')
const currentPage = ref(1)
const selectedRequest = ref<LearningNeedFeedItem | null>(null)
const learnerAvatarFailed = ref(false)
const detailsDialog = ref<HTMLDialogElement | null>(null)
const router = useRouter()
const queryClient = useQueryClient()
const sessionVersion = authSession.value.version
const profile = useMentorProfile()
const accessDenied = ref(false)
const canViewFeed = computed(() =>
  !accessDenied.value
  && authSession.value.authenticated
  && authSession.value.version === sessionVersion
  && profile.isSuccess.value
  && profile.data.value?.is_active === true,
)
const { data: subjectOfferingPage } = useSubjectOfferings()
const selectedSubjectOffering = computed(() => {
  const subjectOfferingId = selectedRequest.value?.subject_offering_id

  if (!subjectOfferingId) return null

  return subjectOfferingPage.value?.data.find(
    (offering) => offering.id === subjectOfferingId,
  ) ?? null
})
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

const filters = computed(() => ({
  search: searchTerm.value || undefined,
  academic_year_id: academicYearId.value
    ? academicYearId.value
    : undefined,
  year_level_id: yearLevelId.value
    ? yearLevelId.value
    : undefined,
  topic_type: topicType.value || undefined,
  per_page: 10,
  page: currentPage.value,
}))
const hasActiveFilters = computed(() =>
  Boolean(search.value.trim() || topicType.value || academicYearId.value || yearLevelId.value),
)

const {
  data: feedPage,
  isPending,
  isError,
  error,
} = useLearningNeedsFeed(filters, canViewFeed)

function leaveFeed(): void {
  if (accessDenied.value || !isAuthSessionCurrent(sessionVersion)) return

  accessDenied.value = true
  selectedRequest.value = null
  queryClient.removeQueries({ queryKey: peerLearningQueryKeys.feed(sessionVersion) })
  void router.replace({ name: 'peer-learning-requests' })
}

watch(
  () => isMentorFeedDenied(profile.data.value, profile.error.value),
  (denied) => {
    if (denied) leaveFeed()
  },
  { immediate: true, flush: 'sync' },
)
watch(canViewFeed, (allowed) => {
  if (!allowed) selectedRequest.value = null
})
watch(error, (feedError) => {
  if (axios.isAxiosError(feedError) && feedError.response?.status === 403) {
    leaveFeed()
    void queryClient.resetQueries({
      queryKey: mentorProfileQueryOptions(sessionVersion).queryKey,
      exact: true,
    })
  }
})

const errorMessage = computed(() =>
  getPeerLearningApiErrorMessage(error.value, 'load the learning needs feed'),
)

watch(searchTerm, () => {
  currentPage.value = 1
})

watch([topicType, academicYearId], () => {
  currentPage.value = 1
})

watch(topicType, (type) => {
  if (type !== 'official') {
    academicYearId.value = null
    yearLevelId.value = null
  }
}, { flush: 'sync' })

watch(academicYearId, () => {
  yearLevelId.value = null
})

async function openDetails(request: LearningNeedFeedItem): Promise<void> {
  selectedRequest.value = request
  learnerAvatarFailed.value = false
  await nextTick()

  if (detailsDialog.value && !detailsDialog.value.open) {
    detailsDialog.value.showModal()
  }
}

function closeDetails(): void {
  detailsDialog.value?.close()
}

function clearFilters(): void {
  clearSearch()
  topicType.value = ''
  academicYearId.value = null
  yearLevelId.value = null
  currentPage.value = 1
}

function formatDate(value: string | null): string {
  if (!value) return 'Not specified'
  const [year, month, day] = value.slice(0, 10).split('-')
  return `${month}/${day}/${year}`
}
</script>

<template>
  <section class="learning-feed" aria-labelledby="feed-title">
    <PageHero
      title="Learning Demand"
      title-id="feed-title"
      description="Discover learners who need support and find opportunities to share your knowledge and skills."
      :icon="Search"
    />

    <BaseCard v-if="profile.isError.value && !accessDenied" padded>
      <p role="alert">Could not check your Mentor Profile. Please try again.</p>
      <BaseButton variant="outline" @click="profile.refetch()">Try again</BaseButton>
    </BaseCard>
    <BaseCard v-else-if="!canViewFeed && !accessDenied" padded>
      <p role="status">Checking your Mentor Profile…</p>
    </BaseCard>
    <BaseCard v-if="canViewFeed" as="section" padded class="feed-panel" aria-label="Learning needs list">
      <div class="feed-toolbar">
        <label class="search-field">
          <Search :size="17" aria-hidden="true" />
          <span class="sr-only">Search learning needs</span>
          <input
            v-model="search"
            type="search"
            maxlength="100"
            placeholder="Search learning needs"
          />
        </label>
        <div class="feed-filters" aria-label="Filter learning needs">
          <div class="filter-field">
            <select id="feed-topic-type" v-model="topicType" aria-label="Topic type">
              <option value="">All topics</option>
              <option value="official">Official subjects</option>
              <option value="custom">Custom topics</option>
            </select>
          </div>
          <div class="filter-field">
            <select
              id="feed-academic-year"
              v-model="academicYearId"
              aria-label="Academic year"
              :disabled="topicType === 'custom' || !academicYearOptions.length"
            >
              <option :value="null">All years</option>
              <option v-for="option in academicYearOptions" :key="option.id" :value="option.id">
                {{ option.name }}
              </option>
            </select>
          </div>
          <div class="filter-field">
            <select
              id="feed-year-level"
              v-model="yearLevelId"
              aria-label="Year level"
              :disabled="topicType === 'custom' || !academicYearId || !yearLevelOptions.length"
            >
              <option :value="null">All levels</option>
              <option v-for="option in yearLevelOptions" :key="option.id" :value="option.id">
                {{ option.name }}
              </option>
            </select>
          </div>
          <ClearFiltersButton
            v-if="hasActiveFilters"
            @clear="clearFilters"
          />
        </div>
      </div>
      <div v-if="feedPage" class="feed-summary" aria-live="polite">
        {{ feedPage.meta.total }} {{ feedPage.meta.total === 1 ? 'learning need' : 'learning needs' }}
      </div>

      <BaseEmptyState
        v-if="isPending"
        title="Loading learning needs..."
        description="Learning needs from other learners will appear here shortly."
      >
        <template #icon><Inbox :size="38" /></template>
      </BaseEmptyState>

      <div v-else-if="isError" class="feed-error" role="alert">
        <strong>The learning needs feed could not be loaded.</strong>
        <p>{{ errorMessage }}</p>
      </div>

      <BaseEmptyState
        v-else-if="feedPage?.data.length === 0"
        :title="search.trim() ? 'No matching learning needs' : 'No open learning needs yet'"
        :description="search.trim()
          ? 'Try another topic or search phrase.'
          : 'Check back later to see what other learners want to study.'"
      >
        <template #icon><Inbox :size="38" /></template>
      </BaseEmptyState>

      <template v-else-if="feedPage">
        <ul class="feed-list">
          <LearningNeedFeedCard
            v-for="request in feedPage.data"
            :key="request.id"
            :request="request"
            @view="openDetails(request)"
          />
        </ul>

        <BasePagination
          v-if="feedPage.meta.last_page > 1"
          class="pagination"
          label="Feed pages"
          :current-page="currentPage"
          :last-page="feedPage.meta.last_page"
          :total="feedPage.meta.total"
          :per-page="feedPage.meta.per_page"
          item-label="learning needs"
          :busy="isPending"
          @page="currentPage = $event"
        />
      </template>
    </BaseCard>

    <dialog
      v-if="canViewFeed"
      ref="detailsDialog"
      class="details-dialog"
      aria-labelledby="details-title"
      @cancel.prevent
      @close="selectedRequest = null"
    >
      <section v-if="selectedRequest" class="details-shell">
        <header class="details-heading">
          <div>
            <p class="eyebrow">LEARNING NEED</p>
            <h2 id="details-title">{{ selectedRequest.title || 'Request Details' }}</h2>
          </div>
          <BaseButton variant="ghost" aria-label="Close details" @click="closeDetails">
            <X :size="19" aria-hidden="true" />
          </BaseButton>
        </header>

        <div class="details-content">
          <section class="learner-profile" aria-label="Learner profile">
            <span class="learner-profile__avatar">
              <img
                v-if="selectedRequest.learner.avatar_url && !learnerAvatarFailed"
                :src="selectedRequest.learner.avatar_url"
                :alt="`${selectedRequest.learner.name}'s profile photo`"
                @error="learnerAvatarFailed = true"
              />
              <GraduationCap v-else :size="24" aria-hidden="true" />
            </span>
            <div class="learner-profile__content">
              <p class="learner-profile__label">Learner profile</p>
              <strong class="learner-profile__name">{{ selectedRequest.learner.name }}</strong>
              <p class="learner-profile__bio">
                {{ selectedRequest.learner.bio || 'No profile bio has been added.' }}
              </p>
            </div>
            <dl class="learner-profile__academics">
              <div>
                <dt>Academic year</dt>
                <dd>{{ selectedRequest.learner.academic_information?.academic_year || 'Not available' }}</dd>
              </div>
              <div>
                <dt>Year level</dt>
                <dd>{{ selectedRequest.learner.academic_information?.year_level || 'Not available' }}</dd>
              </div>
              <div>
                <dt>Semester</dt>
                <dd>{{ selectedRequest.learner.academic_information?.semester || 'Not available' }}</dd>
              </div>
              <div>
                <dt>Major</dt>
                <dd>{{ selectedRequest.learner.academic_information?.major_code || 'Not available' }}</dd>
              </div>
            </dl>
          </section>

          <section class="details-section">
            <h3>Description</h3>
            <p>{{ selectedRequest.description || 'No description provided.' }}</p>
          </section>

          <section class="details-section">
            <h3>Learning goal</h3>
            <p>{{ selectedRequest.learning_goal || 'No learning goal provided.' }}</p>
          </section>

          <section class="details-section">
            <h3>Topics</h3>
            <span class="topic-chip">
              {{ selectedRequest.topic_title || selectedRequest.custom_topic?.title || 'Peer learning topic' }}
            </span>
          </section>

          <dl class="details-facts" aria-label="Learning mode">
            <div>
              <dt>Preferred mode</dt>
              <dd>
                <Video
                  v-if="selectedRequest.preferred_mode !== 'in_person'"
                  :size="15"
                  aria-hidden="true"
                />
                <UsersRound
                  v-if="selectedRequest.preferred_mode !== 'online'"
                  :size="15"
                  aria-hidden="true"
                />
                {{ selectedRequest.preferred_mode === 'online'
                  ? 'Online'
                  : selectedRequest.preferred_mode === 'in_person'
                    ? 'In person'
                    : 'Either' }}
              </dd>
            </div>
            <div>
              <dt>Meeting platform</dt>
              <dd>{{ selectedRequest.preferred_mode === 'in_person' ? 'Not required' : 'To be arranged' }}</dd>
            </div>
          </dl>

          <section v-if="selectedRequest.subject_offering_id" class="details-section">
            <h3>Academic subject</h3>
            <dl class="details-academic-grid">
              <div>
                <dt>Subject</dt>
                <dd>
                  <template v-if="selectedSubjectOffering?.subject">
                    <span v-if="selectedSubjectOffering.subject.subject_code">
                      {{ selectedSubjectOffering.subject.subject_code }} —
                    </span>
                    {{ selectedSubjectOffering.subject.subject_name || 'Not specified' }}
                  </template>
                  <template v-else>Not available</template>
                </dd>
              </div>
              <div>
                <dt>Academic year</dt>
                <dd>{{ selectedSubjectOffering?.academic_year.name || 'Not specified' }}</dd>
              </div>
              <div>
                <dt>Year level</dt>
                <dd>{{ selectedSubjectOffering?.year_level.name || 'Not specified' }}</dd>
              </div>
              <div>
                <dt>Major</dt>
                <dd>{{ selectedSubjectOffering?.major.name || 'Not specified' }}</dd>
              </div>
              <div>
                <dt>Semester</dt>
                <dd>{{ selectedSubjectOffering?.semester.name || 'Not specified' }}</dd>
              </div>
            </dl>
          </section>

          <section class="details-section">
            <h3>Availability</h3>
            <div class="details-availability">
              <div class="details-availability__row">
                <div class="details-availability__label">
                  <CalendarDays :size="15" aria-hidden="true" />
                  <strong>Preferred date</strong>
                </div>
                <div class="details-availability__values">
                  <span v-if="selectedRequest.preferred_start_date && selectedRequest.preferred_end_date">
                    From: {{ formatDate(selectedRequest.preferred_start_date) }}
                  </span>
                  <span v-if="selectedRequest.preferred_start_date && selectedRequest.preferred_end_date">
                    To: {{ formatDate(selectedRequest.preferred_end_date) }}
                  </span>
                  <span v-else-if="selectedRequest.preferred_start_date">
                    {{ formatDate(selectedRequest.preferred_start_date) }}
                  </span>
                  <span v-else-if="selectedRequest.preferred_end_date">
                    {{ formatDate(selectedRequest.preferred_end_date) }}
                  </span>
                  <span v-else>No preferred date selected.</span>
                </div>
              </div>
              <div class="details-availability__row">
                <div class="details-availability__label">
                  <Clock3 :size="15" aria-hidden="true" />
                  <strong>Preferred time</strong>
                </div>
                <div class="details-availability__values">
                  <span v-if="selectedRequest.preferred_start_time && selectedRequest.preferred_end_time">
                    From: {{ selectedRequest.preferred_start_time }}
                  </span>
                  <span v-if="selectedRequest.preferred_start_time && selectedRequest.preferred_end_time">
                    To: {{ selectedRequest.preferred_end_time }}
                  </span>
                  <span v-else-if="selectedRequest.preferred_start_time">
                    {{ selectedRequest.preferred_start_time }}
                  </span>
                  <span v-else-if="selectedRequest.preferred_end_time">
                    {{ selectedRequest.preferred_end_time }}
                  </span>
                  <span v-else>No preferred time selected.</span>
                </div>
              </div>
            </div>
          </section>

          <section class="details-section">
            <h3>Additional notes</h3>
            <p>{{ selectedRequest.preferred_availability || 'No additional availability notes.' }}</p>
          </section>

          <div class="details-actions">
            <BaseButton variant="outline" @click="closeDetails">Close</BaseButton>
          </div>
        </div>
      </section>
    </dialog>
  </section>
</template>

<style scoped>
.learning-feed {
  display: grid;
  gap: 18px;
  color: var(--text);
}

.feed-panel {
  display: grid;
  gap: 20px;
}

.feed-toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: 14px;
}

.feed-toolbar h2 {
  margin: 0;
  font-size: 19px;
}

.heading-count {
  display: inline-flex;
  min-width: 22px;
  height: 22px;
  align-items: center;
  justify-content: center;
  margin-left: 6px;
  padding: 0 6px;
  border-radius: 999px;
  background: #f3edff;
  color: #6541bb;
  font-size: 12px;
  vertical-align: 2px;
}

.feed-summary {
  width: 100%;
  margin: 0;
  color: var(--muted);
  font-size: 12px;
  font-weight: 650;
  text-align: right;
}

.feed-toolbar p {
  margin: 5px 0 0;
  color: var(--muted);
  font-size: 13px;
}

.search-field {
  display: flex;
  flex: 1 1 240px;
  width: 100%;
  min-width: min(14rem, 100%);
  max-width: 330px;
  min-height: 38px;
  align-items: center;
  gap: 8px;
  padding: 0 11px;
  border: 1px solid #e2dcf2;
  border-radius: 9px;
  background: #fff;
  color: #817998;
}

.search-field:focus-within {
  border-color: #966cf0;
  box-shadow: 0 0 0 3px #966cf01a;
}

.search-field input {
  width: 100%;
  min-width: 0;
  border: 0;
  outline: 0;
  color: var(--text);
  font: inherit;
}

.feed-filters {
  display: flex;
  flex-wrap: wrap;
  flex: 1 1 25rem;
  min-width: 0;
  align-items: center;
  gap: 8px;
}

.filter-field {
  flex: 1 1 8rem;
  min-width: min(8rem, 100%);
}

.filter-field label {
  color: var(--muted);
  font-size: 10px;
  font-weight: 750;
  letter-spacing: 0.02em;
}

.filter-field select {
  width: 100%;
  min-height: 36px;
  padding: 6px 9px;
  border: 1px solid #dcd8ef;
  border-radius: 8px;
  background: #fff;
  color: var(--text);
  font: inherit;
  font-size: 12px;
}

.filter-field select:disabled {
  border-color: #e7e3ed;
  background: #f5f4f8;
  color: #9994a6;
  cursor: not-allowed;
}

.feed-list {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 15px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.feed-error {
  padding: 15px;
  border: 1px solid #ffd4dc;
  border-radius: 12px;
  background: #fff7f8;
  color: #b4233a;
}

.feed-error p {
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
}

.details-dialog {
  position: fixed;
  inset: 0;
  width: min(720px, calc(100vw - 28px));
  max-width: none;
  max-height: calc(100dvh - 28px);
  margin: auto;
  padding: 0;
  overflow: hidden;
  border: 0;
  border-radius: 19px;
  background: transparent;
}

.details-dialog,
.details-dialog * {
  scrollbar-color: #9b9b9b #eeeeee;
  scrollbar-width: thin;
}

.details-dialog *::-webkit-scrollbar {
  width: 8px;
  height: 8px;
}

.details-dialog *::-webkit-scrollbar-track {
  border-radius: 8px;
  background: #eeeeee;
}

.details-dialog *::-webkit-scrollbar-thumb {
  border: 2px solid #eeeeee;
  border-radius: 8px;
  background: #9b9b9b;
}

.details-dialog *::-webkit-scrollbar-thumb:hover {
  background: #7e7e7e;
}

.details-dialog::backdrop {
  background: #17112b75;
  backdrop-filter: blur(7px);
}

.details-shell {
  display: grid;
  grid-template-rows: auto minmax(0, 1fr);
  max-height: calc(100dvh - 28px);
  overflow: hidden;
  border: 1px solid #e7e0f5;
  border-radius: 19px;
  background: #fff;
  box-shadow: 0 24px 80px #21134230;
}

.details-heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  padding: 17px 22px;
  border-bottom: 1px solid #ebe5f5;
  background: #fff;
}

.details-heading .eyebrow {
  margin: 0 0 4px;
  color: #6a43cc;
  font-size: 11px;
  font-weight: 850;
  letter-spacing: 0.13em;
  text-transform: uppercase;
}

.details-heading h2 {
  margin: 0;
  font-size: 21px;
}

.details-content {
  display: grid;
  gap: 17px;
  min-height: 0;
  overflow: auto;
  padding: 22px;
}

.details-section {
  display: grid;
  gap: 7px;
}

.details-section h3 {
  margin: 0;
  font-size: 15px;
}

.details-section > p {
  margin: 0;
  color: var(--muted);
  font-size: 13px;
  line-height: 1.6;
  overflow-wrap: anywhere;
  white-space: pre-wrap;
}

.topic-chip {
  width: fit-content;
  max-width: min(100%, 360px);
  padding: 5px 10px;
  overflow: hidden;
  border-radius: 999px;
  background: #f1eaff;
  color: #6335c5;
  font-size: 11px;
  font-weight: 750;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.learner-profile {
  display: grid;
  grid-template-columns: 58px minmax(0, 1fr);
  align-items: start;
  gap: 10px 13px;
  padding: 14px;
  border: 1px solid #e9e3f7;
  border-radius: 14px;
  background: linear-gradient(160deg, #fff, #fbf8ff);
}

.learner-profile__avatar {
  display: grid;
  width: 58px;
  height: 58px;
  flex: 0 0 58px;
  overflow: hidden;
  place-items: center;
  border: 1px solid #dfd5f8;
  border-radius: 50%;
  background: #f1eaff;
  color: #6335c5;
}

.learner-profile__avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.learner-profile__content {
  min-width: 0;
}

.learner-profile__label {
  margin: 0;
  color: #817998;
  font-size: 10px;
  font-weight: 800;
  letter-spacing: 0.08em;
  text-transform: uppercase;
}

.learner-profile__name {
  display: block;
  margin-top: 3px;
  font-size: 14px;
  overflow-wrap: anywhere;
}

.learner-profile__bio {
  margin: 5px 0 0;
  color: var(--muted);
  font-size: 12px;
  line-height: 1.5;
  overflow-wrap: anywhere;
  white-space: pre-wrap;
}

.learner-profile__academics {
  display: grid;
  grid-column: 2;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 7px;
  min-width: 0;
  margin: 0;
}

.learner-profile__academics div {
  min-width: 0;
  padding: 7px 9px;
  border: 1px solid #eee8fa;
  border-radius: 9px;
  background: #fdfbff;
}

.learner-profile__academics dt,
.details-academic-grid dt,
.details-facts dt {
  color: #817998;
  font-size: 9px;
  font-weight: 800;
  letter-spacing: 0.05em;
  text-transform: uppercase;
}

.learner-profile__academics dd,
.details-academic-grid dd {
  margin: 3px 0 0;
  color: var(--text);
  font-size: 11px;
  font-weight: 700;
  overflow-wrap: anywhere;
}

.details-academic-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px;
  margin: 0;
}

.details-academic-grid > div {
  min-width: 0;
  padding: 10px 12px;
  border: 1px solid #eee8fa;
  border-radius: 10px;
  background: #fdfbff;
}

.details-facts {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 9px;
  margin: 0;
}

.details-facts > div {
  min-width: 0;
  padding: 10px 12px;
  border: 1px solid #eee8fa;
  border-radius: 10px;
  background: #fdfbff;
}

.details-facts dd {
  display: flex;
  align-items: center;
  gap: 5px;
  margin: 5px 0 0;
  color: var(--text);
  font-size: 12px;
  font-weight: 700;
  overflow-wrap: anywhere;
  text-transform: capitalize;
}

.details-availability {
  display: grid;
  gap: 7px;
  padding: 11px 12px;
  border: 1px solid #dcefe7;
  border-radius: 11px;
  background: #f4fbf8;
  color: #17664f;
}

.details-availability__row {
  display: grid;
  grid-template-columns: 145px minmax(0, 1fr);
  gap: 12px;
}

.details-availability__label,
.details-availability__values {
  display: flex;
  min-width: 0;
  align-items: center;
  gap: 6px;
}

.details-availability__label svg {
  flex: none;
}

.details-availability__label strong,
.details-availability__values span {
  font-size: 12px;
  line-height: 1.5;
  overflow-wrap: anywhere;
}

.details-availability__values {
  flex-wrap: wrap;
  gap: 4px 14px;
}

.details-actions {
  display: flex;
  justify-content: flex-end;
}

.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  margin: -1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  border: 0;
}

@media (max-width: 600px) {
  .feed-toolbar {
    align-items: stretch;
    flex-direction: column;
  }

  .search-field {
    width: 100%;
  }

  .feed-filters {
    width: 100%;
  }

  .pagination {
    gap: 8px;
  }

  .pagination span {
    font-size: 12px;
  }

  .details-heading,
  .details-content {
    padding-right: 16px;
    padding-left: 16px;
  }

  .learner-profile__academics {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .details-facts {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .details-availability__row {
    grid-template-columns: 1fr;
    gap: 4px;
  }
}

@media (max-width: 420px) {
  .learner-profile__academics,
  .details-academic-grid,
  .details-facts {
    grid-template-columns: 1fr;
  }

  .learner-profile {
    grid-template-columns: 48px minmax(0, 1fr);
    gap: 10px;
    padding: 12px;
  }

  .learner-profile__avatar {
    width: 48px;
    height: 48px;
    flex-basis: 48px;
  }
}

@media (max-width: 1024px) {
  .feed-list {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 640px) {
  .feed-list {
    grid-template-columns: 1fr;
  }
}
</style>
