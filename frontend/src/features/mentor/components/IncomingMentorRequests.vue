<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { Inbox, Search, X } from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import BaseTable from '@/components/ui/BaseTable.vue'
import ClearFiltersButton from '@/components/ui/ClearFiltersButton.vue'
import { ITEMS_PER_PAGE } from '@/constants/pagination'
import { useToast } from '@/composables/useToast'
import { getMentorApiError } from '../utils/apiErrorMessage'
import {
  useIncomingMentorRequests,
  useRespondToMentorRequest,
} from '../queries/useIncomingMentorRequests'
import type { IncomingMentorRequest } from '../interfaces/mentorIncomingRequest.interface'

const toast = useToast()
const route = useRoute()
const requestsQuery = useIncomingMentorRequests()
const respondMutation = useRespondToMentorRequest()
const search = ref('')
const selectedPostId = ref('all')
const lastError = ref('')
const currentPage = ref(1)
const requestColumns = ['No.', 'Topic title', 'Learner name', 'Topic name', 'Actions'] as const
const requestColumnClasses = ['number-column'] as const

function topicName(request: IncomingMentorRequest): string {
  const requestTopic = request.peer_learning_request?.topic_title?.trim()
  if (requestTopic) return requestTopic

  const postTopics = request.mentor_post?.topic_titles?.filter(Boolean) ?? []
  return postTopics.length ? postTopics.join(', ') : '—'
}

/**
 * Whether a pending request can be accepted right now.
 *
 * Pausing a post stops recruitment without cancelling anything that already
 * exists, so pending requests stay visible but cannot be accepted until the
 * post is resumed. An archived post is retired permanently. Rejecting remains
 * available in both cases, which is the intended resolution path.
 */
function acceptBlocker(request: IncomingMentorRequest): string | null {
  if (request.requires_confirmation === true) {
    return 'The learner must confirm the updated mentor post arrangements first.'
  }

  const status = request.mentor_post?.status

  if (status === 'paused') {
    return 'This mentor post is paused. Resume the post before accepting new learners.'
  }

  if (status === 'archived') {
    return 'This mentor post is archived and can no longer accept learners.'
  }

  return null
}

function canAccept(request: IncomingMentorRequest): boolean {
  return acceptBlocker(request) === null
}

const pendingRequests = computed(() => requestsQuery.data.value?.data ?? [])
const focusedMatchId = computed<number | null>(() => {
  const raw = route.query.request
  const value = Array.isArray(raw) ? raw[0] : raw

  if (typeof value !== 'string' || !/^\d+$/.test(value)) return null

  const parsed = Number(value)
  return Number.isSafeInteger(parsed) && parsed > 0 ? parsed : null
})

let lastScrolledMatchId: number | null = null

watch(focusedMatchId, () => {
  lastScrolledMatchId = null
})

const postOptions = computed(() => {
  const counts = new Map<number, { id: number; title: string; count: number }>()

  for (const request of pendingRequests.value) {
    const post = request.mentor_post
    if (!post) continue

    const option = counts.get(post.id) ?? {
      id: post.id,
      title: post.title,
      count: 0,
    }
    option.count += 1
    counts.set(post.id, option)
  }

  return [...counts.values()].sort((first, second) => first.title.localeCompare(second.title))
})

const filteredRequests = computed(() => {
  const searchTerm = search.value.trim().toLocaleLowerCase()

  return pendingRequests.value.filter((request) => {
    if (
      selectedPostId.value !== 'all'
      && request.mentor_post?.id !== Number(selectedPostId.value)
    ) {
      return false
    }

    if (!searchTerm) return true

    const searchableText = [
      request.peer_learning_request?.title,
      request.peer_learning_request?.learner?.name,
      request.peer_learning_request?.topic_title,
      request.mentor_post?.title,
      request.message,
    ].filter(Boolean).join(' ').toLocaleLowerCase()

    return searchableText.includes(searchTerm)
  })
})
const requestsLastPage = computed(() =>
  Math.max(1, Math.ceil(filteredRequests.value.length / ITEMS_PER_PAGE)),
)
const visibleRequests = computed(() => {
  const start = (currentPage.value - 1) * ITEMS_PER_PAGE
  return filteredRequests.value.slice(start, start + ITEMS_PER_PAGE)
})

