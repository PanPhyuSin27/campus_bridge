<script setup lang="ts">
import { computed, ref } from 'vue'
import { BookOpen, CalendarDays, Clock3, Eye, UsersRound, Video } from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import type { MentorSummary } from '../interfaces/mentorDiscovery.interface'
import {
  academicSummaryLabel,
  initials,
  teachingModesLabel,
} from '../utils/format'

const props = defineProps<{
  mentor: MentorSummary
}>()

const emit = defineEmits<{
  view: [mentor: MentorSummary]
}>()

const avatarFailed = ref(false)

const academicLabel = computed(() =>
  academicSummaryLabel(props.mentor.academic_summary),
)
const modesLabel = computed(() => teachingModesLabel(props.mentor.teaching_modes))
const visibleTopics = computed(() => props.mentor.topics.slice(0, 5))
const remainingTopicCount = computed(() =>
  Math.max(0, props.mentor.topics.length - visibleTopics.value.length),
)
const postCountLabel = computed(
  () =>
    `${props.mentor.published_posts_count} published post${
      props.mentor.published_posts_count === 1 ? '' : 's'
    }`,
)

function formatAvailabilityDate(value: string | null | undefined): string {
  if (!value) return 'No availability'

  const [year, month, day] = value.slice(0, 10).split('-')
  if (!year || !month || !day) return value

  return `${day}/${month}/${year}`
}
</script>

<template>
  <article class="mentor-card">
    <header class="mentor-card__header">
      <span class="mentor-avatar" aria-hidden="true">
        <img
          v-if="mentor.avatar_url && !avatarFailed"
          :src="mentor.avatar_url"
          alt=""
          @error="avatarFailed = true"
        />
        <span v-else>{{ initials(mentor.name) }}</span>
      </span>

      <div class="mentor-heading">
        <h2>{{ mentor.name || 'CampusBridge mentor' }}</h2>
        <p>{{ academicLabel }}</p>
      </div>
    </header>

    <p class="mentor-introduction">
      {{ mentor.introduction || 'This mentor has not added an introduction yet.' }}
    </p>

    <p v-if="mentor.experience" class="mentor-experience">
      <span>Experience</span>
      {{ mentor.experience }}
    </p>

    <div v-if="mentor.topics.length" class="mentor-topics" aria-label="Teaching topics">
      <span
      v-for="topic in visibleTopics"
        :key="`${topic.type}-${topic.id}`"
        class="topic-chip"
        :class="`topic-chip--${topic.type}`"
      >
        {{ topic.title }}
      </span>
      <span v-if="remainingTopicCount" class="topic-chip topic-chip--more">
        +{{ remainingTopicCount }} more
      </span>
    </div>
    <p v-else class="mentor-topics-empty">No topics listed yet.</p>

    <div class="mentor-meta">
      <div class="mentor-meta__item">
        <span class="mentor-meta__mode-icons" aria-hidden="true">
          <Video v-if="mentor.teaching_modes.includes('online')" :size="16" />
          <UsersRound v-if="mentor.teaching_modes.includes('in_person')" :size="16" />
        </span>
        <strong>{{ modesLabel }}</strong>
      </div>
      <div class="mentor-meta__item">
        <CalendarDays :size="16" class="mentor-meta__icon" aria-hidden="true" />
        <div class="mentor-meta__values">
          <strong
            v-if="mentor.next_available_at?.start_date && mentor.next_available_at.end_date"
          >
            From: {{ formatAvailabilityDate(mentor.next_available_at.start_date) }}
          </strong>
          <strong
            v-if="mentor.next_available_at?.start_date && mentor.next_available_at.end_date"
          >
            To: {{ formatAvailabilityDate(mentor.next_available_at.end_date) }}
          </strong>
          <strong v-else-if="mentor.next_available_at?.start_date">
            {{ formatAvailabilityDate(mentor.next_available_at.start_date) }}
          </strong>
          <strong v-else class="mentor-meta__empty">No availability</strong>
        </div>
      </div>
      <div class="mentor-meta__item">
        <Clock3 :size="16" class="mentor-meta__icon" aria-hidden="true" />
        <div class="mentor-meta__values">
          <strong
            v-if="mentor.next_available_at?.start_time && mentor.next_available_at.end_time"
          >
            From: {{ mentor.next_available_at.start_time.slice(0, 5) }}
          </strong>
          <strong
            v-if="mentor.next_available_at?.start_time && mentor.next_available_at.end_time"
          >
            To: {{ mentor.next_available_at.end_time.slice(0, 5) }}
          </strong>
          <strong v-else-if="mentor.next_available_at?.start_time">
            {{ mentor.next_available_at.start_time.slice(0, 5) }}
          </strong>
          <strong v-else class="mentor-meta__empty">No time</strong>
        </div>
      </div>
    </div>

    <footer class="mentor-card__actions">
      <span class="mentor-post-count">
        <BookOpen :size="15" aria-hidden="true" />
        {{ postCountLabel }}
      </span>
      <BaseButton size="sm" @click="emit('view', mentor)">
        <Eye :size="15" aria-hidden="true" />
        View Profile
      </BaseButton>
    </footer>
  </article>
