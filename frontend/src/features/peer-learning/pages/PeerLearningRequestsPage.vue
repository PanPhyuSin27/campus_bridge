<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import {
  CalendarDays,
  Clock3,
  FileText,
  Handshake,
  Inbox,
  Pencil,
  Plus,
  Search,
  Sparkles,
  Trash2,
  UsersRound,
  Video,
} from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import ClearFiltersButton from '@/components/ui/ClearFiltersButton.vue'
import FormDialogHeader from '@/components/ui/FormDialogHeader.vue'
import PageHero from '@/components/layout/PageHero.vue'
import { ITEMS_PER_PAGE } from '@/constants/pagination'
import { useToast } from '@/composables/useToast'
import { useInitialLoadingOverlay } from '@/composables/loadingOverlay'
import { requestConfirmation } from '@/composables/useConfirmationDialog'
import { useDebouncedSearch } from '@/composables/useDebouncedSearch'
import PeerLearningRequestForm from '../components/PeerLearningRequestForm.vue'
import LearningNeedFeedCard from '../components/LearningNeedFeedCard.vue'
import { useCreatePeerLearningRequest } from '../mutations/useCreatePeerLearningRequest'
import type {
  CreatePeerLearningRequestPayload,
  PeerLearningRequest,
} from '../interfaces/peerLearningRequest.interface'
import { usePeerLearningRequests } from '../queries/usePeerLearningRequests'
import { getPeerLearningApiErrorMessage } from '../utils/apiErrorMessage'
import { useUpdatePeerLearningRequest } from '../mutations/useUpdatePeerLearningRequest'
import { useDeletePeerLearningRequest } from '../mutations/useDeletePeerLearningRequest'
import { useSubjectOfferings } from '../queries/useSubjectOfferings'
import { formatTime12Hour } from '@/utils/time'

const academicYearId = ref<number | null>(null)
const { searchInput, searchTerm, clearSearch } = useDebouncedSearch()
const toast = useToast()
const route = useRoute()
const router = useRouter()
const yearLevelId = ref<number | null>(null)
const topicType = ref<'custom' | 'official' | ''>('')
const status = ref<PeerLearningRequest['status'] | ''>('')
const currentPage = ref(1)

/**
 * Permission predicates mirror the backend so the UI never offers an action the
 * server will reject. They intentionally fail closed: `source`,
 * `matches_count` and recommendation eligibility are treated as required,
 * because an absent value must not be interpreted as "no matches", "editable"
 * or "has recommendations".
 *
 * Backend contract:
 * - UpdatePeerLearningRequest::authorize() only allows source === 'feed'.
 * - PeerLearningRequestService::deleteForLearner() refuses when matches exist.
 * - MentorRecommendationController only serves open public requests with at
 *   least one eligible candidate for "For you".
 */

/** Only open public needs with a currently eligible mentor recommendation. */
function canRecommend(request: PeerLearningRequest): boolean {
  return request.source === 'feed'
    && request.status === 'open'
    && request.has_recommendations === true
}

/** Direct requests are internal anchors; matched feed requests are read-only. */
function canEdit(request: PeerLearningRequest): boolean {
  return request.source === 'feed' && request.status !== 'matched'
}

/**
 * Closed feed requests can be hard-deleted with their completed history. Other
 * feed requests are deletable only before any matches exist. Direct anchors
 * are never deletable here.
 */
function canDelete(request: PeerLearningRequest): boolean {
  if (request.source !== 'feed') return false
  if (request.status === 'closed') return true

  return request.status !== 'matched' && request.matches_count === 0
}

