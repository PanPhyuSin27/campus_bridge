<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { ChevronLeft, ChevronRight, Inbox, Search, X } from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import LearningNeedFeedCard from '../components/LearningNeedFeedCard.vue'
import type { LearningNeedFeedItem } from '../interfaces/peerLearningRequest.interface'
import { useLearningNeedsFeed } from '../queries/useLearningNeedsFeed'
import { getPeerLearningApiErrorMessage } from '../utils/apiErrorMessage'

const search = ref('')
const searchTerm = ref('')
const currentPage = ref(1)
const selectedRequest = ref<LearningNeedFeedItem | null>(null)
const detailsDialog = ref<HTMLDialogElement | null>(null)
let searchDebounce: ReturnType<typeof setTimeout> | undefined

const filters = computed(() => ({
  search: searchTerm.value || undefined,
  per_page: 10,
  page: currentPage.value,
}))

const {
  data: feedPage,
  isPending,
  isError,
  error,
} = useLearningNeedsFeed(filters)

const errorMessage = computed(() =>
  getPeerLearningApiErrorMessage(error.value, 'load the learning needs feed'),
)

watch(search, () => {
  if (searchDebounce) clearTimeout(searchDebounce)
  searchDebounce = setTimeout(() => {
    searchTerm.value = search.value.trim()
    currentPage.value = 1
  }, 250)
})

onBeforeUnmount(() => {
  if (searchDebounce) clearTimeout(searchDebounce)
})

async function openDetails(request: LearningNeedFeedItem): Promise<void> {
  selectedRequest.value = request
  await nextTick()

  if (detailsDialog.value && !detailsDialog.value.open) {
    detailsDialog.value.showModal()
  }
}

function closeDetails(): void {
  detailsDialog.value?.close()
}

function handleDialogClick(event: MouseEvent): void {
  if (event.target === detailsDialog.value) {
    closeDetails()
  }
}

function formatDate(value: string | null): string {
  if (!value) return 'Not specified'
  const [year, month, day] = value.slice(0, 10).split('-')
  return `${month}/${day}/${year}`
}
</script>

<template>
  <section class="learning-feed" aria-labelledby="feed-title">
    <header class="feed-hero">
      <div>
        <p class="eyebrow">LEARN TOGETHER</p>
        <h1 id="feed-title">Learning Needs Feed</h1>
        <p class="hero-description">
          Find learners who are looking to study the same topics as you.
        </p>
      </div>
    </header>

    <BaseCard as="section" padded class="feed-panel" aria-labelledby="feed-list-title">
      <div class="feed-toolbar">
        <div>
          <h2 id="feed-list-title">Open learning requests</h2>
          <p>Browse requests shared by other active learners.</p>
        </div>
        <label class="search-field">
          <Search :size="17" aria-hidden="true" />
          <span class="sr-only">Search learning requests</span>
          <input
            v-model="search"
            type="search"
            maxlength="100"
            placeholder="Search topics or requests..."
          />
        </label>
      </div>

      <BaseEmptyState
        v-if="isPending"
        title="Loading learning requests..."
        description="Requests from other learners will appear here shortly."
      >
        <template #icon><Inbox :size="38" /></template>
      </BaseEmptyState>

      <div v-else-if="isError" class="feed-error" role="alert">
        <strong>The learning needs feed could not be loaded.</strong>
        <p>{{ errorMessage }}</p>
      </div>

      <BaseEmptyState
        v-else-if="feedPage?.data.length === 0"
        :title="search.trim() ? 'No matching requests' : 'No open learning requests yet'"
        :description="search.trim()
          ? 'Try another topic or search phrase.'
          : 'Check back later to see what other learners want to study.'"
      >
        <template #icon><Inbox :size="38" /></template>
      </BaseEmptyState>

      <template v-else-if="feedPage">
        <ul class="feed-list">
          <li v-for="request in feedPage.data" :key="request.id">
            <LearningNeedFeedCard :request="request" @view="openDetails" />
          </li>
        </ul>

        <nav v-if="feedPage.meta.last_page > 1" class="pagination" aria-label="Feed pages">
          <BaseButton
            variant="outline"
            size="sm"
            :disabled="currentPage <= 1 || isPending"
            @click="currentPage--"
          >
            <ChevronLeft :size="16" aria-hidden="true" />
            Previous
          </BaseButton>
          <span>Page {{ feedPage.meta.current_page }} of {{ feedPage.meta.last_page }}</span>
          <BaseButton
            variant="outline"
            size="sm"
            :disabled="currentPage >= feedPage.meta.last_page || isPending"
            @click="currentPage++"
          >
            Next
            <ChevronRight :size="16" aria-hidden="true" />
          </BaseButton>
        </nav>
      </template>
    </BaseCard>

    <dialog
      ref="detailsDialog"
      class="details-dialog"
      aria-labelledby="details-title"
      @click="handleDialogClick"
      @close="selectedRequest = null"
    >
      <section v-if="selectedRequest" class="details-shell">
        <header class="details-heading">
          <div>
            <p class="eyebrow">LEARNING NEED</p>
            <h2 id="details-title">Request Details</h2>
          </div>
          <BaseButton variant="ghost" aria-label="Close details" @click="closeDetails">
            <X :size="19" aria-hidden="true" />
          </BaseButton>
        </header>

        <div class="details-content">
          <div class="details-topic-author">
            <span class="topic-chip">
              {{ selectedRequest.topic_title || selectedRequest.custom_topic?.title || 'Peer learning topic' }}
            </span>
            <span class="feed-author">{{ selectedRequest.learner.name }}</span>
          </div>
          <h3>{{ selectedRequest.title }}</h3>
          <dl class="details-list">
            <div>
              <dt>Description</dt>
              <dd>{{ selectedRequest.description || 'No description provided.' }}</dd>
            </div>
            <div v-if="selectedRequest.learning_goal">
              <dt>Learning goal</dt>
              <dd>{{ selectedRequest.learning_goal }}</dd>
            </div>
            <div>
              <dt>Preferred mode</dt>
              <dd>{{ selectedRequest.preferred_mode.replace('_', ' ') }}</dd>
            </div>
            <div>
              <dt>Preferred dates</dt>
              <dd>
                {{ formatDate(selectedRequest.preferred_start_date) }}
                <template v-if="selectedRequest.preferred_end_date">
                  to {{ formatDate(selectedRequest.preferred_end_date) }}
                </template>
              </dd>
            </div>
            <div>
              <dt>Preferred time</dt>
              <dd>
                <template v-if="selectedRequest.preferred_start_time && selectedRequest.preferred_end_time">
                  {{ selectedRequest.preferred_start_time }} to {{ selectedRequest.preferred_end_time }}
                </template>
                <template v-else>Not specified</template>
              </dd>
            </div>
            <div v-if="selectedRequest.preferred_availability">
              <dt>Additional notes</dt>
              <dd>{{ selectedRequest.preferred_availability }}</dd>
            </div>
          </dl>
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

