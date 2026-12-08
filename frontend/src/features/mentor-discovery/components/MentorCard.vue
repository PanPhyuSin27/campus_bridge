<script setup lang="ts">
import { computed, ref } from 'vue'
import { BookOpen, CalendarDays, Eye, Laptop } from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import type { MentorSummary } from '../interfaces/mentorDiscovery.interface'
import {
  academicSummaryLabel,
  formatNextAvailability,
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
const availabilityLabel = computed(() =>
  formatNextAvailability(props.mentor.next_available_at),
)
const postCountLabel = computed(
  () =>
    `${props.mentor.published_posts_count} published post${
      props.mentor.published_posts_count === 1 ? '' : 's'
    }`,
)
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
        v-for="topic in mentor.topics"
        :key="`${topic.type}-${topic.id}`"
        class="topic-chip"
        :class="`topic-chip--${topic.type}`"
      >
        {{ topic.title }}
      </span>
    </div>
    <p v-else class="mentor-topics-empty">No topics listed yet.</p>

    <div class="mentor-meta">
      <span>
        <BookOpen :size="15" aria-hidden="true" />
        {{ postCountLabel }}
      </span>
      <span>
        <Laptop :size="15" aria-hidden="true" />
        {{ modesLabel }}
      </span>
      <span>
        <CalendarDays :size="15" aria-hidden="true" />
        {{ availabilityLabel }}
      </span>
    </div>

    <footer class="mentor-card__actions">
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

.mentor-topics-empty {
  margin: 0;
  color: #817998;
  font-size: 12px;
}

.mentor-meta {
  display: flex;
  flex-wrap: wrap;
  gap: 7px 13px;
  margin-top: auto;
  padding-top: 12px;
  border-top: 1px solid #f0ecfa;
  color: #716b88;
  font-size: 11px;
}

.mentor-meta span {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  overflow-wrap: anywhere;
}

.mentor-card__actions {
  display: flex;
  justify-content: flex-end;
}
</style>
