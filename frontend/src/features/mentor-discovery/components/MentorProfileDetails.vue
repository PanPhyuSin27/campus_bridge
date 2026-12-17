<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import {
  BookOpen,
  CalendarDays,
  FileText,
  GraduationCap,
  Laptop,
  Sparkles,
  UserRound,
} from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import FormDialogHeader from '@/components/ui/FormDialogHeader.vue'
import type { MentorAcademicSummary, PublicMentorPost } from '../interfaces/mentorDiscovery.interface'
import { useMentorProfile, useMentorRecommendations } from '../queries/useMentorDiscovery'
import {
  getMentorDiscoveryApiError,
  isMentorRecommendationNotOpenError,
} from '../utils/apiErrorMessage'
import {
  additionalUpcomingSlotCount,
  firstUpcomingSlot,
  formatAvailabilitySlot,
  moreTimeSlotsLabel,
} from '../utils/availability'
import {
  academicSummaryLabel,
  formatNextAvailability,
  initials,
  teachingModeLabel,
  teachingModesLabel,
} from '../utils/format'

const props = defineProps<{
  mentorId: number | null
  recommendationRequestId: number | null
}>()

const emit = defineEmits<{
  close: []
  viewPost: [postId: number]
}>()

const avatarFailed = ref(false)
const mentorId = computed(() => props.mentorId)

const {
  data: mentor,
  isPending,
  isError,
  error,
  refetch,
} = useMentorProfile(mentorId)

/** When in recommendation context, fetch the ranked compatible posts for this mentor. */
const {
  data: recommendationResult,
  isPending: recommendationsPending,
  error: recommendationsErrorValue,
} = useMentorRecommendations(props.recommendationRequestId)

const recommendationsNotOpen = computed(() =>
  isMentorRecommendationNotOpenError(recommendationsErrorValue.value),
)

const errorMessage = computed(() =>
  getMentorDiscoveryApiError(error.value, 'load this mentor profile'),
)
const academicLabel = computed(() =>
  academicSummaryLabel(mentor.value?.academic_summary ?? null),
)

/** Filter posts to only compatible ones when in recommendation context. */
const displayPosts = computed(() => {
  if (recommendationsNotOpen.value) return []
  if (!props.recommendationRequestId || !recommendationResult.value) {
    return mentor.value?.posts ?? []
  }

  const ranked = recommendationResult.value.data.find(
    (r) => r.mentor.mentor_profile_id === props.mentorId,
  )

  // The mentor appears in the recommendation result but none of their posts
  // are compatible: show nothing rather than unrelated posts.
  return ranked
    ? (mentor.value?.posts ?? []).filter(
        (post) => new Set(ranked.compatible_posts.map((p) => p.id)).has(post.id),
      )
    : []
})

watch(
  () => props.mentorId,
  () => {
    avatarFailed.value = false
  },
)

function academicDetails(
  academic: MentorAcademicSummary | null,
): Array<{ label: string; value: string }> {
  if (!academic) return []

  return [
    { label: 'Academic year', value: academic.academic_year ?? '' },
    { label: 'Year level', value: academic.year_level ?? '' },
    { label: 'Major', value: academic.major ?? '' },
    { label: 'Semester', value: academic.semester ?? '' },
  ].filter((item) => item.value)
}

function postAvailabilityLabel(post: PublicMentorPost): string {
  return formatAvailabilitySlot(firstUpcomingSlot(post.availability_slots) ?? {})
}