</template>

<style scoped>
.mentor-card {
  display: flex;
  min-width: 0;
  height: 100%;
  flex-direction: column;
  gap: 13px;
  padding: 18px;
  border: 1px solid #e9e3f7;
  border-radius: 15px;
  background: linear-gradient(160deg, #fff, #fcfaff);
  box-shadow: 0 7px 20px #2617480a;
}

.mentor-card:hover {
  transform: translateY(-2px);
  border-color: #cfc4e7;
  box-shadow: 0 5px 14px rgb(25 20 45 / 8%);
}

.mentor-card.selected {
  border-color: var(--purple);
  box-shadow: 0 0 0 2px rgb(114 70 219 / 12%);
}

.mentor-card__header {
  display: flex;
  align-items: center;
  gap: 12px;
  min-width: 0;
}

.mentor-avatar {
  display: grid;
  width: 52px;
  height: 52px;
  flex: none;
  overflow: hidden;
  place-items: center;
  border: 1px solid #dfd5f8;
  border-radius: 16px;
  background: #f1eaff;
  color: #6335c5;
  font-size: 16px;
  font-weight: 800;
}

.mentor-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.mentor-heading {
  min-width: 0;
}

.mentor-heading h2 {
  margin: 0;
  color: var(--text);
  font-size: 17px;
  line-height: 1.35;
  overflow-wrap: anywhere;
}

.mentor-heading p {
  margin: 4px 0 0;
  color: var(--muted);
  font-size: 12px;
  font-weight: 650;
  overflow-wrap: anywhere;
}

.mentor-introduction {
  margin: 0;
  color: var(--muted);
  font-size: 13px;
  line-height: 1.55;
  overflow-wrap: anywhere;
  white-space: pre-wrap;
}

.mentor-experience {
  margin: 0;
  color: #655d7e;
  font-size: 12px;
  line-height: 1.5;
  overflow-wrap: anywhere;
  white-space: pre-wrap;
}

.mentor-experience span {
  margin-right: 5px;
  color: #817998;
  font-size: 10px;
  font-weight: 800;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

.mentor-topics {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.topic-chip {
  max-width: 100%;
  padding: 5px 9px;
  overflow-wrap: anywhere;
  border-radius: 999px;
  background: #f1eaff;
  color: #6335c5;
  font-size: 11px;
  font-weight: 750;
  white-space: normal;
}

.topic-chip--official {
  background: #e8f7f2;
  color: #12765a;
}

.topic-chip--more {
  border: 1px solid #e9e3f7;
  background: #faf8ff;
  color: #716b88;
}

.mentor-topics-empty {
  margin: 0;
  color: #817998;
  font-size: 12px;
}

.mentor-meta {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  align-items: start;
  gap: 8px;
  margin-top: auto;
  padding-top: 12px;
  border-top: 1px solid #f0ecfa;
  color: #716b88;
  font-size: 11px;
}

.mentor-meta__item {
  display: flex;
  min-width: 0;
  flex-direction: column;
  align-items: center;
  gap: 5px;
  text-align: center;
}

.mentor-meta__item strong {
  max-width: 100%;
  overflow: hidden;
  color: #37304c;
  font-size: 11px;
  font-weight: 750;
  line-height: 1.4;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.mentor-meta__mode-icons {
  display: flex;
  min-height: 16px;
  align-items: center;
  justify-content: center;
  gap: 5px;
  color: #7545ce;
}

.mentor-meta__values {
  display: grid;
  grid-template-rows: repeat(2, 1.4em);
  justify-items: center;
  gap: 3px;
  min-width: 0;
  max-width: 100%;
}

.mentor-meta__icon {
  flex: none;
  color: #7545ce;
}

.mentor-meta__item strong.mentor-meta__empty {
  color: #817998;
  font-size: 10px;
  font-weight: 600;
}

.mentor-card__actions {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

.mentor-post-count {
  display: inline-flex;
  min-width: 0;
  align-items: center;
  gap: 6px;
  color: #716b88;
  font-size: 11px;
}

.mentor-post-count svg {
  flex: none;
  color: #7545ce;
}
</style>
