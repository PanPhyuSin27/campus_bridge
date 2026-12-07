
<script setup lang="ts">
import { computed, nextTick, ref } from "vue";
import {
  ChevronLeft,
  ChevronRight,
  CalendarDays,
  GraduationCap,
  UsersRound,
  Video,
  Clock,
} from "@lucide/vue";

import PageHero from "@/components/layout/PageHero.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import BaseEmptyState from "@/components/ui/BaseEmptyState.vue";

import PublicMentorPostDetails from "../components/PublicMentorPostDetails.vue";

import { usePublishedMentorPosts } from "../queries/useMentorDiscovery";
import { getMentorDiscoveryApiError } from "../utils/apiErrorMessage";

const currentPage = ref(1);
const perPage = 12;

const selectedPostId = ref<number | null>(null);
const postRecommendationRequestId = ref<number | null>(null);
const postDialog = ref<HTMLDialogElement | null>(null);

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

  return labels[mode] ?? mode.replace("_", " ");
}

function formatDate(date: string): string {
  const [year, month, day] = date.split("-");
  return `${day}/${month}/${year}`;
}

async function openPost(postId: number): Promise<void> {
  selectedPostId.value = postId;
  postRecommendationRequestId.value = null;

  await nextTick();

  if (postDialog.value && !postDialog.value.open) {
    postDialog.value.showModal();
  }
}

function closePost(): void {
  postDialog.value?.close();
}

function closeOnBackdrop(event: MouseEvent): void {
  if (event.target === postDialog.value) {
    closePost();
  }
}
</script>

<template>
  <section class="published-posts" aria-labelledby="published-posts-title">
    <PageHero
      title="Browse Peer Learning"
      title-id="published-posts-title"
      description="Explore learning opportunities published by CampusBridge mentors."
      :icon="GraduationCap"
    />

    <BaseCard
      as="section"
      padded
      class="panel"
      aria-labelledby="published-posts-list-title"
    >
      <div class="posts-toolbar">
        <div class="panel-heading">
          <span class="heading-icon" aria-hidden="true">
            <CalendarDays :size="20" />
          </span>
          <div>
            <h2 id="published-posts-list-title">
              Published mentor posts
              <span v-if="!isPending && postPage" class="total-count">
                {{ postPage.meta.total }} posts
              </span>
            </h2>
            <p>Learning opportunities available from campus mentors.</p>
          </div>
        </div>
      </div>

      <BaseEmptyState
        v-if="isPending"
        title="Loading published posts..."
        description="Mentor posts will appear here shortly."
      >
        <template #icon>
          <GraduationCap :size="38" />
        </template>
      </BaseEmptyState>

      <div v-else-if="isError" class="error-state" role="alert">
        <strong>Published posts could not be loaded.</strong>
        <p>{{ errorMessage }}</p>
        <BaseButton variant="outline" size="sm" @click="refetch()">
          Try again
        </BaseButton>
      </div>

      <BaseEmptyState
        v-else-if="!postPage?.data.length"
        title="No published posts yet"
        description="Check back later when mentors publish new learning opportunities."
      >
        <template #icon>
          <UsersRound :size="38" />
        </template>
      </BaseEmptyState>

      <template v-else-if="postPage">
        <ul class="post-list">
          <li v-for="post in postPage.data" :key="post.id">
            <div class="post-card-top">
              <div class="post-topic-chips">
                <template v-if="post.topics.length">
                  <span
                    v-for="topic in post.topics"
                    :key="`${topic.type}-${topic.id}`"
                    class="topic-chip"
                  >
                    {{ topic.title }}
                  </span>
                </template>
                <span v-else class="topic-chip">Topic not selected</span>
              </div>

              <span class="post-status post-status--published">
                Published
              </span>
            </div>

            <div class="post-copy">
              <h3>{{ post.title }}</h3>
              <p>{{ post.description }}</p>
            </div>

            <div v-if="post.mentor" class="post-mentor">
              <img
                v-if="post.mentor.avatar_url"
                :src="post.mentor.avatar_url"
                :alt="post.mentor.name"
                class="post-mentor__avatar"
              />

              <span
                v-else
                class="post-mentor__avatar post-mentor__avatar--empty"
                aria-hidden="true"
              >
                <GraduationCap :size="18" />
              </span>

              <div class="post-mentor__copy">
                <strong>{{ post.mentor.name }}</strong>
                <span>
                  {{ post.mentor.introduction || "Mentor" }}
                </span>
              </div>
            </div>

            <!-- Published post metadata -->
            <div class="post-card-meta">
              <!-- Teaching Mode -->
              <div class="post-meta-item post-meta-item--mode">
                <Video
                  :size="16"
                  class="post-meta-icon"
                  aria-hidden="true"
                />
                <strong>{{ formatTeachingMode(post.teaching_mode) }}</strong>
              </div>

              <!-- Student Capacity -->
              <div class="post-meta-item post-meta-item--capacity">
                <UsersRound
                  :size="16"
                  class="post-meta-icon"
                  aria-hidden="true"
                />
                <strong>
                  {{ post.occupied_participants_count }} /
                  {{ post.max_participants }}
                </strong>
              </div>

              <!-- Next Session -->
              <div class="post-meta-item post-meta-item--availability">
                <CalendarDays
                  :size="16"
                  class="post-meta-icon"
                  aria-hidden="true"
                />

                <template v-if="post.next_available_at">
                  <strong>
                    {{ formatDate(post.next_available_at.start_date) }}
                  </strong>

                  <span class="post-meta-time">
                    <Clock :size="12" aria-hidden="true" />
                    {{ post.next_available_at.start_time }}
                  </span>
                </template>

                <strong v-else class="post-meta-empty">
                  No availability
                </strong>
              </div>
            </div>

            <p v-if="post.is_full" class="full-message">
              This post is currently full.
            </p>

            <div class="post-card-actions">
              <BaseButton
                variant="outline"
                size="sm"
                @click="openPost(post.id)"
              >
                View Details
              </BaseButton>
            </div>
          </li>
        </ul>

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

    <dialog
      ref="postDialog"
      class="mentor-dialog"
      aria-labelledby="mentor-post-details-title"
      @close="selectedPostId = null"
      @click="closeOnBackdrop"
    >
      <section
        v-if="selectedPostId"
        class="mentor-dialog__shell"
      >
        <div
          class="mentor-dialog__body"
          tabindex="0"
          aria-label="Published mentor post details"
        >
          <PublicMentorPostDetails
            :post-id="selectedPostId"
            :recommendation-request-id="postRecommendationRequestId"
            @close="closePost"
          />
        </div>
      </section>
    </dialog>
  </section>
