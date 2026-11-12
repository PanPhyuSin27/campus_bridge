<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import {
  Eye,
  FileText,
  Handshake,
  Inbox,
  Pencil,
  Plus,
  Trash2,
  X,
} from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import PeerLearningRequestForm from '../components/PeerLearningRequestForm.vue'
import { useCreatePeerLearningRequest } from '../mutations/useCreatePeerLearningRequest'
import type {
  CreatePeerLearningRequestPayload,
  PeerLearningRequest,
  UpdatePeerLearningRequestPayload,
} from '../interfaces/peerLearningRequest.interface'
import { usePeerLearningRequests } from '../queries/usePeerLearningRequests'
import { getPeerLearningApiErrorMessage } from '../utils/apiErrorMessage'
import { useUpdatePeerLearningRequest } from '../mutations/useUpdatePeerLearningRequest'
import { useDeletePeerLearningRequest } from '../mutations/useDeletePeerLearningRequest'

const {
  data: requestPage,
  isPending: isRequestsPending,
  isError: isRequestsError,
  error: requestsError,
} = usePeerLearningRequests({ per_page: 10 })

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
const pageNotice = ref('')
const isSubmittingForm = computed(() => isCreating.value || isUpdating.value)
const requestsErrorMessage = computed(() =>
  getPeerLearningApiErrorMessage(requestsError.value, 'load your learning requests'),
)
const dialogErrorMessage = computed(() => {
  const error = dialogMode.value === 'edit' ? updateError.value : createError.value
  const action = dialogMode.value === 'edit'
    ? 'update the learning request'
    : 'create the learning request'

  return error ? getPeerLearningApiErrorMessage(error, action) : ''
})
const deleteErrorMessage = computed(() =>
  getPeerLearningApiErrorMessage(deleteError.value, 'delete the learning request'),
)

watch(isCreateSuccess, (success) => {
  if (!success) return

  pageNotice.value = 'Your learning request was created.'

  if (createDialog.value?.open) {
    createDialog.value.close()
  }
})

watch(isUpdateSuccess, (success) => {
  if (!success) return

  pageNotice.value = 'Your learning request was updated.'

  if (createDialog.value?.open) {
    createDialog.value.close()
  }
})

watch(isDeleteSuccess, (success) => {
  if (success) pageNotice.value = 'Your learning request was deleted.'
})

function resetMutations(): void {
  resetCreateMutation()
  resetUpdateMutation()
  resetDeleteMutation()
}

function showDialog(mode: 'create' | 'edit' | 'details', request?: PeerLearningRequest): void {
  pageNotice.value = ''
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
  showDialog('edit', request)
}

function closeCreateDialog(): void {
  createDialog.value?.close()
}

function handleDialogClose(): void {
  dialogMode.value = null
  activeRequest.value = null
  formKey.value += 1
  resetMutations()
}

function handleDialogClick(event: MouseEvent): void {
  if (event.target === createDialog.value) {
    closeCreateDialog()
  }
}

function handleFormSubmit(payload: CreatePeerLearningRequestPayload): void {
  if (dialogMode.value === 'edit' && activeRequest.value) {
    const updatePayload: UpdatePeerLearningRequestPayload = {
      ...payload,
      subject_offering_id: null,
    }

    updateRequest({ id: activeRequest.value.id, payload: updatePayload })
    return
  }

  createRequest(payload)
}

function handleDelete(request: PeerLearningRequest): void {
  const shouldDelete = window.confirm(
    `Delete "${request.title}"? This cannot be undone.`,
  )

  if (shouldDelete) {
    pageNotice.value = ''
    resetDeleteMutation()
    deleteRequest(request.id)
  }
}

function formatDate(value: string | null): string {
  if (!value) return 'Not specified'

  const [year, month, day] = value.split('-')
  return `${month}/${day}/${year}`
}
</script>