function viewRecommendations(request: PeerLearningRequest): void {
  void router.push({
    name: 'find-mentors',
    query: { learningRequest: String(request.id) },
  })
}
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
const requestFilters = computed(() => ({
  search: searchTerm.value || undefined,
  status: status.value || undefined,
  academic_year_id: academicYearId.value
    ? academicYearId.value
    : undefined,
  year_level_id: yearLevelId.value
    ? yearLevelId.value
    : undefined,
  topic_type: topicType.value || undefined,
  per_page: ITEMS_PER_PAGE,
  page: currentPage.value,
}))
const hasActiveFilters = computed(() =>
  Boolean(
    searchInput.value.trim()
    || searchTerm.value
    || status.value
    || topicType.value
    || academicYearId.value
    || yearLevelId.value,
  ),
)
const {
  data: requestPage,
  isPending: isRequestsPending,
  isLoading: isRequestsLoading,
  isError: isRequestsError,
  error: requestsError,
} = usePeerLearningRequests(requestFilters)
useInitialLoadingOverlay(isRequestsLoading)

watch(
  [searchTerm, status, topicType, academicYearId, yearLevelId],
  () => {
    currentPage.value = 1
  },
  { flush: 'sync' },
)

watch(() => requestPage.value?.meta.last_page, (pages) => {
  if (pages && currentPage.value > pages) currentPage.value = pages
})

const {
  mutate: createRequest,
  reset: resetCreateMutation,
  isPending: isCreating,
  error: createError,
  isSuccess: isCreateSuccess,
} = useCreatePeerLearningRequest()
const {
  mutate: updateRequest,
  reset: resetUpdateMutation,
  isPending: isUpdating,
  error: updateError,
  isSuccess: isUpdateSuccess,
} = useUpdatePeerLearningRequest()
const {
  mutate: deleteRequest,
  reset: resetDeleteMutation,
  isPending: isDeleting,
  isError: isDeleteError,
  error: deleteError,
  isSuccess: isDeleteSuccess,
} = useDeletePeerLearningRequest()

const createDialog = ref<HTMLDialogElement | null>(null)
const formKey = ref(0)
const dialogMode = ref<'create' | 'edit' | 'details' | null>(null)
const activeRequest = ref<PeerLearningRequest | null>(null)
const activeSubjectOffering = computed(() => {
  const subjectOfferingId = activeRequest.value?.subject_offering_id

  if (!subjectOfferingId) return null

  return subjectOfferingPage.value?.data.find(
    (offering) => offering.id === subjectOfferingId,
  ) ?? null
})
const isSubmittingForm = computed(() => isCreating.value || isUpdating.value)
const dialogTitle = computed(() => {
  if (dialogMode.value === 'edit') return 'Edit Learning Need'
  if (dialogMode.value === 'details') {
    return activeRequest.value?.source === 'direct' ? 'Learning Request Details' : 'Learning Need Details'
  }
  return 'Create Learning Need'
})
const requestsErrorMessage = computed(() =>
  getPeerLearningApiErrorMessage(requestsError.value, 'load your learning needs'),
)
const dialogErrorMessage = computed(() => {
  const error = dialogMode.value === 'edit' ? updateError.value : createError.value
  const action = dialogMode.value === 'edit'
    ? 'update the learning need'
    : 'create the learning need'

  return error ? getPeerLearningApiErrorMessage(error, action) : ''
})
const deleteErrorMessage = computed(() =>
  getPeerLearningApiErrorMessage(deleteError.value, 'delete the learning need'),
)

