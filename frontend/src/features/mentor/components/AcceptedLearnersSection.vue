<template>
  <BaseCard as="section" padded class="panel" aria-labelledby="accepted-learners-heading">
    <div class="panel-heading">
      <span class="heading-icon" aria-hidden="true">
        <UserRoundCheck :size="20" />
      </span>
      <div>
        <h2 id="accepted-learners-heading">Accepted Learners</h2>
        <p>Learners waiting for you to propose a session.</p>
      </div>
      <span v-if="matches.length" class="total-count">{{ matches.length }} waiting</span>
    </div>

    <BaseEmptyState
      v-if="loading"
      title="Loading accepted learners..."
      description="Accepted learners will appear here shortly."
    />

    <div v-else-if="error" class="error-state" role="alert">
      <strong>Accepted learners could not be loaded.</strong>
      <p>{{ loadErrorMessage }}</p>
      <BaseButton variant="outline" size="sm" @click="refetch">
        <RotateCcw :size="15" aria-hidden="true" />
        Try again
      </BaseButton>
    </div>

    <BaseEmptyState
      v-else-if="!matches.length"
      title="No learners awaiting a session"
      description="When a learner accepts one of your posts, schedule their session from here."
    >
      <template #icon><UserRoundCheck :size="38" /></template>
    </BaseEmptyState>

    <ul v-else class="learner-list">
      <li v-for="match in matches" :key="match.id" class="learner-row">
        <div class="learner-copy">
          <strong>{{ match.peer_learning_request?.learner?.name ?? 'Learner' }}</strong>
          <p>
            For mentor post: {{ match.mentor_post?.title ?? 'Mentor post' }}
            <span v-if="match.peer_learning_request?.topic_title">
              · {{ match.peer_learning_request.topic_title }}
            </span>
          </p>
          <p v-if="match.message" class="learner-message">
            “{{ match.message }}”
          </p>
        </div>
        <div class="learner-actions">
          <BaseButton
            size="sm"
            :disabled="match.mentor_post_id === null"
            @click="emit('schedule', match.mentor_post_id as number)"
          >
            <CalendarPlus :size="15" aria-hidden="true" />
            Schedule Session
          </BaseButton>
        </div>
      </li>
    </ul>
  </BaseCard>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import {
  CalendarPlus,
  RotateCcw,
  UserRoundCheck,
} from '@lucide/vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import { useMentorAcceptedMatches } from '../../peer-learning/queries/useMentoringBooking'
import { getPeerLearningApiErrorMessage } from '../../peer-learning/utils/apiErrorMessage'

const emit = defineEmits<{ (e: 'schedule', mentorPostId: number): void }>()

const query = useMentorAcceptedMatches()

const matches = computed(() => query.data.value ?? [])
const loading = computed(() => query.isPending.value)
const error = computed(() => query.isError.value)

const loadErrorMessage = computed(() =>
  getPeerLearningApiErrorMessage(query.error.value, 'load accepted learners'),
)

function refetch() {
  void query.refetch()
}
</script>

<style scoped>
.panel {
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

.error-state {
  color: var(--danger);
}

.error-state p {
  margin: 5px 0 10px;
}

.learner-list {
  display: grid;
  gap: 12px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.learner-row {
  display: flex;
  justify-content: space-between;
  gap: 16px;
  padding: 14px;
  border: 1px solid var(--border);
  border-radius: 12px;
}

.learner-copy strong {
  font-size: 14px;
}

.learner-copy p {
  margin: 6px 0 0;
  color: var(--muted);
  font-size: 12px;
}

.learner-copy .learner-message {
  color: var(--text);
  font-style: italic;
}

.learner-actions {
  display: flex;
  align-items: flex-start;
  gap: 8px;
}

@media (max-width: 640px) {
  .learner-row,
  .learner-actions {
    flex-direction: column;
  }
}
</style>