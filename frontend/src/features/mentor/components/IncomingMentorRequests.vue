<script setup lang="ts">
import { computed, ref } from 'vue'
import { Inbox } from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import { useToast } from '@/composables/useToast'
import { getMentorApiError } from '../utils/apiErrorMessage'
import {
  useIncomingMentorRequests,
  useRespondToMentorRequest,
} from '../queries/useIncomingMentorRequests'

const toast = useToast()
const requestsQuery = useIncomingMentorRequests()
const respondMutation = useRespondToMentorRequest()
const requests = computed(() => requestsQuery.data.value?.data ?? [])
const pendingRequests = computed(() => requests.value.filter((request) => request.status === 'pending'))
const lastError = ref('')

function respond(matchId: number, decision: 'accept' | 'reject'): void {
  if (respondMutation.isPending.value) return
  lastError.value = ''
  // The mutation's own success/error feedback lives in the query hooks' caller;
  // showing a toast here keeps the message next to the button that was used.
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
    <header>
      <div>
        <h2 id="incoming-requests-title">Incoming Requests</h2>
        <p>Requests learners sent to your mentor posts.</p>
      </div>
    </header>

    <div v-if="requestsQuery.isPending.value" role="status">Loading incoming requests...</div>
    <div v-else-if="requestsQuery.isError.value" class="request-error" role="alert">
      Could not load incoming requests.
      <BaseButton variant="outline" size="sm" @click="requestsQuery.refetch()">Try again</BaseButton>
    </div>
    <p v-if="lastError" class="request-error" role="alert">{{ lastError }}</p>
    <BaseEmptyState
      v-else-if="pendingRequests.length === 0"
      title="No pending requests"
      description="New learner requests for your mentor posts will appear here."
    >
      <template #icon><Inbox :size="36" /></template>
    </BaseEmptyState>
    <ul v-else class="request-list">
      <li v-for="request in pendingRequests" :key="request.id">
        <div class="request-copy">
          <strong>{{ request.peer_learning_request?.title ?? 'Learning request' }}</strong>
          <p>
            {{ request.peer_learning_request?.learner?.name ?? 'Learner' }}
            <span v-if="request.peer_learning_request?.topic_title">
              · {{ request.peer_learning_request.topic_title }}
            </span>
          </p>
          <p>For mentor post: {{ request.mentor_post?.title ?? 'Mentor post' }}</p>
          <p v-if="request.message">{{ request.message }}</p>
        </div>
        <div class="request-actions">
          <BaseButton
            :disabled="respondMutation.isPending.value"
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
.incoming-requests { display: grid; gap: 14px; }
.incoming-requests h2 { margin: 0; font-size: 19px; }
.incoming-requests header p { margin: 4px 0 0; color: var(--muted); font-size: 13px; }
.request-list { display: grid; gap: 12px; margin: 0; padding: 0; list-style: none; }
.request-list li { display: flex; justify-content: space-between; gap: 16px; padding: 14px; border: 1px solid var(--border); border-radius: 12px; }
.request-copy p { margin: 6px 0 0; color: var(--muted); }
.request-actions { display: flex; align-items: flex-start; gap: 8px; }
.request-error { display: flex; align-items: center; gap: 10px; color: #b4233a; }
@media (max-width: 640px) {
  .request-list li, .request-actions { flex-direction: column; }
}
</style>