function moreSlotsLabel(post: PublicMentorPost): string {
  return moreTimeSlotsLabel(additionalUpcomingSlotCount(post.availability_slots))
}
</script>
<template>
  <section class="profile-details" aria-live="polite">
    <FormDialogHeader
      class="profile-heading"
      eyebrow="MENTOR PROFILE"
      :title="mentor?.name || 'Mentor profile'"
      title-id="mentor-profile-details-title"
      close-label="Close mentor profile"
      @close="emit('close')"
    />

    <div v-if="isPending" class="profile-state" role="status">
      Loading mentor profile...
    </div>

    <div v-else-if="isError" class="profile-error" role="alert">
      <strong>Mentor profile could not be loaded.</strong>
      <p>{{ errorMessage }}</p>
      <BaseButton variant="outline" size="sm" @click="refetch()">
        Try again
      </BaseButton>
    </div>

    <div v-else-if="mentor" class="profile-content">
      <div class="profile-identity">
        <span class="profile-avatar" aria-hidden="true">
          <img
            v-if="mentor.avatar_url && !avatarFailed"
            :src="mentor.avatar_url"
            alt=""
            @error="avatarFailed = true"
          />
          <span v-else>{{ initials(mentor.name) }}</span>
        </span>

        <div class="profile-copy">
          <p class="profile-academic">
            <GraduationCap :size="15" aria-hidden="true" />
            {{ academicLabel }}
          </p>
          <div class="profile-meta">
            <span>
              <BookOpen :size="15" aria-hidden="true" />
              {{ mentor.published_posts_count }} published post{{
                mentor.published_posts_count === 1 ? '' : 's'
              }}
            </span>
            <span>
              <Laptop :size="15" aria-hidden="true" />
              {{ teachingModesLabel(mentor.teaching_modes) }}
            </span>
            <span>
              <CalendarDays :size="15" aria-hidden="true" />
              {{ formatNextAvailability(mentor.next_available_at) }}
            </span>
          </div>
        </div>
      </div>

      <div class="profile-section">
        <h3>Introduction</h3>
        <p>{{ mentor.introduction || 'No introduction has been provided.' }}</p>
      </div>

      <div class="profile-section">
        <h3>Experience</h3>
        <p>{{ mentor.experience || 'No experience details have been provided.' }}</p>
      </div>

      <dl v-if="academicDetails(mentor.academic_summary).length" class="academic-grid">
        <div
          v-for="item in academicDetails(mentor.academic_summary)"
          :key="item.label"
        >
          <dt>{{ item.label }}</dt>
          <dd>{{ item.value }}</dd>
        </div>
      </dl>

      <div class="profile-section">
        <h3>Teaching topics</h3>
        <div v-if="mentor.topics.length" class="topic-list">
          <span
            v-for="topic in mentor.topics"
            :key="`${topic.type}-${topic.id}`"
            class="topic-chip"
            :class="`topic-chip--${topic.type}`"
          >
            {{ topic.title }}
          </span>
        </div>
        <p v-else>No topics listed yet.</p>
      </div>

      <div class="profile-section profile-posts-section">
        <h3>Published mentor posts</h3>
        <p
          v-if="recommendationsNotOpen"
          class="profile-state"
          role="status"
        >
          This learning request is no longer open for recommendations.
        </p>
        <p class="section-hint" v-else-if="!props.recommendationRequestId">
          All currently published posts from this mentor are shown, even when
          you reached this profile through a filtered search.
        </p>
        <p class="section-hint" v-else>
          <Sparkles :size="13" aria-hidden="true" />
          Only posts compatible with your learning request are shown.
        </p>

        <ul v-if="!recommendationsNotOpen && displayPosts.length" class="profile-post-list">
          <li
            v-for="post in displayPosts"
            :key="post.id"
            class="profile-post-card"
          >
            <div class="profile-post-heading">
              <h4>{{ post.title }}</h4>
            </div>
            <p class="profile-post-description">{{ post.description }}</p>

            <div v-if="post.topics.length" class="topic-list">
              <span
                v-for="topic in post.topics"
                :key="`${post.id}-${topic.type}-${topic.id}`"
                class="topic-chip"
                :class="`topic-chip--${topic.type}`"
              >
                {{ topic.title }}
              </span>
            </div>

            <div class="profile-post-meta">
              <span>
                <Laptop :size="14" aria-hidden="true" />
                {{ teachingModeLabel(post.teaching_mode) }}
              </span>
              <span>
                <UserRound :size="14" aria-hidden="true" />
                {{ post.occupied_participants_count }} / {{ post.max_participants }} learners
              </span>
              <span>
                <CalendarDays :size="14" aria-hidden="true" />
                {{ postAvailabilityLabel(post) }}
                <span v-if="moreSlotsLabel(post)" class="profile-post-more-slots">
                  {{ moreSlotsLabel(post) }}
                </span>
              </span>
            </div>

            <div class="profile-post-actions">
              <BaseButton
                variant="ghost"
                size="sm"
                @click="emit('viewPost', post.id)"
              >
                <FileText :size="15" aria-hidden="true" />
                View
              </BaseButton>
            </div>
          </li>
        </ul>

        <p v-else-if="!recommendationsNotOpen" class="profile-state">
          No published posts are currently available for this mentor.
        </p>
      </div>

    </div>

    <div v-else class="profile-state" role="status">
      Select a mentor to view their profile.
    </div>
  </section>