watch([search, selectedPostId], () => {
  currentPage.value = 1
}, { flush: 'sync' })

watch(filteredRequests, () => {
  if (currentPage.value > requestsLastPage.value) {
    currentPage.value = requestsLastPage.value
  }
})

watch(
  [focusedMatchId, filteredRequests],
  async ([matchId, requests]) => {
    if (matchId === null || matchId === lastScrolledMatchId) return

    const requestIndex = requests.findIndex((request) => request.id === matchId)
    if (requestIndex < 0) return

    currentPage.value = Math.floor(requestIndex / ITEMS_PER_PAGE) + 1
    lastScrolledMatchId = matchId
    await nextTick()
    document
      .getElementById(`incoming-request-${matchId}`)
      ?.scrollIntoView({ behavior: 'smooth', block: 'center' })
  },
  { immediate: true },
)

const hasActiveFilters = computed(() =>
  Boolean(search.value.trim() || selectedPostId.value !== 'all'),
)

function clearFilters(): void {
  search.value = ''
  selectedPostId.value = 'all'
}

function respond(matchId: number, decision: 'accept' | 'reject'): void {
  if (respondMutation.isPending.value) return
  lastError.value = ''

  respondMutation.mutate(
    { matchId, decision },
    {
      onSuccess: () => toast.success(
        decision === 'accept'
          ? 'Mentor request accepted. The learner is now in Accepted Learners.'
          : 'Mentor request rejected.',
        { duration: 3000 },
      ),
      onError: (error) => {
        const message = getMentorApiError(error, 'respond to the mentor request')
        lastError.value = message
        toast.error(message, { duration: 4000 })
      },
    },
  )
}
</script>

