<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { Inbox, Search } from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import ClearFiltersButton from '@/components/ui/ClearFiltersButton.vue'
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

watch(
  [focusedMatchId, pendingRequests],
  async ([matchId, requests]) => {
    if (
      matchId === null
      || matchId === lastScrolledMatchId
      || !requests.some((request) => request.id === matchId)
    ) {
      return
    }

    lastScrolledMatchId = matchId
    await nextTick()
    document
      .getElementById(`incoming-request-${matchId}`)
      ?.scrollIntoView({ behavior: 'smooth', block: 'center' })
  },
  { immediate: true },
)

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

const visibleRequests = computed(() => {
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
      <div>
        <h2 id="incoming-requests-title">
          Incoming Requests
          <span v-if="pendingRequests.length" class="heading-count">{{ pendingRequests.length }}</span>
        </h2>
        <p>Requests learners sent to your mentor posts.</p>
      </div>
      <span v-if="pendingRequests.length" class="request-total">
        {{ visibleRequests.length }} of {{ pendingRequests.length }} to review
      </span>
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
      v-else-if="visibleRequests.length === 0"
      title="No matching requests"
      description="Try another learner, topic, or mentor post, or clear the filters."
    >
      <template #icon><Inbox :size="36" /></template>
    </BaseEmptyState>
    <ul v-else class="request-list">
      <li
        v-for="request in visibleRequests"
        :id="`incoming-request-${request.id}`"
        :key="request.id"
        :class="{ 'request-list-item--focused': request.id === focusedMatchId }"
      >
        <div class="request-copy">
          <strong>{{ request.peer_learning_request?.title ?? 'Learning request' }}</strong>
          <p>
            {{ request.peer_learning_request?.learner?.name ?? 'Learner' }}
            <span v-if="request.peer_learning_request?.topic_title">
              &middot; {{ request.peer_learning_request.topic_title }}
            </span>
          </p>
          <p>For mentor post: {{ request.mentor_post?.title ?? 'Mentor post' }}</p>
          <p v-if="request.message">{{ request.message }}</p>
          <p v-if="request.requires_confirmation" class="awaiting-confirmation">
            Awaiting Learner Confirmation
          </p>
          <p
            v-else-if="request.mentor_post?.status === 'paused'"
            class="post-state-note post-state-note--paused"
          >
            This post is paused. Resume it before accepting this learner. You can still reject the request.
          </p>
          <p
            v-else-if="request.mentor_post?.status === 'archived'"
            class="post-state-note post-state-note--archived"
          >
            This post is archived and can no longer accept learners. You can still reject the request.
          </p>
        </div>
        <div class="request-actions">
          <BaseButton
            :disabled="respondMutation.isPending.value || !canAccept(request)"
            :title="acceptBlocker(request) ?? undefined"
            @click="respond(request.id, 'accept')"
          >
            {{ respondMutation.isPending.value ? 'Accepting...' : 'Accept' }}
          </BaseButton>
          <BaseButton
            variant="outline"
            :disabled="respondMutation.isPending.value"
            @click="respond(request.id, 'reject')"
          >
            Reject
          </BaseButton>
        </div>
      </li>
    </ul>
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

.incoming-requests :deep(.heading-count),
.incoming-requests :deep(.request-total) {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 4px 9px;
  border-radius: 999px;
  background: #f3edff;
  color: #6335c5;
  font-size: 11px;
  font-weight: 750;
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
  width: min(340px, 100%);
  min-width: min(220px, 100%);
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
  width: min(300px, 100%);
  min-width: 180px;
  min-height: 38px;
  padding: 6px 28px 6px 10px;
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

.incoming-requests :deep(.request-list) {
  display: grid;
  gap: 12px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.incoming-requests :deep(.request-list li) {
  display: flex;
  justify-content: space-between;
  gap: 16px;
  padding: 14px;
  border: 1px solid var(--line);
  border-radius: 12px;
  transition: border-color 0.2s ease, box-shadow 0.2s ease, background-color 0.2s ease;
}

.incoming-requests :deep(.request-list li.request-list-item--focused) {
  border-color: #8b5cf6;
  background: #faf7ff;
  box-shadow: 0 0 0 3px rgb(139 92 246 / 13%);
}

.incoming-requests :deep(.request-copy) {
  min-width: 0;
  overflow-wrap: anywhere;
}

.incoming-requests :deep(.request-copy p) {
  margin: 6px 0 0;
  color: var(--muted);
}

.incoming-requests :deep(.request-actions) {
  display: flex;
  flex: none;
  align-items: flex-start;
  gap: 8px;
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
    min-width: 0;
  }

  .incoming-requests :deep(.request-list li),
  .incoming-requests :deep(.request-actions) {
    flex-direction: column;
  }
}
</style>
