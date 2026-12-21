<script setup lang="ts">
import { computed, ref } from 'vue'
import { CalendarDays, Clock3, FileText, UserRound, UsersRound, Video } from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import { formatTime12Hour } from '@/utils/time'
import type {
  LearningNeedFeedItem,
  PeerLearningRequest,
} from '../interfaces/peerLearningRequest.interface'

type LearningNeedCardRequest = Omit<PeerLearningRequest, 'matches_count'> & {
  matches_count?: number
  learner?: LearningNeedFeedItem['learner']
}

const props = withDefaults(defineProps<{
  request: LearningNeedCardRequest
  showLearnerProfile?: boolean
  showStatus?: boolean
}>(), {
  showLearnerProfile: true,
  showStatus: true,
})

const emit = defineEmits<{
  view: []
}>()

const avatarFailed = ref(false)
const learner = computed(() => props.showLearnerProfile ? props.request.learner ?? null : null)

function formatDate(value: string): string {
  const [year, month, day] = value.slice(0, 10).split('-')
  return `${month}/${day}/${year}`
}

function formatMode(mode: LearningNeedFeedItem['preferred_mode']): string {
  if (mode === 'online') return 'Online'
  if (mode === 'in_person') return 'In person'
  return 'Either'
}

function formatLearnerAcademicInformation(): string {
  const information = learner.value?.academic_information

  if (!information) return 'Academic information unavailable'

  return [information.year_level, information.semester, information.major_code]
    .filter((value): value is string => Boolean(value))
    .join(' · ') || 'Academic information unavailable'
}
</script>

<template>
  <li class="feed-card">
    <header class="feed-card-top">
      <span class="topic-chip">
        {{ request.topic_title || request.custom_topic?.title || 'Peer learning topic' }}
      </span>
      <span
        v-if="showStatus"
        class="request-status"
        :class="`request-status--${request.status}`"
      >{{ request.status }}</span>
    </header>

    <div class="feed-card-copy">
      <h2>{{ request.title }}</h2>
      <p>{{ request.description || 'No description provided.' }}</p>
    </div>

    <div v-if="learner" class="feed-learner">
      <img
        v-if="learner.avatar_url && !avatarFailed"
        :src="learner.avatar_url"
        :alt="`${learner.name}'s profile photo`"
        class="feed-learner__avatar"
        @error="avatarFailed = true"
      />
      <span v-else class="feed-learner__avatar feed-learner__avatar--empty" aria-hidden="true">
        <UserRound :size="18" />
      </span>
      <div class="feed-learner__copy">
        <strong>{{ learner.name }}</strong>
        <span>{{ formatLearnerAcademicInformation() }}</span>
      </div>
    </div>

    <div class="feed-card-meta">
      <div class="feed-meta-item">
        <template v-if="request.preferred_mode === 'online'">
          <Video :size="16" class="feed-meta-icon" aria-hidden="true" />
        </template>
        <template v-else>
          <UsersRound :size="16" class="feed-meta-icon" aria-hidden="true" />
        </template>
        <strong>{{ formatMode(request.preferred_mode) }}</strong>
      </div>

      <div class="feed-meta-item">
        <CalendarDays :size="16" class="feed-meta-icon" aria-hidden="true" />
        <div class="feed-meta-values">
          <strong v-if="request.preferred_start_date && request.preferred_end_date">
            From: {{ formatDate(request.preferred_start_date) }}
          </strong>
          <strong v-if="request.preferred_start_date && request.preferred_end_date">
            To: {{ formatDate(request.preferred_end_date) }}
          </strong>
          <strong v-else-if="request.preferred_start_date">
            Date: {{ formatDate(request.preferred_start_date) }}
          </strong>
          <strong v-else-if="request.preferred_end_date">
            Date: {{ formatDate(request.preferred_end_date) }}
          </strong>
          <strong v-else class="feed-meta-empty">No preferred date</strong>
        </div>
      </div>

      <div class="feed-meta-item">
        <Clock3 :size="16" class="feed-meta-icon" aria-hidden="true" />
        <div class="feed-meta-values">
          <strong v-if="request.preferred_start_time && request.preferred_end_time">
            From: {{ formatTime12Hour(request.preferred_start_time) }}
          </strong>
          <strong v-if="request.preferred_start_time && request.preferred_end_time">
            To: {{ formatTime12Hour(request.preferred_end_time) }}
          </strong>
          <strong v-else-if="request.preferred_start_time">
            Time: {{ formatTime12Hour(request.preferred_start_time) }}
          </strong>
          <strong v-else-if="request.preferred_end_time">
            Time: {{ formatTime12Hour(request.preferred_end_time) }}
          </strong>
          <strong v-else class="feed-meta-empty">No preferred time</strong>
        </div>
      </div>

    </div>

    <p class="feed-notes">
      {{ request.preferred_availability || 'No additional notes.' }}
    </p>

    <footer class="feed-card-actions">
      <slot name="actions">
        <BaseButton variant="ghost" size="sm" @click="emit('view')">
          <FileText :size="15" aria-hidden="true" />
          View
        </BaseButton>
      </slot>
    </footer>
  </li>