<template>
  <BaseCard as="section" padded class="incoming-requests" aria-labelledby="incoming-requests-title">
    <header class="requests-heading">
    </header>

    <div v-if="pendingRequests.length" class="request-toolbar" aria-label="Search and filter incoming requests">
      <label class="request-search">
        <Search :size="16" aria-hidden="true" />
        <span class="sr-only">Search incoming requests</span>
        <input v-model="search" type="search" placeholder="Search learners, topics, or requests..." />
      </label>

      <div class="request-filter-controls">
        <label class="request-post-filter">
          <span class="sr-only">Filter by mentor post</span>
          <select v-model="selectedPostId">
            <option value="all">All mentor posts ({{ pendingRequests.length }})</option>
            <option v-for="post in postOptions" :key="post.id" :value="String(post.id)">
              {{ post.title }} ({{ post.count }} {{ post.count === 1 ? 'request' : 'requests' }})
            </option>
          </select>
        </label>
        <ClearFiltersButton v-if="hasActiveFilters" @clear="clearFilters" />
      </div>
    </div>

    <div v-if="requestsQuery.isPending.value" class="request-state" role="status">
      Loading incoming requests...
    </div>
    <div v-else-if="requestsQuery.isError.value" class="request-error" role="alert">
      <span>Could not load incoming requests.</span>
      <BaseButton variant="outline" size="sm" @click="requestsQuery.refetch()">Try again</BaseButton>
    </div>
    <p v-else-if="lastError" class="request-error" role="alert">{{ lastError }}</p>
    <BaseEmptyState
      v-else-if="pendingRequests.length === 0"
      title="No pending requests"
      description="New learner requests for your mentor posts will appear here."
    >
      <template #icon><Inbox :size="36" /></template>
    </BaseEmptyState>
    <BaseEmptyState
      v-else-if="filteredRequests.length === 0"
      title="No matching requests"
      description="Try another learner, topic, or mentor post, or clear the filters."
    >
      <template #icon><Inbox :size="36" /></template>
    </BaseEmptyState>
    <div v-else class="app-table-wrapper request-table-wrapper">
      <div class="app-table-scroll">
        <BaseTable
          class="app-table request-table"
          :columns="requestColumns"
          :column-classes="requestColumnClasses"
          caption="Incoming learner requests"
        >
          <template #colgroup>
            <colgroup>
              <col style="width: 55px" />
              <col style="width: 34%" />
              <col style="width: 17%" />
              <col style="width: 17%" />
              <col style="width: 26%" />
            </colgroup>
          </template>
          <tbody>
            <tr
              v-for="(request, index) in visibleRequests"
              :id="`incoming-request-${request.id}`"
              :key="request.id"
              :class="{ 'request-row--focused': request.id === focusedMatchId }"
            >
              <td class="number-cell">{{ (currentPage - 1) * ITEMS_PER_PAGE + index + 1 }}</td>
              <td class="request-topic-cell">

                <span v-if="request.mentor_post?.title" class="request-post-title">
                <strong class="request-topic-title">
                  {{ request.peer_learning_request?.title ?? 'Learning request' }}
                </strong>
                </span>
                <span v-if="request.message" class="request-message">{{ request.message }}</span>
                <span v-if="request.requires_confirmation" class="post-state-note">
                  Awaiting Learner Confirmation
                </span>
                <span
                  v-else-if="request.mentor_post?.status === 'paused'"
                  class="post-state-note post-state-note--paused"
                >
                  This post is paused. Resume it before accepting this learner. You can still reject the request.
                </span>
                <span
                  v-else-if="request.mentor_post?.status === 'archived'"
                  class="post-state-note post-state-note--archived"
                >
                  This post is archived and can no longer accept learners. You can still reject the request.
                </span>
              </td>
              <td>{{ request.peer_learning_request?.learner?.name ?? 'Learner' }}</td>
              <td>{{ topicName(request) }}</td>
              <td class="actions-column">
                <div class="action-buttons">
                  <BaseButton
                    variant="danger"
                    size="sm"
                    :disabled="respondMutation.isPending.value"
                    @click="respond(request.id, 'reject')"
                    >
                    <X :size="15" aria-hidden="true" />
                    Reject
                  </BaseButton>
                  <BaseButton
                    variant="ghost"
                    size="sm"
                    :disabled="respondMutation.isPending.value || !canAccept(request)"
                    :title="acceptBlocker(request) ?? undefined"
                    @click="respond(request.id, 'accept')"
                  >
                    {{ respondMutation.isPending.value ? 'Accepting...' : 'Accept' }}
                  </BaseButton>

                </div>
              </td>
            </tr>
          </tbody>
        </BaseTable>
      </div>
    </div>

    <BasePagination
      v-if="!requestsQuery.isPending.value && !requestsQuery.isError.value && !lastError && filteredRequests.length > ITEMS_PER_PAGE"
      label="Incoming mentor requests pagination"
      :current-page="currentPage"
      :last-page="requestsLastPage"
      :total="filteredRequests.length"
      :per-page="ITEMS_PER_PAGE"
      item-label="requests"
      :busy="requestsQuery.isPending.value || respondMutation.isPending.value"
      @page="currentPage = $event"
    />
  </BaseCard>
</template>

<style scoped>
.incoming-requests {
  display: grid;
  gap: 14px;
}

.incoming-requests :deep(.requests-heading) {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
}

.incoming-requests :deep(h2) {
  display: flex;
  align-items: center;
  gap: 9px;
  margin: 0;
  font-size: 19px;
}

.incoming-requests :deep(header p) {
  margin: 4px 0 0;
  color: var(--muted);
  font-size: 13px;
}