<template>
  <section class="peer-learning" aria-labelledby="peer-learning-title">
    <header class="hero">
      <div class="hero-copy">
        <div class="eyebrow">LEARN TOGETHER</div>
        <h1 id="peer-learning-title">Peer Learning</h1>
        <p>
          Ask for help with a topic and connect with learners who can support your goals.
        </p>
      </div>
      <Handshake class="hero-icon" :size="62" stroke-width="1.7" aria-hidden="true" />
    </header>

    <p v-if="pageNotice" class="success-message" role="status">
      {{ pageNotice }}
    </p>
    <p v-if="isDeleteError" class="error-message page-error" role="alert">
      {{ deleteErrorMessage }}
    </p>

    <BaseCard as="section" padded class="panel" aria-labelledby="requests-heading">
      <div class="requests-toolbar">
        <div class="panel-heading">
          <span class="heading-icon" aria-hidden="true">
            <FileText :size="20" />
          </span>
          <div>
            <h2 id="requests-heading">My learning requests</h2>
            <p>Requests you have shared with the campus community.</p>
          </div>
          <span v-if="requestPage" class="total-count">
            {{ requestPage.meta.total }} total
          </span>
        </div>
        <BaseButton class="create-button" @click="openCreateDialog">
          <Plus :size="17" aria-hidden="true" />
          Create Learning Request
        </BaseButton>
      </div>

      <BaseEmptyState
        v-if="isRequestsPending"
        title="Loading requests..."
        description="Your learning requests will appear here shortly."
      >
        <template #icon><Inbox :size="38" /></template>
      </BaseEmptyState>

      <div v-else-if="isRequestsError" class="error-state" role="alert">
        <strong>Requests could not be loaded.</strong>
        <p>{{ requestsErrorMessage }}</p>
      </div>

      <BaseEmptyState
        v-else-if="requestPage?.data.length === 0"
        title="No learning requests yet"
        description="Create a request to tell other learners what you want to study."
      >
        <template #icon><Inbox :size="38" /></template>
        <template #action>
          <BaseButton size="sm" @click="openCreateDialog">
            Create a request
          </BaseButton>
        </template>
      </BaseEmptyState>

      <ul v-else class="request-list">
        <li v-for="request in requestPage?.data ?? []" :key="request.id">
          <div class="request-card-top">
            <span class="topic-chip">
              {{ request.custom_topic?.title || 'Peer learning topic' }}
            </span>
            <div class="request-top-actions">
              <span class="request-status">{{ request.status }}</span>
              <BaseButton
                variant="ghost"
                size="sm"
                :aria-label="`View details for ${request.title}`"
                @click="openDetails(request)"
              >
                <Eye :size="15" aria-hidden="true" />
                
              </BaseButton>
            </div>
          </div>
          <div class="request-copy">
            <h3>{{ request.title }}</h3>
            <p v-if="request.description">{{ request.description }}</p>
          </div>
          <div class="request-details">
            <div class="request-meta">
              <span class="request-mode">
                {{ request.preferred_mode.replace('_', ' ') }}
              </span>
              <span v-if="request.preferred_start_date" class="request-schedule">
                {{ request.preferred_start_date }}
                <template v-if="request.preferred_end_date">
                  to {{ request.preferred_end_date }}
              </template>
              <template v-if="request.preferred_start_time && request.preferred_end_time">
                · {{ request.preferred_start_time }}–{{ request.preferred_end_time }}
              </template>
            </span>
              <span v-if="request.preferred_availability" class="request-schedule">
                {{ request.preferred_availability }}
              </span>
            </div>
            <div class="request-card-actions">
              <BaseButton
                variant="outline"
                size="sm"
                :disabled="!request.custom_topic_id"
                :title="request.custom_topic_id ? 'Edit this request' : 'Only custom-topic requests can be edited here'"
                @click="openEdit(request)"
              >
                <Pencil :size="15" aria-hidden="true" />
                
              </BaseButton>
              <BaseButton
                variant="danger"
                size="sm"
                :disabled="isDeleting"
                @click="handleDelete(request)"
              >
                <Trash2 :size="15" aria-hidden="true" />
                
              </BaseButton>
            </div>
          </div>
        </li>
      </ul>
    </BaseCard>

    <dialog
      ref="createDialog"
      class="create-dialog"
      aria-labelledby="request-dialog-title"
      @click="handleDialogClick"
      @close="handleDialogClose"
    >
      <section class="dialog-shell" aria-labelledby="request-dialog-title">
        <header class="dialog-heading">
          <div>
            <p class="dialog-eyebrow">PEER LEARNING · LEARNER</p>
            <h2 id="request-dialog-title">
              {{ dialogMode === 'details'
                ? 'Learning Request Details'
                : dialogMode === 'edit'
                  ? 'Edit Learning Request'
                  : 'Request Peer Learning' }}
            </h2>
          </div>
          <BaseButton
            variant="ghost"
            aria-label="Close form"
            @click="closeCreateDialog"
          >
            <X :size="20" aria-hidden="true" />
          </BaseButton>
        </header>

        <div class="dialog-content">
          <p v-if="dialogErrorMessage" class="error-message" role="alert">
            {{ dialogErrorMessage }}
          </p>

          <section
            v-if="dialogMode === 'details' && activeRequest"
            class="request-detail-view"
            aria-label="Learning request details"
          >
            <div class="detail-topic-status">
              <span class="topic-chip">
                {{ activeRequest.custom_topic?.title || 'Peer learning topic' }}
              </span>
              <span class="request-status">{{ activeRequest.status }}</span>
            </div>
            <h3>{{ activeRequest.title }}</h3>
            <dl class="detail-list">
              <div>
                <dt>Description</dt>
                <dd>{{ activeRequest.description || 'No description provided.' }}</dd>
              </div>
              <div v-if="activeRequest.learning_goal">
                <dt>Learning goal</dt>
                <dd>{{ activeRequest.learning_goal }}</dd>
              </div>
              <div>
                <dt>Preferred learning mode</dt>
                <dd>{{ activeRequest.preferred_mode.replace('_', ' ') }}</dd>
              </div>
              <div>
                <dt>Preferred dates</dt>
                <dd>
                  {{ formatDate(activeRequest.preferred_start_date) }}
                  <template v-if="activeRequest.preferred_end_date">
                    to {{ formatDate(activeRequest.preferred_end_date) }}
                  </template>
                </dd>
              </div>
              <div>
                <dt>Preferred time</dt>
                <dd v-if="activeRequest.preferred_start_time && activeRequest.preferred_end_time">
                  {{ activeRequest.preferred_start_time }} to {{ activeRequest.preferred_end_time }}
                </dd>
                <dd v-else>Not specified</dd>
              </div>
              <div v-if="activeRequest.preferred_availability">
                <dt>Additional notes</dt>
                <dd>{{ activeRequest.preferred_availability }}</dd>
              </div>
              <div>
                <dt>Created</dt>
                <dd>{{ formatDate(activeRequest.created_at.slice(0, 10)) }}</dd>
              </div>
            </dl>
            <div class="detail-actions">
              <BaseButton variant="outline" @click="closeCreateDialog">Close</BaseButton>
              <BaseButton
                :disabled="!activeRequest.custom_topic_id"
                @click="openEdit(activeRequest)"
              >
                <Pencil :size="15" aria-hidden="true" />
                Edit Request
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