</template>

<style scoped>
.feed-card {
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

.feed-card-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  min-width: 0;
}

.topic-chip {
  min-width: 0;
  max-width: 100%;
  padding: 5px 10px;
  overflow-wrap: anywhere;
  border-radius: 999px;
  background: #f1eaff;
  color: #6335c5;
  font-size: 11px;
  font-weight: 750;
  white-space: normal;
}

.request-status {
  flex: none;
  padding: 4px 9px;
  border-radius: 999px;
  background: #e9f7f1;
  color: #197b5d;
  font-size: 11px;
  font-weight: 750;
  text-transform: capitalize;
}

.request-status--closed {
  background: #fff1f3;
  color: #b43a52;
}

.request-status--cancelled {
  background: #f3f1f7;
  color: #6b6580;
}

.request-status--open {
  background: #e9f7f1;
  color: #197b5d;
}

.request-status--matched {
  background: #e7f0ff;
  color: #1f5fbf;
}

.feed-card-copy {
  min-width: 0;
  overflow-wrap: anywhere;
}

.feed-card-copy h2 {
  margin: 0;
  color: var(--text);
  font-size: 14px;
  line-height: 1.4;
  overflow-wrap: anywhere;
}

.feed-card-copy p {
  display: -webkit-box;
  overflow: hidden;
  margin: 6px 0 0;
  color: var(--muted);
  font-size: 13px;
  line-height: 1.55;
  overflow-wrap: anywhere;
  white-space: pre-wrap;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 3;
  line-clamp: 3;
}

.feed-learner {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
}

.feed-learner__avatar {
  display: grid;
  width: 36px;
  height: 36px;
  flex: 0 0 36px;
  place-items: center;
  border-radius: 50%;
  object-fit: cover;
}

.feed-learner__avatar--empty {
  background: #f3edff;
  color: #6335c5;
}

.feed-learner__copy {
  display: grid;
  min-width: 0;
  gap: 2px;
}

.feed-learner__copy strong {
  overflow: hidden;
  font-size: 12px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.feed-learner__copy span {
  overflow: hidden;
  color: var(--muted);
  font-size: 11px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.feed-card-meta {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  align-items: start;
  gap: 10px 8px;
  width: 100%;
  min-width: 0;
  margin-top: auto;
  padding-top: 12px;
  border-top: 1px solid #f0ecfa;
  color: #716b88;
}

.feed-meta-item {
  display: flex;
  min-width: 0;
  flex-direction: column;
  align-items: center;
  gap: 5px;
  text-align: center;
}

.feed-meta-icon {
  flex: none;
  color: #7545ce;
}

.feed-meta-item strong {
  max-width: 100%;
  overflow: hidden;
  color: #37304c;
  font-size: 11px;
  font-weight: 750;
  line-height: 1.4;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.feed-meta-values {
  display: grid;
  grid-template-rows: repeat(2, 1.4em);
  justify-items: center;
  gap: 3px;
  min-width: 0;
  max-width: 100%;
}

.feed-meta-item strong.feed-meta-empty {
  color: #817998;
  font-size: 10px;
  font-weight: 600;
}

.feed-notes {
  display: -webkit-box;
  flex: 0 0 36px;
  height: 36px;
  margin: 0;
  overflow: hidden;
  color: #716b88;
  font-size: 12px;
  line-height: 1.5;
  overflow-wrap: anywhere;
  white-space: pre-wrap;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}

.feed-card-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  margin-top: auto;
  padding-top: 11px;
  border-top: 1px solid #f0ecfa;
}

@media (max-width: 420px) {
  .feed-card-meta {
    grid-template-columns: minmax(0, 1fr);
  }

}
</style>