</template>

<style scoped>
.published-posts {
  display: grid;
  gap: 18px;
  color: var(--text);
}

.panel {
  min-width: 0;
}

.posts-toolbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 11px;
  margin-bottom: 17px;
}

.panel-heading {
  display: flex;
  min-width: 0;
  align-items: center;
  gap: 11px;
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
  margin-left: 7px;
  padding: 4px 9px;
  border-radius: 999px;
  background: #f6f3ff;
  color: #6541bb;
  font-size: 11px;
  font-weight: 700;
  white-space: nowrap;
}

.post-list {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 15px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.post-list li {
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

.post-card-top,
.post-details {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

.post-topic-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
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

.post-status {
  flex: none;
  padding: 4px 9px;
  border-radius: 999px;
  background: #e9f7f1;
  color: #197b5d;
  font-size: 11px;
  font-weight: 750;
  text-transform: capitalize;
}

.post-copy {
  min-width: 0;
  overflow-wrap: anywhere;
}

.post-copy h3 {
  margin: 0;
  font-size: 14px;
}

.post-copy p {
  display: -webkit-box;
  margin: 6px 0 0;
  overflow: hidden;
  color: var(--muted);
  font-size: 13px;
  -webkit-box-orient: vertical;
  line-clamp: 3;
  line-height: 1.55;
  white-space: pre-wrap;
}

.post-mentor {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
}

.post-mentor__avatar {
  display: grid;
  width: 36px;
  height: 36px;
  flex: 0 0 36px;
  place-items: center;
  border-radius: 50%;
  object-fit: cover;
}

.post-mentor__avatar--empty {
  background: #f3edff;
  color: #6335c5;
}

.post-mentor__copy {
  display: grid;
  min-width: 0;
  gap: 2px;
}

.post-mentor__copy strong {
  font-size: 12px;
}

.post-mentor__copy span {
  overflow: hidden;
  color: var(--muted);
  font-size: 11px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

/* Published post card metadata */
.post-card-meta {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  align-items: start;
  gap: 8px;
  width: 100%;
  min-width: 0;
  margin-top: auto;
  padding-top: 12px;
  border-top: 1px solid #f0ecfa;
  color: #716b88;
}

.post-meta-item {
  display: flex;
  min-width: 0;
  flex-direction: column;
  align-items: center;
  gap: 5px;
  text-align: center;
}

.post-meta-icon {
  flex: none;
  color: #7545ce;
}

.post-meta-label {
  color: #817998;
  font-size: 9px;
  font-weight: 800;
  letter-spacing: 0.06em;
  line-height: 1.3;
  white-space: nowrap;
}

.post-meta-item strong {
  max-width: 100%;
  color: #37304c;
  font-size: 11px;
  font-weight: 750;
  line-height: 1.4;
  overflow-wrap: anywhere;
}

.post-meta-time {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 4px;
  color: #716b88;
  font-size: 10px;
  line-height: 1.4;
  white-space: nowrap;
}

.post-meta-time svg {
  flex: none;
  color: #8f50f8;
}

.post-meta-item .post-meta-empty {
  color: #817998;
  font-size: 10px;
  font-weight: 600;
}

.full-message {
  margin: 0;
  color: #a0344a;
  font-size: 12px;
}

.post-card-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  margin-top: auto;
  padding-top: 11px;
  border-top: 1px solid #f0ecfa;
}

.error-state {
  color: var(--danger);
}

.error-state p {
  margin: 5px 0 10px;
}

.pagination {
  display: flex;
  align-items: center;
  justify-content: center;
  flex-wrap: wrap;
  gap: 14px;
  margin-top: 18px;
  color: var(--muted);
  font-size: 13px;
  text-align: center;
}

/* Public mentor post details modal */
.mentor-dialog {
  position: fixed;
  inset: 0;
  width: min(760px, calc(100vw - 28px));
  height: min(820px, calc(100dvh - 28px));
  max-width: none;
  max-height: calc(100dvh - 28px);
  margin: auto;
  padding: 0;
  flex-direction: column;
  overflow: hidden;
  border: 0;
  border-radius: 19px;
  background: transparent;
}

/* Keep the dialog hidden until showModal() opens it */
.mentor-dialog:not([open]) {
  display: none;
}

/* Display the dialog only when it is open */
.mentor-dialog[open] {
  display: flex;
}

.mentor-dialog::backdrop {
  background: #17112b75;
  backdrop-filter: blur(7px);
}

.mentor-dialog__shell {
  display: flex;
  flex: 1 1 auto;
  flex-direction: column;
  width: 100%;
  height: 100%;
  min-width: 0;
  min-height: 0;
  overflow: hidden;
  border: 1px solid #e7e0f5;
  border-radius: 19px;
  background: #fff;
  box-shadow: 0 24px 80px #21134230;
}

.mentor-dialog__body {
  display: block;
  flex: 1 1 auto;
  width: 100%;
  min-width: 0;
  min-height: 0;
  overflow-x: hidden;
  overflow-y: auto;
  overscroll-behavior: contain;
  -webkit-overflow-scrolling: touch;
  scrollbar-width: thin;
  scrollbar-color: #8f50f8 #f1edfa;
  padding: 22px;
  box-sizing: border-box;
}

.mentor-dialog__body::-webkit-scrollbar {
  width: 8px;
}

.mentor-dialog__body::-webkit-scrollbar-track {
  background: #f1edfa;
  border-radius: 8px;
}

.mentor-dialog__body::-webkit-scrollbar-thumb {
  background: #8f50f8;
  border-radius: 8px;
}

.mentor-dialog__body::-webkit-scrollbar-thumb:hover {
  background: #7138e5;
}

.mentor-dialog__body:focus-visible {
  outline: 2px solid #7a55d1;
  outline-offset: -3px;
}

:global(body:has(dialog.mentor-dialog[open])) {
  overflow: hidden;
}

@media (max-width: 760px) {
  .posts-toolbar {
    align-items: flex-start;
  }

  .post-list {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 520px) {
  .mentor-dialog {
    width: calc(100vw - 20px);
    height: calc(100dvh - 20px);
    max-height: calc(100dvh - 20px);
  }

  .mentor-dialog__body {
    padding: 15px;
  }
}

/* Keep the original mentor post details layout */
.post-details {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  width: 100%;
  gap: 16px;
}

.post-heading,
.post-content {
  grid-column: 1 / -1;
  width: 100%;
  min-width: 0;
}

.post-content {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}
</style>