</template>

<style scoped>
.profile-details {
  display: grid;
  gap: 16px;
  color: var(--text);
}

.profile-heading {
  position: sticky;
  top: 0;
  z-index: 1;
  margin: 0 var(--mentor-dialog-body-inset-negative, -22px);
}

.profile-content {
  display: grid;
  gap: 16px;
}

.profile-identity {
  display: flex;
  align-items: center;
  gap: 14px;
  padding: 14px;
  border: 1px solid #e9e3f7;
  border-radius: 14px;
  background: linear-gradient(160deg, #fff, #fbf8ff);
}

.profile-avatar {
  display: grid;
  width: 64px;
  height: 64px;
  flex: none;
  overflow: hidden;
  place-items: center;
  border: 1px solid #dfd5f8;
  border-radius: 18px;
  background: #f1eaff;
  color: #6335c5;
  font-size: 20px;
  font-weight: 800;
}

.profile-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.profile-copy {
  min-width: 0;
}

.profile-academic {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  color: #655d7e;
  font-size: 12px;
  font-weight: 700;
}

.profile-meta {
  display: flex;
  flex-wrap: wrap;
  gap: 7px 13px;
  margin-top: 8px;
  color: #716b88;
  font-size: 11px;
}

.profile-meta span {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  overflow-wrap: anywhere;
}

.profile-section {
  display: grid;
  gap: 7px;
}

.profile-section h3 {
  margin: 0;
  font-size: 15px;
}

.profile-section p {
  margin: 0;
  color: var(--muted);
  font-size: 13px;
  line-height: 1.6;
  overflow-wrap: anywhere;
  white-space: pre-wrap;
}

.academic-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
  gap: 8px;
  margin: 0;
}

.academic-grid div {
  padding: 9px 11px;
  border: 1px solid #eee8fa;
  border-radius: 10px;
  background: #fdfbff;
}

.academic-grid dt {
  color: #817998;
  font-size: 10px;
  font-weight: 750;
  text-transform: uppercase;
  letter-spacing: 0.06em;
}

.academic-grid dd {
  margin: 4px 0 0;
  font-size: 12px;
  font-weight: 700;
}

.topic-list {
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

.section-hint {
  color: #817998 !important;
  font-size: 11px !important;
}

.profile-posts-section {
  padding-top: 14px;
  border-top: 1px solid #f0ecfa;
}

.profile-post-list {
  display: grid;
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.profile-post-card {
  display: grid;
  gap: 9px;
  padding: 13px;
  border: 1px solid #e9e3f7;
  border-radius: 12px;
  background: #fff;
}

.profile-post-heading {
  display: flex;
  align-items: flex-start;
  justify-content: flex-start;
  gap: 9px;
}

.profile-post-heading h4 {
  margin: 0;
  font-size: 14px;
  line-height: 1.4;
  overflow-wrap: anywhere;
}

.profile-post-description {
  margin: 0;
  color: var(--muted);
  font-size: 12px;
  line-height: 1.55;
  overflow-wrap: anywhere;
  white-space: pre-wrap;
}

.profile-post-meta {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 12px;
  color: #716b88;
  font-size: 11px;
}

.profile-post-meta span {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  overflow-wrap: anywhere;
}

.profile-post-actions {
  display: flex;
  justify-content: flex-end;
}

.profile-state,
.profile-error {
  padding: 22px 14px;
  border: 1px dashed #dbd4ee;
  border-radius: 12px;
  background: #fff;
  color: #7d7694;
  text-align: center;
}

.profile-error {
  border-color: #ffc9d0;
  background: #fff7f8;
  color: #a72b43;
  text-align: left;
}

.profile-error p {
  margin: 6px 0 11px;
}

.profile-footer-note {
  margin: 0;
  color: #817998;
  font-size: 11px;
  text-align: center;
}
</style>