onMounted(() => {
  if (route.query.create === '1') openCreateDialog()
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

watch(isCreateSuccess, (success) => {
  if (!success) return

  currentPage.value = 1
  toast.success('Learning need created.')
  closeCreateDialog()
})

watch(isUpdateSuccess, (success) => {
  if (!success) return

  toast.success('Learning need updated.')
  closeCreateDialog()
})

watch(isDeleteSuccess, (success) => {
  if (success) toast.success('Learning need deleted.')
})

function resetMutations(): void {
  resetCreateMutation()
  resetUpdateMutation()
  resetDeleteMutation()
}

function showDialog(mode: 'create' | 'edit' | 'details', request?: PeerLearningRequest): void {
  resetMutations()
  dialogMode.value = mode
  activeRequest.value = request ?? null
  formKey.value += 1

  if (createDialog.value && !createDialog.value.open) {
    createDialog.value.showModal()
  }
}

function openCreateDialog(): void {
  showDialog('create')
}

function openDetails(request: PeerLearningRequest): void {
  showDialog('details', request)
}

function openEdit(request: PeerLearningRequest): void {
  // Keep the guard on the handler too: the server rejects direct requests.
  if (!canEdit(request)) return

  showDialog('edit', request)
}

function clearFilters(): void {
  clearSearch()
  status.value = ''
  topicType.value = ''
  academicYearId.value = null
  yearLevelId.value = null
}

function closeCreateDialog(): void {
  createDialog.value?.close()

  if (route.query.create === '1') {
    const query = { ...route.query }
    delete query.create
    void router.replace({ path: route.path, query, hash: route.hash })
  }
}

function handleDialogClose(): void {
  dialogMode.value = null
  activeRequest.value = null
  formKey.value += 1
  resetMutations()
}

function handleFormSubmit(payload: CreatePeerLearningRequestPayload): void {
  if (dialogMode.value === 'edit' && activeRequest.value) {
    updateRequest({ id: activeRequest.value.id, payload })
    return
  }

  createRequest(payload)
}

async function handleDelete(request: PeerLearningRequest): Promise<void> {
  // Keep the guard on the handler too: the server refuses matched requests.
  if (!canDelete(request)) return

  const shouldDelete = await requestConfirmation({
    title: 'Delete Learning Need?',
    message: request.status === 'closed' && (request.matches_count ?? 0) > 0
      ? `Delete "${request.title}" and its mentor request and session history? This cannot be undone.`
      : `Delete "${request.title}"? This cannot be undone.`,
    confirmLabel: 'Delete Learning Need',
  })
  if (!shouldDelete) return

  resetDeleteMutation()
  deleteRequest(request.id)
}

function formatDate(value: string | null): string {
  if (!value) return 'Not specified'

  const [year, month, day] = value.split('-')
  return `${month}/${day}/${year}`
}
</script>

<template>
  <section class="peer-learning" aria-labelledby="peer-learning-title">
    <PageHero
      title="My Learning Needs"
      title-id="peer-learning-title"
      description="Post what you want to study and find mentors who can help."
      :icon="FileText"
    />

    <p v-if="isDeleteError" class="error-message page-error" role="alert">
      {{ deleteErrorMessage }}
    </p>

    <BaseCard as="section" padded class="panel" aria-label="Your learning needs">
      <div class="requests-toolbar">
        <label class="request-search-field">
          <Search :size="17" aria-hidden="true" />
          <span class="sr-only">Search your learning needs</span>
          <input
            v-model="searchInput"
            type="search"
            maxlength="100"
            placeholder="Search learning needs or topics..."
          />
        </label>
        <div class="request-toolbar-actions">
          <div class="request-filters" aria-label="Filter my learning needs">
            <div class="filter-field">
              <select id="my-request-status" v-model="status" aria-label="Status">
                <option value="">All statuses</option>
                <option value="open">Open</option>
                <option value="matched">Matched</option>
                <option value="closed">Closed</option>
              </select>
            </div>
            <div class="filter-field">
              <select id="my-topic-type" v-model="topicType" aria-label="Topic type">
                <option value="">All topics</option>
                <option value="official">Official subjects</option>
                <option value="custom">Custom topics</option>
              </select>
            </div>
            <div class="filter-field">
              <select
                id="my-academic-year"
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
                id="my-year-level"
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
          <BaseButton class="create-button" @click="openCreateDialog">
            <Plus :size="17" aria-hidden="true" />
            Create Learning Need
          </BaseButton>
        </div>
      </div>
      <div v-if="requestPage" class="requests-summary" aria-live="polite">
        {{ requestPage.meta.total }} {{ requestPage.meta.total === 1 ? 'learning need' : 'learning needs' }}
      </div>

      <div v-if="isRequestsError" class="error-state" role="alert">
        <strong>Learning needs could not be loaded.</strong>
        <p>{{ requestsErrorMessage }}</p>
      </div>

      <BaseEmptyState
        v-else-if="!isRequestsPending && requestPage?.data.length === 0"
        title="No learning needs yet"
        description="Create a learning need to share what you want to study."
      >
        <template #icon><Inbox :size="38" /></template>
        <template #action>
          <BaseButton size="sm" @click="openCreateDialog">
            Create Learning Need
          </BaseButton>
        </template>
      </BaseEmptyState>

      <ul v-else-if="requestPage" class="request-list">
        <LearningNeedFeedCard
          v-for="request in requestPage?.data ?? []"
          :key="request.id"
          :request="request"
          :show-learner-profile="false"
        >
          <template #actions>
            <BaseButton
              variant="ghost"
              size="sm"
              :aria-label="`View details for ${request.title}`"
              @click="openDetails(request)"
            >
              <FileText :size="15" aria-hidden="true" />
              View
            </BaseButton>
            <BaseButton
              v-if="canRecommend(request)"
              variant="outline"
              size="sm"
              title="View recommended mentors for this learning need"
              @click="viewRecommendations(request)"
            >
              <Sparkles :size="15" aria-hidden="true" />
              For you
            </BaseButton>
            <BaseButton
              variant="ghost"
              size="sm"
              :disabled="!canEdit(request)"
              :title="canEdit(request)
                ? 'Edit Learning Need'
                : request.source === 'direct'
                  ? 'Direct mentor requests cannot be edited here.'
                  : 'Matched learning needs cannot be edited.'"
              :aria-label="`Edit ${request.title}`"
              @click="openEdit(request)"
            >
              <Pencil :size="15" aria-hidden="true" />
              Edit
            </BaseButton>
            <BaseButton
              variant="danger"
              size="sm"
              :disabled="isDeleting || !canDelete(request)"
              :title="canDelete(request)
                ? 'Delete Learning Need'
                : request.source === 'direct'
                  ? 'Direct mentor requests cannot be deleted here.'
                  : 'Learning needs with matches cannot be deleted.'"
              :aria-label="`Delete ${request.title}`"
              @click="handleDelete(request)"
            >
              <Trash2 :size="15" aria-hidden="true" />
              Delete
            </BaseButton>
          </template>
        </LearningNeedFeedCard>
      </ul>

      <BasePagination
        v-if="requestPage && requestPage.meta.last_page > 1"
        label="My learning needs pages"
        :current-page="currentPage"
        :last-page="requestPage.meta.last_page"
        :total="requestPage.meta.total"
        :per-page="requestPage.meta.per_page"
        item-label="learning needs"
        :busy="isRequestsPending"
        @page="currentPage = $event"
      />
    </BaseCard>

    <dialog
      ref="createDialog"
      class="create-dialog"
      :class="{ 'create-dialog--details': dialogMode === 'details' }"
      aria-labelledby="request-dialog-title"
      @cancel.prevent
      @close="handleDialogClose"
    >
      <section
        class="dialog-shell"
        :class="{ 'dialog-shell--details': dialogMode === 'details' }"
        aria-labelledby="request-dialog-title"
      >
        <FormDialogHeader
          class="dialog-heading"
          :class="{ 'dialog-heading--details': dialogMode === 'details' }"
          :eyebrow="dialogMode === 'details'
            ? (activeRequest?.source === 'direct' ? 'LEARNING REQUEST' : 'LEARNING NEED')
            : 'PEER LEARNING · LEARNER'"
          :title="dialogMode === 'details' && activeRequest
            ? (activeRequest.title || dialogTitle)
            : dialogTitle"
          title-id="request-dialog-title"
          close-label="Close form"
          @close="closeCreateDialog"
        />

        <div class="dialog-content" :class="{ 'dialog-content--details': dialogMode === 'details' }">
          <p v-if="dialogErrorMessage" class="error-message" role="alert">
            {{ dialogErrorMessage }}
          </p>

          <section
            v-if="dialogMode === 'details' && activeRequest"
            class="request-detail-view"
            aria-labelledby="request-dialog-title"
          >
            <section class="details-section">
              <h3>Description</h3>
              <p>{{ activeRequest.description || 'No description provided.' }}</p>
            </section>
            <section class="details-section">
              <h3>Topics</h3>
              <span class="topic-chip">
                {{ activeRequest.topic_title || activeRequest.custom_topic?.title || 'Peer learning topic' }}
              </span>
            </section>

            <section v-if="activeRequest.subject_offering_id" class="details-section">
              <h3>Academic subject</h3>
              <dl class="details-facts">
                <div>
                  <dt>Subject</dt>
                  <dd>
                    <template v-if="activeSubjectOffering?.subject">
                      <span v-if="activeSubjectOffering.subject.subject_code">
                        {{ activeSubjectOffering.subject.subject_code }} —
                      </span>
                      {{ activeSubjectOffering.subject.subject_name || 'Not specified' }}
                    </template>
                    <template v-else>Not available</template>
                  </dd>
                </div>
                <div>
                  <dt>Academic year</dt>
                  <dd>{{ activeSubjectOffering?.academic_year.name || 'Not specified' }}</dd>
                </div>
                <div>
                  <dt>Year level</dt>
                  <dd>{{ activeSubjectOffering?.year_level.name || 'Not specified' }}</dd>
                </div>
                <div>
                  <dt>Major</dt>
                  <dd>{{ activeSubjectOffering?.major.name || 'Not specified' }}</dd>
                </div>
                <div>
                  <dt>Semester</dt>
                  <dd>{{ activeSubjectOffering?.semester.name || 'Not specified' }}</dd>
                </div>
              </dl>
            </section>

            <dl class="details-facts" aria-label="Learning mode">
              <div>
                <dt>Preferred mode</dt>
                <dd>
                  <Video v-if="activeRequest.preferred_mode !== 'in_person'" :size="15" aria-hidden="true" />
                  <UsersRound v-if="activeRequest.preferred_mode !== 'online'" :size="15" aria-hidden="true" />
                  <span class="details-mode-label">{{ activeRequest.preferred_mode === 'online'
                    ? 'Online'
                    : activeRequest.preferred_mode === 'in_person'
                      ? 'In person'
                      : 'Either' }}</span>
                </dd>
              </div>
              <div>
                <dt>Meeting platform</dt>
                <dd>{{ activeRequest.preferred_mode === 'in_person' ? 'Not required' : 'To be arranged' }}</dd>
              </div>
            </dl>

            <section class="details-section">
              <h3>Availability</h3>
              <div class="details-availability">
                <div class="details-availability__row">
                  <div class="details-availability__label">
                    <CalendarDays :size="15" aria-hidden="true" />
                    <strong>Preferred date</strong>
                  </div>
                  <div class="details-availability__values">
                    <template v-if="activeRequest.preferred_start_date && activeRequest.preferred_end_date">
                      <span>From: {{ formatDate(activeRequest.preferred_start_date) }}</span>
                      <span>To: {{ formatDate(activeRequest.preferred_end_date) }}</span>
                    </template>
                    <span v-else-if="activeRequest.preferred_start_date">
                      {{ formatDate(activeRequest.preferred_start_date) }}
                    </span>
                    <span v-else-if="activeRequest.preferred_end_date">
                      {{ formatDate(activeRequest.preferred_end_date) }}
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
                    <template v-if="activeRequest.preferred_start_time && activeRequest.preferred_end_time">
                      <span>From: {{ formatTime12Hour(activeRequest.preferred_start_time) }}</span>
                      <span>To: {{ formatTime12Hour(activeRequest.preferred_end_time) }}</span>
                    </template>
                    <span v-else-if="activeRequest.preferred_start_time">
                      {{ formatTime12Hour(activeRequest.preferred_start_time) }}
                    </span>
                    <span v-else-if="activeRequest.preferred_end_time">
                      {{ formatTime12Hour(activeRequest.preferred_end_time) }}
                    </span>
                    <span v-else>No preferred time selected.</span>
                  </div>
                </div>
              </div>
            </section>

            <section class="details-section">
              <h3>Additional notes</h3>
              <p>{{ activeRequest.preferred_availability || 'No additional availability notes.' }}</p>
            </section>

            <section class="details-section">
              <h3>Status</h3>
              <p>{{ activeRequest.status }}</p>
              <h3>Created</h3>
              <p>{{ formatDate(activeRequest.created_at.slice(0, 10)) }}</p>
            </section>

            <div class="details-actions">
              <BaseButton
                variant="ghost"
                :disabled="!canEdit(activeRequest)"
                :title="canEdit(activeRequest)
                  ? 'Edit Learning Need'
                  : activeRequest.source === 'direct'
                    ? 'Direct mentor requests cannot be edited here.'
                    : 'Matched learning needs cannot be edited.'"
                @click="openEdit(activeRequest)"
              >
                <Pencil :size="15" aria-hidden="true" />
                Edit Learning Need
              </BaseButton>
            </div>
          </section>

          <PeerLearningRequestForm
            v-else-if="dialogMode === 'create' || dialogMode === 'edit'"
            :key="formKey"
            :submitting="isSubmittingForm"
            :initial-request="dialogMode === 'edit' ? activeRequest : null"
            @submit="handleFormSubmit"
            @cancel="closeCreateDialog"
          />
        </div>
      </section>
    </dialog>
  </section>
</template>

<style scoped>
.peer-learning {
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

.requests-toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.request-search-field {
  display: flex;
  flex: 1 1 240px;
  align-items: center;
  gap: 8px;
  min-width: 180px;
  max-width: 330px;
  min-height: 38px;
  padding: 0 11px;
  border: 1px solid #e2dcf2;
  border-radius: 9px;
  background: #fff;
  color: #85809a;
}

.request-search-field:focus-within {
  border-color: #9b79ed;
  box-shadow: 0 0 0 3px #7435ec14;
}

.request-search-field input {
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

.request-toolbar-actions {
  display: flex;
  flex: 0 1 auto;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  margin-left: auto;
}

.requests-summary {
  display: flex;
  justify-content: flex-end;
  margin: 10px 0 18px;
  color: var(--muted);
  font-size: 12px;
  font-weight: 650;
  text-align: right;
}

.create-button {
  flex: none;
}

.panel-heading h2 {
  margin: 0;
  font-size: 18px;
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

.request-filters {
  display: flex;
  flex-wrap: wrap;
  flex: none;
  justify-content: flex-end;
  gap: 8px;
}

.filter-field {
  display: grid;
  min-width: 125px;
  gap: 4px;
}

.filter-field label {
  color: var(--muted);
  font-size: 10px;
  font-weight: 750;
  letter-spacing: 0.02em;
}

.filter-field select {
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

.request-list {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 15px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.request-list :deep(.feed-card-actions) {
  justify-content: flex-end;
}

.topic-chip {
  flex: 0 1 auto;
  min-width: 0;
  width: fit-content;
  max-width: min(65%, 360px);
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

.request-status {
  flex: none;
  padding: 4px 9px;
  border-radius: 999px;
  background: #f3edff;
  color: #6541bb;
  font-size: 11px;
  font-weight: 750;
  text-transform: capitalize;
}

.error-state,
.error-message {
  color: var(--danger);
}

.error-state p {
  margin: 5px 0 0;
}

.create-dialog {
  position: fixed;
  inset: 0;
  width: min(1120px, calc(100vw - 28px));
  max-width: none;
  max-height: calc(100dvh - 24px);
  margin: auto;
  padding: 0;
  overflow: visible;
  border: 0;
  background: transparent;
}

.create-dialog--details {
  width: min(720px, calc(100vw - 28px));
}

.create-dialog::backdrop {
  background: rgb(16 17 50 / 42%);
  backdrop-filter: blur(8px);
}

.dialog-shell {
  display: grid;
  grid-template-rows: auto minmax(0, 1fr);
  height: min(860px, calc(100dvh - 24px));
  max-height: calc(100dvh - 24px);
  overflow: hidden;
  border: 1px solid #e7e0f5;
  border-radius: 22px;
  background: linear-gradient(105deg, #f3edff, #e6ddff);
  box-shadow: 0 24px 80px #21134230;
}

.dialog-shell--details {
  display: flex;
  width: 100%;
  min-height: 0;
  height: auto;
  max-height: calc(100dvh - 24px);
  flex-direction: column;
  box-sizing: border-box;
}

.dialog-content {
  min-height: 0;
  overflow-y: auto;
  overscroll-behavior: contain;
  padding: 18px 26px 20px;
  background: #fff;
}

.dialog-content--details {
  width: 100%;
  min-height: 0;
  max-height: calc(100dvh - 150px);
  flex: 0 1 auto;
  overflow-y: auto;
  padding: 22px;
  box-sizing: border-box;
}

.dialog-content,
.dialog-content * {
  scrollbar-color: #9b9b9b #eeeeee;
  scrollbar-width: thin;
}

.dialog-content *::-webkit-scrollbar {
  width: 8px;
  height: 8px;
}

.dialog-content *::-webkit-scrollbar-track {
  border-radius: 8px;
  background: #eeeeee;
}

.dialog-content *::-webkit-scrollbar-thumb {
  border: 2px solid #eeeeee;
  border-radius: 8px;
  background: #9b9b9b;
}

.dialog-heading--details {
  position: relative;
  z-index: 1;
  flex: none;
  align-self: stretch;
  width: 100%;
  box-sizing: border-box;
  border-radius: 21px 21px 0 0;
}

.error-message {
  margin: 0 0 12px;
}

.page-error {
  margin: 0;
}

.request-detail-view {
  display: grid;
  align-content: start;
  gap: 17px;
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

.details-facts > div {
  min-width: 0;
  padding: 10px 12px;
  border: 1px solid #eee8fa;
  border-radius: 10px;
  background: #fdfbff;
}

.details-facts dt {
  color: #817998;
  font-size: 9px;
  font-weight: 800;
  letter-spacing: 0.05em;
  text-transform: uppercase;
}

.details-facts {
  display: grid;
  align-items: start;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 9px;
  margin: 0;
}

.details-facts dd {
  display: flex;
  min-width: 0;
  flex-wrap: wrap;
  align-items: center;
  gap: 5px;
  margin: 5px 0 0;
  color: var(--text);
  font-size: 12px;
  font-weight: 700;
  overflow-wrap: normal;
  word-break: normal;
  text-transform: capitalize;
}

.details-mode-label {
  display: inline-block;
  min-width: max-content;
  white-space: nowrap;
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
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 10px;
}

@media (max-width: 1024px) {
  .request-list {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 640px) {
  .request-list {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 760px) {
  .requests-toolbar {
    align-items: stretch;
    flex-direction: column;
  }

  .request-search-field {
    width: 100%;
    max-width: 330px;
    flex-basis: auto;
  }

  .request-toolbar-actions {
    width: 100%;
    justify-content: flex-start;
    margin-left: 0;
  }

  .request-filters {
    width: 100%;
    flex: 1 1 auto;
    justify-content: flex-start;
  }

  .create-button {
    align-self: flex-start;
  }

  .dialog-content {
    padding: 18px 16px 16px;
  }

  .dialog-content--details {
    padding: 18px 16px 16px;
  }

  .details-facts {
    grid-template-columns: 1fr;
  }

  .details-availability__row {
    grid-template-columns: 1fr;
    gap: 5px;
  }
}
</style>