.incoming-requests :deep(.requests-summary) {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  margin: 10px 0 18px;
  padding: 4px 9px;
  border-radius: 999px;
  background: #f3edff;
  color: #6335c5;
  font-size: 11px;
  font-weight: 750;
  text-align: right;
  white-space: nowrap;
}

.incoming-requests :deep(.request-toolbar) {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

.incoming-requests :deep(.request-search) {
  display: flex;
  flex: 1 1 240px;
  width: 100%;
  min-width: 180px;
  max-width: 330px;
  min-height: 38px;
  align-items: center;
  gap: 8px;
  padding: 0 10px;
  border: 1px solid #ded8ed;
  border-radius: 8px;
  background: #fff;
  color: var(--muted);
}

.incoming-requests :deep(.request-search:focus-within) {
  border-color: var(--purple);
  outline: 3px solid rgb(108 45 234 / 12%);
}

.incoming-requests :deep(.request-search input) {
  width: 100%;
  min-width: 0;
  border: 0;
  outline: 0;
  background: transparent;
  color: var(--text);
  font: inherit;
  font-size: 12px;
}

.incoming-requests :deep(.request-post-filter select) {
  box-sizing: border-box;
  width: min(330px, 100%);
  min-width: 125px;
  min-height: 36px;
  padding: 6px 9px;
  border: 1px solid #ded8ed;
  border-radius: 8px;
  background: #fff;
  color: var(--text);
  font: inherit;
  font-size: 12px;
}

.incoming-requests :deep(.request-filter-controls) {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  margin-left: auto;
}

.incoming-requests :deep(.request-post-filter select:focus-visible) {
  border-color: var(--purple);
  outline: 3px solid rgb(108 45 234 / 12%);
}

.incoming-requests :deep(.request-table) {
  min-width: 900px;
}

.incoming-requests :deep(.request-table td) {
  overflow-wrap: anywhere;
}

.incoming-requests :deep(.request-row--focused td) {
  background: #faf7ff;
  border-top: 1px solid #8b5cf6;
  border-bottom: 1px solid #8b5cf6;
}

.incoming-requests :deep(.request-topic-cell) {
  vertical-align: top;
}

.incoming-requests :deep(.request-topic-title),
.incoming-requests :deep(.request-post-title),
.incoming-requests :deep(.request-message),
.incoming-requests :deep(.post-state-note) {
  display: block;
}

.incoming-requests :deep(.request-topic-title) {
  color: #302744;
}

.incoming-requests :deep(.request-post-title),
.incoming-requests :deep(.request-message) {
  margin-top: 5px;
  color: var(--muted);
}

.incoming-requests :deep(.post-state-note) {
  margin-top: 6px;
  font-weight: 650;
}

.incoming-requests :deep(.post-state-note--paused) {
  color: #8a5a00;
}

.incoming-requests :deep(.post-state-note--archived) {
  color: #6b6478;
}

.incoming-requests :deep(.request-state) {
  color: var(--muted);
}

.incoming-requests :deep(.request-error) {
  display: flex;
  align-items: center;
  gap: 10px;
  color: #b4233a;
}


.incoming-requests :deep(.post-state-note) {
  font-weight: 650;
}
.incoming-requests :deep(.post-state-note--paused) {
  color: #8a5a00;
}
.incoming-requests :deep(.post-state-note--archived) {
  color: #6b6478;
}
@media (max-width: 640px) {
  .incoming-requests :deep(.requests-heading) {
    align-items: flex-start;
    flex-direction: column;
  }

  .incoming-requests :deep(.request-search),
  .incoming-requests :deep(.request-post-filter),
  .incoming-requests :deep(.request-post-filter select) {
    width: 100%;
  }

  .incoming-requests :deep(.request-filter-controls) {
    width: 100%;
  }

  .incoming-requests :deep(.request-post-filter select) {
    min-width: 125px;
  }

}
</style>