.hero {
  position: relative;
  display: flex;
  min-height: 142px;
  align-items: center;
  justify-content: space-between;
  gap: 18px;
  overflow: hidden;
  padding: 25px 30px;
  border: 1px solid #e2d9fc;
  border-radius: 19px;
  background: linear-gradient(106deg, #f2ecff, #ece1ff 57%, #d1cdfc);
}

.hero::after {
  position: absolute;
  right: -90px;
  bottom: -180px;
  width: 300px;
  height: 250px;
  border-radius: 50%;
  background: #fff6;
  content: '';
}

.hero-copy {
  position: relative;
  z-index: 1;
  max-width: 570px;
}

.eyebrow {
  color: #6a43cc;
  font-size: 10px;
  font-weight: 850;
  letter-spacing: 0.17em;
}

.hero h1 {
  margin: 5px 0;
  color: var(--text);
  font-size: 29px;
}

.hero p {
  margin: 0;
  color: #545475;
}

.hero-icon {
  position: absolute;
  right: 18px;
  bottom: -8px;
  color: #6c2dea;
  opacity: 0.12;
}

.panel {
  min-width: 0;
}

.panel-heading,
.dialog-heading {
  display: flex;
  align-items: center;
  gap: 11px;
  margin-bottom: 17px;
}

.requests-toolbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  margin-bottom: 17px;
}

.requests-toolbar .panel-heading {
  min-width: 0;
  margin-bottom: 0;
}

.create-button {
  flex: none;
}

.panel-heading h2,
.dialog-heading h2 {
  margin: 0;
  font-size: 18px;
}

