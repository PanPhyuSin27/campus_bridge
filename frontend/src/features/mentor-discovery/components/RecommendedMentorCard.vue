<script setup lang="ts">
import { computed } from 'vue'
import { Eye, Layers, Sparkles, UsersRound } from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import {
  RECOMMENDATION_REASON_LABELS,
  type RecommendedMentor,
  type RecommendationPost,
} from '../interfaces/mentorRecommendations.interface'
import { initials, teachingModeLabel } from '../utils/format'

const props = defineProps<{
  recommendation: RecommendedMentor
}>()

const emit = defineEmits<{
  view: [mentorProfileId: number]
}>()

const mentorName = computed(
  () => props.recommendation.mentor.name || 'CampusBridge mentor',
)

/** Deduplicated topics across every compatible post. */
const topics = computed(() => {
  const seen = new Map<string, string>()

  for (const post of props.recommendation.compatible_posts) {
    for (const topic of post.topics) {
      if (topic.title) seen.set(`${topic.type}-${topic.id}`, topic.title)
    }
  }

  return Array.from(seen.values())
})

const reasons = computed(() =>
  props.recommendation.reasons
    .map((reason) => RECOMMENDATION_REASON_LABELS[reason])
    .filter((label): label is string => Boolean(label)),
)

const postCount = computed(() => props.recommendation.compatible_posts_count)

function capacityLabel(post: RecommendationPost): string {
  return `${post.occupied_participants_count} / ${post.max_participants} learners`
}
</script>

<template>
  <article class="rec-card">
    <header class="rec-card__header">
      <span class="rec-avatar" aria-hidden="true">{{ initials(mentorName) }}</span>

      <div class="rec-heading">
        <h3>{{ mentorName }}</h3>
        <p>
          <Layers :size="13" aria-hidden="true" />
          {{ postCount }} compatible post{{ postCount === 1 ? '' : 's' }}
        </p>
      </div>
    </header>

    <ul v-if="reasons.length" class="rec-reasons" aria-label="Why this mentor">
      <li v-for="reason in reasons" :key="reason">
        <Sparkles :size="12" aria-hidden="true" />
        {{ reason }}
      </li>
    </ul>

    <div v-if="topics.length" class="rec-topics" aria-label="Matching topics">
      <span v-for="topic in topics" :key="topic" class="rec-topic-chip">
        {{ topic }}
      </span>
    </div>

    <ul class="rec-posts">
      <li v-for="post in recommendation.compatible_posts" :key="post.id">
        <div class="rec-post__main">
          <strong>{{ post.title }}</strong>
          <span>{{ teachingModeLabel(post.teaching_mode) }}</span>
        </div>
        <span
          class="rec-post__capacity"
          :class="{ 'rec-post__capacity--full': post.is_full }"
        >
          <UsersRound :size="12" aria-hidden="true" />
          {{ capacityLabel(post) }}
        </span>
      </li>
    </ul>

    <footer class="rec-card__actions">
      <BaseButton
        variant="ghost"
        size="sm"
        @click="emit('view', recommendation.mentor.mentor_profile_id)"
      >
        <Eye :size="15" aria-hidden="true" />
        View Profile
      </BaseButton>
    </footer>
  </article>
</template>

<style scoped>
.rec-card {
  display: flex;
  min-width: 0;
  height: 100%;
  flex-direction: column;
  gap: 12px;
  padding: 18px;
  border: 1px solid #e9e3f7;
  border-radius: 15px;
  background: linear-gradient(160deg, #fff, #fcfaff);
  box-shadow: 0 7px 20px #2617480a;
}

.rec-card__header {
  display: flex;
  align-items: center;
  gap: 12px;
  min-width: 0;
}

.rec-avatar {
  display: grid;
  width: 46px;
  height: 46px;
  flex: none;
  place-items: center;
  border: 1px solid #dfd5f8;
  border-radius: 15px;
  background: #f1eaff;
  color: #6335c5;
  font-size: 15px;
  font-weight: 800;
}

.rec-heading {
  min-width: 0;
}

.rec-heading h3 {
  margin: 0;
  color: var(--text);
  font-size: 16px;
  line-height: 1.35;
  overflow-wrap: anywhere;
}

.rec-heading p {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  margin: 4px 0 0;
  color: var(--muted);
  font-size: 12px;
  font-weight: 650;
}

.rec-reasons {
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.rec-reasons li {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 4px 8px;
  border-radius: 999px;
  background: #eef8f3;
  color: #12765a;
  font-size: 10.5px;
  font-weight: 750;
}

.rec-topics {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.rec-topic-chip {
  max-width: 100%;
  padding: 5px 9px;
  overflow-wrap: anywhere;
  border-radius: 999px;
  background: #f1eaff;
  color: #6335c5;
  font-size: 11px;
  font-weight: 750;
}

.rec-posts {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.rec-posts li {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 8px 10px;
  border: 1px solid #f0ecfa;
  border-radius: 9px;
  background: #fbfaff;
}

.rec-post__main {
  display: grid;
  min-width: 0;
  gap: 2px;
}

.rec-post__main strong {
  font-size: 12px;
  overflow-wrap: anywhere;
}

.rec-post__main span {
  color: #817998;
  font-size: 10.5px;
}

.rec-post__capacity {
  display: inline-flex;
  flex: none;
  align-items: center;
  gap: 4px;
  color: #17664f;
  font-size: 10.5px;
  font-weight: 750;
}

.rec-post__capacity--full {
  color: #a72b43;
}

.rec-card__actions {
  display: flex;
  justify-content: flex-end;
  margin-top: auto;
  padding-top: 10px;
  border-top: 1px solid #f0ecfa;
}
</style>
