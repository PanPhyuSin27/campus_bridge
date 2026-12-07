<script setup lang="ts">
import { computed, ref } from "vue";
import {
  ChevronLeft,
  ChevronRight,
  GraduationCap,
  UsersRound,
} from "@lucide/vue";

import PageHero from "@/components/layout/PageHero.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import BaseEmptyState from "@/components/ui/BaseEmptyState.vue";

import PublicMentorPostDetails from "../components/PublicMentorPostDetails.vue";

import { usePublishedMentorPosts } from "../queries/useMentorDiscovery";
import type { PublishedMentorPost } from "../../mentor/interfaces/mentor.interface";
import { getMentorDiscoveryApiError } from "../utils/apiErrorMessage";

const currentPage = ref(1);
const perPage = 12;

const selectedPostId = ref<number | null>(null);
const postRecommendationRequestId = ref<number | null>(null);

const {
  data: postPage,
  isPending,
  isError,
  error,
  refetch,
} = usePublishedMentorPosts(currentPage, perPage);

const errorMessage = computed(() =>
  getMentorDiscoveryApiError(error.value, "load published mentor posts"),
);

function formatTeachingMode(mode: string): string {
  const labels: Record<string, string> = {
    online: "Online",
    in_person: "In person",
    both: "Online & In person",
  };

  return labels[mode] ?? mode;
}

function formatDate(date: string): string {
  const [year, month, day] = date.split("-");
  return `${day}/${month}/${year}`;
}

function openPost(postId: number): void {
  selectedPostId.value = postId;
  postRecommendationRequestId.value = null;
}

function closePost(): void {
  selectedPostId.value = null;
  postRecommendationRequestId.value = null;
}

function closeOnBackdrop(event: MouseEvent): void {
  if (event.target === event.currentTarget) {
    closePost();
  }
}
</script>

<template>
  <section class="published-posts" aria-labelledby="published-posts-title">
    <PageHero
      title="Published Mentor Posts"
      title-id="published-posts-title"
      description="Explore learning opportunities published by CampusBridge mentors."
      :icon="GraduationCap"
    />

    <BaseCard
      as="section"
      padded
      class="published-posts__panel"
      aria-labelledby="published-posts-list-title"
    >
      <div class="posts-toolbar">
        <div>
          <h2 id="published-posts-list-title">All published posts</h2>
          <p>
            Browse individual mentor posts and their available learning
            sessions.
          </p>
        </div>
      </div>

      <!-- Loading -->
      <BaseEmptyState
        v-if="isPending"
        title="Loading published posts..."
        description="Mentor posts will appear here shortly."
      >
        <template #icon>
          <GraduationCap :size="38" />
        </template>
      </BaseEmptyState>

      <!-- Error -->
      <div v-else-if="isError" class="posts-error" role="alert">
        <strong>Published posts could not be loaded.</strong>
        <p>{{ errorMessage }}</p>

        <BaseButton variant="outline" size="sm" @click="refetch()">
          Try again
        </BaseButton>
      </div>

      <!-- Empty -->
      <BaseEmptyState
        v-else-if="!postPage?.data.length"
        title="No published posts yet"
        description="Check back later when mentors publish new learning opportunities."
      >
        <template #icon>
          <UsersRound :size="38" />
        </template>
      </BaseEmptyState>

      <!-- Published posts -->
      <template v-else-if="postPage">
        <div class="posts-grid">
          <BaseCard
            v-for="post in postPage.data"
            :key="post.id"
            as="article"
            padded
            class="post-card"
          >
            <div class="post-card__header">
              <span class="post-status"> Published </span>

              <span class="post-id"> Post #{{ post.id }} </span>
            </div>

            <h3>{{ post.title }}</h3>

            <p class="post-description">
              {{ post.description }}
            </p>

            <!-- Mentor -->
            <div v-if="post.mentor" class="post-mentor">
              <img
                v-if="post.mentor.avatar_url"
                :src="post.mentor.avatar_url"
                :alt="post.mentor.name"
                class="post-mentor__avatar"
              />

              <div
                v-else
                class="post-mentor__avatar post-mentor__avatar--empty"
              >
                <GraduationCap :size="20" />
              </div>

              <div>
                <strong>{{ post.mentor.name }}</strong>
                <p>
                  {{ post.mentor.introduction || "Mentor" }}
                </p>
              </div>
            </div>

            <!-- Topics -->
            <div class="post-topics">
              <span
                v-for="topic in post.topics"
                :key="`${topic.type}-${topic.id}`"
                class="topic-tag"
              >
                {{ topic.title }}
              </span>

              <span v-if="!post.topics.length" class="muted-text">
                No topic information
              </span>
            </div>

            <!-- Post information -->
            <div class="post-information">
              <div>
                <span>Teaching mode</span>
                <strong>
                  {{ formatTeachingMode(post.teaching_mode) }}
                </strong>
              </div>

              <div>
                <span>Meeting platform</span>
                <strong>
                  {{ post.meeting_platform || "Not specified" }}
                </strong>
              </div>

              <div>
                <span>Available capacity</span>
                <strong>
                  {{ post.remaining_capacity }} /
                  {{ post.max_participants }}
                </strong>
              </div>

              <div>
                <span>Next availability</span>
                <strong v-if="post.next_available_at">
                  {{ formatDate(post.next_available_at.start_date) }}
                  · {{ post.next_available_at.start_time }}
                </strong>
                <strong v-else> Not available </strong>
              </div>
            </div>

            <p v-if="post.is_full" class="full-message">
              This post is currently full.
            </p>

            <!-- View Details -->
            <BaseButton block variant="outline" @click="openPost(post.id)">
              View Details
            </BaseButton>
          </BaseCard>
        </div>

        <!-- Pagination -->
        <nav
          v-if="postPage.meta.last_page > 1"
          class="pagination"
          aria-label="Published post pages"
        >
          <BaseButton
            variant="outline"
            size="sm"
            :disabled="currentPage <= 1 || isPending"
            @click="currentPage--"
          >
            <ChevronLeft :size="16" />
            Previous
          </BaseButton>

          <span>
            Page {{ postPage.meta.current_page }} of
            {{ postPage.meta.last_page }}
            · {{ postPage.meta.total }} posts
          </span>

          <BaseButton
            variant="outline"
            size="sm"
            :disabled="currentPage >= postPage.meta.last_page || isPending"
            @click="currentPage++"
          >
            Next
            <ChevronRight :size="16" />
          </BaseButton>
        </nav>
      </template>
    </BaseCard>

    <!-- Mentor Post Details Modal -->
    <section
      v-if="selectedPostId"
      class="mentor-dialog__shell mentor-dialog__shell--post"
      @click="closeOnBackdrop"
    >
      <div
        class="mentor-dialog__body"
        role="dialog"
        aria-modal="true"
        aria-label="Mentor post details"
        tabindex="0"
      >
        <PublicMentorPostDetails
          :post-id="selectedPostId"
          :recommendation-request-id="postRecommendationRequestId"
          @close="closePost"
        />
      </div>
    </section>
  </section>
