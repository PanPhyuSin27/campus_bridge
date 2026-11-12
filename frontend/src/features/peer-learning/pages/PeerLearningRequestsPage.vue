<script setup lang="ts">
import { ref, watch } from 'vue'
import { FileText, Handshake, Inbox, Plus } from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import PeerLearningRequestForm from '../components/PeerLearningRequestForm.vue'
import { useCreatePeerLearningRequest } from '../mutations/useCreatePeerLearningRequest'
import type { CreatePeerLearningRequestPayload } from '../interfaces/peerLearningRequest.interface'
import { usePeerLearningRequests } from '../queries/usePeerLearningRequests'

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
  isError: isCreateError,
  error: createError,
  isSuccess: isCreateSuccess,
} = useCreatePeerLearningRequest()

const createDialog = ref<HTMLDialogElement | null>(null)
const formKey = ref(0)
const showCreatedNotice = ref(false)

watch(isCreateSuccess, (success) => {
  if (!success) return

  showCreatedNotice.value = true

  if (createDialog.value?.open) {
    createDialog.value.close()
  }
})

function openCreateDialog(): void {
  showCreatedNotice.value = false
  resetCreateMutation()

  if (createDialog.value && !createDialog.value.open) {
    createDialog.value.showModal()
  }
}

function closeCreateDialog(): void {
  createDialog.value?.close()
}

function handleDialogClose(): void {
  formKey.value += 1
  resetCreateMutation()
}

function handleDialogClick(event: MouseEvent): void {
  if (event.target === createDialog.value) {
    closeCreateDialog()
  }
}

function handleCreate(payload: CreatePeerLearningRequestPayload): void {
  createRequest(payload)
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

    <p v-if="showCreatedNotice" class="success-message" role="status">
      Your learning request was created.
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
        <p>{{ requestsError?.message || 'Please try again in a moment.' }}</p>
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
          <div class="request-copy">
            <h3>{{ request.title }}</h3>
            <p v-if="request.description">{{ request.description }}</p>
            <span class="request-mode">
              {{ request.preferred_mode.replace('_', ' ') }}
            </span>
          </div>
          <span class="request-status">{{ request.status }}</span>
        </li>
      </ul>
    </BaseCard>

    <dialog
      ref="createDialog"
      class="create-dialog"
      aria-labelledby="create-dialog-title"
      @click="handleDialogClick"
      @close="handleDialogClose"
    >
      <BaseCard as="section" padded class="dialog-card">
        <header class="dialog-heading">
          <div>
            <h2 id="create-dialog-title">Create a learning request</h2>
            <p>Choose one of the five newest shared topics.</p>
          </div>
          <BaseButton
            variant="ghost"
            size="sm"
            aria-label="Close form"
            @click="closeCreateDialog"
          >
            Close
          </BaseButton>
        </header>

        <p v-if="isCreateError" class="error-message" role="alert">
          Could not create the request{{ createError?.message ? `: ${createError.message}` : '.' }}
        </p>

        <PeerLearningRequestForm
          :key="formKey"
          :submitting="isCreating"
          @submit="handleCreate"
        />
      </BaseCard>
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
  gap: 2px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.request-list li {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 14px;
  padding: 14px 0;
  border-top: 1px solid #f0ecfa;
}

.request-copy {
  min-width: 0;
}

.request-copy h3 {
  margin: 0;
  color: var(--text);
  font-size: 14px;
}

.request-copy p {
  margin: 4px 0 7px;
  color: var(--muted);
  overflow-wrap: anywhere;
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
  width: min(600px, calc(100vw - 28px));
  max-width: none;
  max-height: calc(100vh - 32px);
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

.dialog-card {
  max-height: calc(100vh - 32px);
  overflow: auto;
}

.dialog-heading {
  align-items: flex-start;
  justify-content: space-between;
}

.dialog-heading > div {
  min-width: 0;
}

.error-message {
  margin: 0 0 12px;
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
}
</style>