.panel-heading p,
.dialog-heading p {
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

.request-list {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 15px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.request-list li {
  display: flex;
  flex-direction: column;
  gap: 13px;
  min-width: 0;
  height: 100%;
  padding: 18px;
  border: 1px solid #e9e3f7;
  border-radius: 15px;
  background: linear-gradient(160deg, #fff, #fcfaff);
  box-shadow: 0 7px 20px #2617480a;
}

.request-card-top,
.request-details {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

.request-card-top {
  min-width: 0;
}

.request-top-actions {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  flex-wrap: wrap;
  gap: 7px;
}

.topic-chip {
  flex: 1 1 auto;
  min-width: 0;
  max-width: 70%;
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

.request-copy {
  min-width: 0;
  overflow-wrap: anywhere;
}

.request-copy h3 {
  margin: 0;
  color: var(--text);
  font-size: 14px;
  overflow-wrap: anywhere;
}

.request-copy p {
  margin: 6px 0 0;
  color: var(--muted);
  overflow-wrap: anywhere;
  line-height: 1.55;
}

.request-details {
  justify-content: space-between;
  align-items: flex-end;
  flex-wrap: wrap;
  gap: 10px 12px;
  min-width: 0;
  margin-top: auto;
  padding-top: 11px;
  border-top: 1px solid #f0ecfa;
}

.request-meta {
  display: flex;
  flex: 1 1 150px;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 12px;
  min-width: 0;
}

.request-mode {
  color: #77718f;
  font-size: 11px;
  text-transform: capitalize;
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

.request-schedule {
  min-width: 0;
  color: #716b88;
  font-size: 11px;
  overflow-wrap: anywhere;
}

.request-card-actions {
  display: flex;
  flex: 0 0 auto;
  flex-wrap: nowrap;
  justify-content: flex-end;
  gap: 7px;
}

.success-message {
  margin: 0;
  color: var(--success);
  font-weight: 650;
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
  width: min(960px, calc(100vw - 28px));
  max-width: none;
  max-height: calc(100dvh - 24px);
  margin: auto;
  padding: 0;
  overflow: visible;
  border: 0;
  background: transparent;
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
  background: #fff;
  box-shadow: 0 24px 80px #21134230;
}

.dialog-content {
  min-height: 0;
  overflow-y: auto;
  overscroll-behavior: contain;
  padding: 25px 26px 26px;
}

.dialog-heading {
  min-height: 100px;
  align-items: center;
  justify-content: space-between;
  margin: 0;
  padding: 20px 26px;
  background: linear-gradient(105deg, #f3edff, #e6ddff);
}

.dialog-eyebrow {
  margin: 0 0 5px !important;
  color: #6939d2 !important;
  font-size: 11px !important;
  font-weight: 850;
  letter-spacing: 0.13em;
}

.dialog-heading h2 {
  font-size: 23px;
}

.dialog-heading > div {
  min-width: 0;
}

.error-message {
  margin: 0 0 12px;
}

.page-error {
  margin: 0;
}

.request-detail-view {
  display: grid;
  gap: 18px;
}

.detail-topic-status {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.request-detail-view > h3 {
  margin: 0;
  color: var(--text);
  font-size: 23px;
  overflow-wrap: anywhere;
}

.detail-list {
  display: grid;
  gap: 0;
  margin: 0;
  border: 1px solid #ece7f6;
  border-radius: 14px;
  overflow: hidden;
}

.detail-list > div {
  display: grid;
  grid-template-columns: minmax(145px, 0.35fr) minmax(0, 1fr);
  gap: 14px;
  padding: 14px 16px;
  border-bottom: 1px solid #f0ecf7;
}

.detail-list > div:last-child {
  border-bottom: 0;
}

.detail-list dt {
  color: #77718f;
  font-size: 12px;
  font-weight: 750;
}

.detail-list dd {
  margin: 0;
  color: var(--text);
  font-size: 13px;
  overflow-wrap: anywhere;
  white-space: pre-wrap;
}

.detail-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
}

@media (max-width: 760px) {
  .request-list {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 650px) {
  .hero {
    align-items: flex-start;
    flex-direction: column;
    padding: 20px;
  }

  .hero h1 {
    font-size: 24px;
  }

  .requests-toolbar {
    align-items: flex-start;
    flex-direction: column;
  }

  .requests-toolbar .panel-heading {
    width: 100%;
  }

  .create-button {
    align-self: flex-start;
  }

  .total-count {
    margin-left: auto;
  }

  .dialog-content {
    padding: 18px 16px 16px;
  }

  .dialog-heading {
    min-height: 84px;
    padding: 16px;
  }

  .dialog-heading h2 {
    font-size: 20px;
  }

  .detail-list > div {
    grid-template-columns: 1fr;
    gap: 5px;
  }
}
</style>