</template>

<style scoped>
.published-posts {
  display: grid;
  gap: 18px;
  color: var(--text);
}

.published-posts__panel {
  display: grid;
  gap: 18px;
}

.posts-toolbar h2 {
  margin: 0;
  font-size: 19px;
}

.posts-toolbar p {
  margin: 4px 0 0;
  color: var(--muted);
  font-size: 13px;
}

.posts-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 15px;
}

.post-card {
  display: grid;
  align-content: start;
  gap: 13px;
  min-width: 0;
}

.post-card__header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 10px;
}

.post-status {
  display: inline-flex;
  width: fit-content;
  padding: 4px 9px;
  border-radius: 20px;
  background: #e9f8ef;
  color: #187443;
  font-size: 11px;
  font-weight: 700;
  text-transform: capitalize;
}

.post-id,
.muted-text {
  color: var(--muted);
  font-size: 12px;
}

.post-card h3 {
  margin: 0;
  font-size: 17px;
}

.post-description {
  display: -webkit-box;
  overflow: hidden;
  margin: 0;
  color: var(--muted);
  font-size: 13px;
  line-height: 1.6;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 3;
}

.post-mentor {
  display: flex;
  align-items: center;
  gap: 10px;
}

.post-mentor__avatar {
  width: 38px;
  height: 38px;
  flex: 0 0 38px;
  border-radius: 50%;
  object-fit: cover;
}

.post-mentor__avatar--empty {
  display: grid;
  place-items: center;
  background: var(--surface, #f2eff8);
  color: var(--muted);
}

.post-mentor strong {
  font-size: 13px;
}

.post-mentor p {
  margin: 2px 0 0;
  color: var(--muted);
  font-size: 12px;
}

.post-topics {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.topic-tag {
  padding: 5px 9px;
  border-radius: 7px;
  background: var(--surface, #f2eff8);
  color: var(--text);
  font-size: 11px;
}

.post-information {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
}

.post-information div {
  display: grid;
  gap: 4px;
}

.post-information span {
  color: var(--muted);
  font-size: 11px;
}

.post-information strong {
  font-size: 12px;
  overflow-wrap: anywhere;
}

.full-message {
  margin: 0;
  color: #b4233a;
  font-size: 12px;
}

.posts-error {
  padding: 15px;
  border: 1px solid #ffd4dc;
  border-radius: 12px;
  background: #fff7f8;
  color: #b4233a;
}

.posts-error p {
  margin: 5px 0 12px;
}

.pagination {
  display: flex;
  align-items: center;
  justify-content: center;
  flex-wrap: wrap;
  gap: 14px;
  color: var(--muted);
  font-size: 13px;
  text-align: center;
}

/* Mentor details modal */
.mentor-dialog__shell {
  position: fixed;
  inset: 0;
  z-index: 1000;
  display: grid;
  place-items: center;
  padding: 20px;
  overflow-y: auto;
  background: rgb(23 17 43 / 65%);
  backdrop-filter: blur(6px);
}

.mentor-dialog__body {
  width: min(760px, 100%);
  max-height: calc(100dvh - 40px);
  overflow-y: auto;
  border-radius: 18px;
  background: var(--surface, #fff);
  color: var(--text);
  box-shadow: 0 24px 80px rgb(33 19 66 / 20%);
}
.post-details[data-v-7292dc95] {
  display: grid;
  gap: 16px;
  color: var(--text);
  padding: 20px;
}
@media (max-width: 900px) {
  .posts-grid {
    grid-template-columns: minmax(0, 1fr);
  }
}

@media (max-width: 520px) {
  .post-information {
    grid-template-columns: minmax(0, 1fr);
  }

  .mentor-dialog__shell {
    padding: 10px;
  }

  .mentor-dialog__body {
    max-height: calc(100dvh - 20px);
  }
}
</style>