.feed-hero {
  display: flex;
  min-height: 142px;
  align-items: center;
  padding: 25px 30px;
  border: 1px solid #e2d9fc;
  border-radius: 19px;
  background: linear-gradient(106deg, #f2ecff, #ece1ff 57%, #d1cdfc);
}

.eyebrow {
  margin: 0 0 7px;
  color: #6a43cc;
  font-size: 11px;
  font-weight: 850;
  letter-spacing: 0.13em;
}

.feed-hero h1 {
  margin: 0;
  color: #172244;
  font-size: 30px;
}

.hero-description {
  margin: 8px 0 0;
  color: #625b7c;
}

.feed-panel {
  display: grid;
  gap: 20px;
}

.feed-toolbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 18px;
}

.feed-toolbar h2 {
  margin: 0;
  font-size: 19px;
}

.feed-toolbar p {
  margin: 5px 0 0;
  color: var(--muted);
  font-size: 13px;
}

.search-field {
  display: flex;
  width: min(340px, 100%);
  min-height: 42px;
  align-items: center;
  gap: 9px;
  padding: 0 12px;
  border: 1px solid #ded7f2;
  border-radius: 11px;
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

.feed-list {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 15px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.feed-list li {
  min-width: 0;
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
  background: linear-gradient(105deg, #f3edff, #e6ddff);
}

.details-heading .eyebrow {
  margin-bottom: 4px;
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

.details-topic-author {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 9px;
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

.feed-author {
  color: #655d7e;
  font-size: 12px;
  font-weight: 650;
  overflow-wrap: anywhere;
}

.details-content h3 {
  margin: 0;
  font-size: 22px;
  overflow-wrap: anywhere;
}

.details-list {
  display: grid;
  margin: 0;
  overflow: hidden;
  border: 1px solid #ece7f6;
  border-radius: 13px;
}

.details-list > div {
  display: grid;
  grid-template-columns: minmax(130px, 0.35fr) minmax(0, 1fr);
  gap: 14px;
  padding: 13px 15px;
  border-bottom: 1px solid #f0ecf7;
}

.details-list > div:last-child {
  border-bottom: 0;
}

.details-list dt {
  color: #77718f;
  font-size: 12px;
  font-weight: 750;
}

.details-list dd {
  min-width: 0;
  margin: 0;
  color: var(--text);
  font-size: 13px;
  overflow-wrap: anywhere;
  white-space: pre-wrap;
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

@media (max-width: 760px) {
  .feed-list {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 600px) {
  .feed-hero {
    min-height: 120px;
    padding: 20px;
  }

  .feed-hero h1 {
    font-size: 25px;
  }

  .feed-toolbar {
    align-items: stretch;
    flex-direction: column;
  }

  .search-field {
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

  .details-list > div {
    grid-template-columns: 1fr;
    gap: 5px;
  }
}
</style>
