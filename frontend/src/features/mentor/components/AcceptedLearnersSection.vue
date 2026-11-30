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
      <div v-if="matches.length" class="heading-controls">
        <label class="sr-only" for="accepted-learner-post-filter">Filter learners by mentor post</label>
        <select id="accepted-learner-post-filter" v-model="selectedPostId">
          <option value="all">All mentor posts ({{ matches.length }})</option>
          <option v-for="post in postOptions" :key="post.id" :value="String(post.id)">
            {{ post.title }} ({{ post.count }} waiting)
          </option>
        </select>
        <span class="total-count" aria-live="polite">{{ visibleMatches.length }} waiting</span>
      </div>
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

    <template v-else>
      <ul v-if="visibleMatches.length" class="learner-list">
        <li v-for="match in visibleMatches" :key="match.id" class="learner-row">
          <div class="learner-copy">
            <strong>{{ match.peer_learning_request?.learner?.name ?? 'Learner' }}</strong>
            <p>
              For mentor post: {{ match.mentor_post?.title ?? 'Mentor post' }}
              <span v-if="match.peer_learning_request?.topic_title">
                &middot; {{ match.peer_learning_request.topic_title }}
              </span>
            </p>
            <p v-if="match.message" class="learner-message">&ldquo;{{ match.message }}&rdquo;</p>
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
      <BaseEmptyState
        v-else
        title="No learners for this post"
        description="Choose another mentor post to see learners waiting for a session."
      />
    </template>
  </BaseCard>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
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
import type { AvailableMatch } from '../../peer-learning/interfaces/mentoringBooking.interface'

const emit = defineEmits<{ (e: 'schedule', mentorPostId: number): void }>()
const props = defineProps<{ matches: AvailableMatch[] }>()

const query = useMentorAcceptedMatches()
const selectedPostId = ref('all')

const matches = computed(() => props.matches)
const postOptions = computed(() => {
  const counts = new Map<number, { id: number; title: string; count: number }>()

  for (const match of matches.value) {
    if (match.mentor_post_id === null) continue

    const option = counts.get(match.mentor_post_id) ?? {
      id: match.mentor_post_id,
      title: match.mentor_post?.title ?? 'Mentor post',
      count: 0,
    }
    option.count += 1
    counts.set(option.id, option)
  }

  return [...counts.values()].sort((first, second) => first.title.localeCompare(second.title))
})
const visibleMatches = computed(() => selectedPostId.value === 'all'
  ? matches.value
  : matches.value.filter((match) => match.mentor_post_id === Number(selectedPostId.value)))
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
  flex-wrap: wrap;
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

.heading-controls {
  display: flex;
  min-width: 0;
  align-items: center;
  justify-content: flex-end;
  gap: 10px;
  margin-left: auto;
}

.heading-controls select {
  width: min(320px, 38vw);
  min-width: 190px;
  min-height: 40px;
  padding: 7px 34px 7px 11px;
  border: 1px solid #d7cdeb;
  border-radius: 8px;
  background: #fff;
  color: var(--text);
  font: inherit;
  font-size: 12px;
  cursor: pointer;
}

.heading-controls select:focus-visible {
  border-color: var(--purple);
  outline: 3px solid rgb(108 45 234 / 14%);
}

.total-count {
  flex: none;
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
  border: 1px solid var(--line);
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
  .heading-controls {
    width: 100%;
    margin-left: 51px;
  }

  .heading-controls select {
    width: 100%;
    min-width: 0;
  }

  .learner-row,
  .learner-actions {
    flex-direction: column;
  }
}

@media (max-width: 420px) {
  .heading-controls {
    align-items: stretch;
    flex-direction: column;
    margin-left: 0;
  }

  .total-count {
    align-self: flex-start;
  }
}
</style>
