<script setup lang="ts">
import { computed, nextTick, ref, watch } from "vue";
import {
  ChevronLeft,
  ChevronRight,
  CalendarDays,
  GraduationCap,
  UsersRound,
  Video,
  Clock,
  Search,
  SlidersHorizontal,
  X,
} from "@lucide/vue";

import PageHero from "@/components/layout/PageHero.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import BaseEmptyState from "@/components/ui/BaseEmptyState.vue";

import PublicMentorPostDetails from "../components/PublicMentorPostDetails.vue";

import {
  usePublishedMentorPosts,
  useMentorFilterOptions,
} from "../queries/useMentorDiscovery";

import type { PublishedMentorPostsParams } from "../../mentor/interfaces/mentor.interface";

import { getMentorDiscoveryApiError } from "../utils/apiErrorMessage";

const currentPage = ref(1);
const perPage = 12;

// Search and filters
const searchInput = ref("");
const teachingModeFilter = ref("");
const topicTypeFilter = ref("");
const academicYearFilter = ref("");
const yearLevelFilter = ref("");

const selectedPostId = ref<number | null>(null);
const postRecommendationRequestId = ref<number | null>(null);
const postDialog = ref<HTMLDialogElement | null>(null);

// Filter options
const { data: filterOptions } = useMentorFilterOptions();

const academicYearOptions = computed(() => {
  const offerings = filterOptions.value?.subject_offerings ?? [];
  const uniqueYears = new Map<number, string>();

  offerings.forEach((offering) => {
    if (
      offering.academic_year_id &&
      offering.academic_year
    ) {
      uniqueYears.set(
        offering.academic_year_id,
        offering.academic_year,
      );
    }
  });

  return Array.from(uniqueYears, ([id, name]) => ({
    id,
    name,
  }));
});

const yearLevelOptions = computed(() => {
  const offerings = filterOptions.value?.subject_offerings ?? [];
  const selectedAcademicYearId = Number(academicYearFilter.value);

  const uniqueYearLevels = new Map<number, string>();

  offerings
    .filter(
      (offering) =>
        offering.academic_year_id === selectedAcademicYearId,
    )
    .forEach((offering) => {
      if (offering.year_level_id && offering.year_level) {
        uniqueYearLevels.set(
          offering.year_level_id,
          offering.year_level,
        );
      }
    });

  return Array.from(uniqueYearLevels, ([id, name]) => ({
    id,
    name,
  }));
});

const postFilters = computed<PublishedMentorPostsParams>(() => ({
  search: searchInput.value.trim() || undefined,
  teaching_mode:
    (teachingModeFilter.value || undefined) as
      | PublishedMentorPostsParams["teaching_mode"],
  topic_type:
    (topicTypeFilter.value || undefined) as
      | PublishedMentorPostsParams["topic_type"],
  academic_year_id: academicYearFilter.value
    ? Number(academicYearFilter.value)
    : undefined,
  year_level_id: yearLevelFilter.value
    ? Number(yearLevelFilter.value)
    : undefined,
}));

const hasActiveFilters = computed(
  () =>
    !!searchInput.value.trim() ||
    !!teachingModeFilter.value ||
    !!topicTypeFilter.value ||
    !!academicYearFilter.value ||
    !!yearLevelFilter.value,
);

// Reset pagination when filters change
watch(
  postFilters,
  () => {
    currentPage.value = 1;
  },
  { deep: true },
);

// Reset dependent filters when academic year changes
watch(academicYearFilter, () => {
  yearLevelFilter.value = "";
});

// Custom topics do not use academic subject offerings
watch(topicTypeFilter, (newValue) => {
  if (newValue === "custom") {
    academicYearFilter.value = "";
    yearLevelFilter.value = "";
  }
});

function clearFilters(): void {
  searchInput.value = "";
  teachingModeFilter.value = "";
  topicTypeFilter.value = "";
  academicYearFilter.value = "";
  yearLevelFilter.value = "";
  currentPage.value = 1;
}

const {
  data: postPage,
  isPending,
  isError,
  error,
  refetch,
} = usePublishedMentorPosts(currentPage, perPage, postFilters);

// Safely access pagination data
const paginationMeta = computed(() => postPage.value?.meta ?? null);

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
      title="Knowledge Sharing"
      title-id="published-posts-title"
      description="Explore learning opportunities published by CampusBridge mentors."
      :icon="GraduationCap"
    />

    <BaseCard
      as="section"
      padded
      class="panel"
      aria-label="Published mentor posts"
    >
      <!-- Search and Filters -->
      <div class="post-filters">
        <div class="post-search">
          <Search :size="18" aria-hidden="true" />

          <input
            v-model="searchInput"
            type="search"
            placeholder="Search mentor posts..."
            aria-label="Search published mentor posts"
          />
        </div>

        <div class="post-filter-controls">
          <div class="post-filter-field">
<<<<<<< HEAD
            <!-- <label for="post-teaching-mode">Teaching Mode</label> -->
=======
>>>>>>> feature/academic
            <select
              id="post-teaching-mode"
              v-model="teachingModeFilter"
            >
              <option value="">All Modes</option>
              <option value="online">Online</option>
              <option value="in_person">In Person</option>
              <option value="both">Online & In Person</option>
            </select>
          </div>

          <div class="post-filter-field">
<<<<<<< HEAD
            <!-- <label for="post-topic-type">Topic Type</label> -->
=======
>>>>>>> feature/academic
            <select
              id="post-topic-type"
              v-model="topicTypeFilter"
            >
              <option value="">All Topics</option>
              <option value="official">Official</option>
              <option value="custom">Custom</option>
            </select>
          </div>

          <div class="post-filter-field">
<<<<<<< HEAD
            <!-- <label for="post-academic-year">Academic Year</label> -->
=======
>>>>>>> feature/academic
            <select
              id="post-academic-year"
              v-model="academicYearFilter"
              :disabled="topicTypeFilter === 'custom'"
            >
              <option value="">All Academic Years</option>
              <option
                v-for="year in academicYearOptions"
                :key="year.id"
                :value="String(year.id)"
              >
                {{ year.name }}
              </option>
            </select>
          </div>

          <div class="post-filter-field">
<<<<<<< HEAD
            <!-- <label for="post-year-level">Year Level</label> -->
=======
>>>>>>> feature/academic
            <select
              id="post-year-level"
              v-model="yearLevelFilter"
              :disabled="
                !academicYearFilter ||
                topicTypeFilter === 'custom'
              "
            >
              <option value="">All Year Levels</option>
              <option
                v-for="level in yearLevelOptions"
                :key="level.id"
                :value="String(level.id)"
              >
                {{ level.name }}
              </option>
            </select>
          </div>

          <BaseButton
            v-if="hasActiveFilters"
            variant="outline"
            size="sm"
            class="clear-filter-button"
            @click="clearFilters"
          >
            <X :size="15" />
            Clear Filters
          </BaseButton>
        </div>
      </div>
      <div v-if="!isPending && postPage" class="posts-summary" aria-live="polite">
        {{ postPage.meta.total }} {{ postPage.meta.total === 1 ? 'mentor post' : 'mentor posts' }}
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
                <template v-if="post.teaching_mode === 'online'">
                  <Video
                    :size="16"
                    class="post-meta-icon"
                    aria-hidden="true"
                  />
                </template>

                <template v-else-if="post.teaching_mode === 'in_person'">
                  <UsersRound
                    :size="16"
                    class="post-meta-icon"
                    aria-hidden="true"
                  />
                </template>

                <template v-else-if="post.teaching_mode === 'both'">
                  <span class="post-meta-mode-icons">
                    <Video
                      :size="16"
                      class="post-meta-icon"
                      aria-hidden="true"
                    />
                    <UsersRound
                      :size="16"
                      class="post-meta-icon"
                      aria-hidden="true"
                    />
                  </span>
                </template>

                <strong>{{ formatTeachingMode(post.teaching_mode) }}</strong>
              </div>

              <!-- Next available dates -->
              <div class="post-meta-item">
                <CalendarDays
                  :size="16"
                  class="post-meta-icon"
                  aria-hidden="true"
                />
                <div class="post-meta-values">
                  <strong
                    v-if="post.next_available_at?.start_date && post.next_available_at.end_date"
                  >
                    From: {{ formatDate(post.next_available_at.start_date) }}
                  </strong>
                  <strong
                    v-if="post.next_available_at?.start_date && post.next_available_at.end_date"
                  >
                    To: {{ formatDate(post.next_available_at.end_date) }}
                  </strong>
                  <strong v-else-if="post.next_available_at?.start_date">
                    {{ formatDate(post.next_available_at.start_date) }}
                  </strong>
                  <strong v-else class="post-meta-empty">No availability</strong>
                </div>
              </div>

              <!-- Next available times -->
              <div class="post-meta-item">
                <Clock
                  :size="16"
                  class="post-meta-icon"
                  aria-hidden="true"
                />
                <div class="post-meta-values">
                  <strong
                    v-if="post.next_available_at?.start_time && post.next_available_at.end_time"
                  >
                    From: {{ post.next_available_at.start_time }}
                  </strong>
                  <strong
                    v-if="post.next_available_at?.start_time && post.next_available_at.end_time"
                  >
                    To: {{ post.next_available_at.end_time }}
                  </strong>
                  <strong v-else-if="post.next_available_at?.start_time">
                    {{ post.next_available_at.start_time }}
                  </strong>
                  <strong v-else class="post-meta-empty">No time</strong>
                </div>
              </div>
            </div>

            <p v-if="post.is_full" class="full-message">
              This post is currently full.
            </p>

            <div class="post-card-actions">
              <span class="post-capacity">
                <UsersRound :size="15" aria-hidden="true" />
                <strong>
                  {{ post.occupied_participants_count }} / {{ post.max_participants }}
                </strong>
                <span>learners</span>
              </span>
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
          v-if="paginationMeta && paginationMeta.last_page > 1"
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
            Page {{ paginationMeta.current_page }} of {{ paginationMeta.last_page }}
          </span>

          <BaseButton
            variant="outline"
            size="sm"
            :disabled="currentPage >= paginationMeta.last_page || isPending"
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

.post-meta-mode-icons {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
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
  overflow: hidden;
  color: #37304c;
  font-size: 11px;
  font-weight: 750;
  line-height: 1.4;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.post-meta-values {
  display: grid;
  grid-template-rows: repeat(2, 1.4em);
  justify-items: center;
  gap: 3px;
  min-width: 0;
  max-width: 100%;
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
  justify-content: space-between;
  gap: 8px;
  margin-top: auto;
  padding-top: 11px;
  border-top: 1px solid #f0ecfa;
}

.post-capacity {
  display: inline-flex;
  min-width: 0;
  align-items: center;
  gap: 5px;
  color: #716b88;
  font-size: 11px;
}

.post-capacity svg {
  flex: none;
  color: #7545ce;
}

.post-capacity strong {
  color: #37304c;
  font-weight: 750;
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

/* Published post search and filters */
.post-filters {
  display: grid;
  grid-template-columns: minmax(0, 330px) minmax(0, 1fr);
  align-items: start;
  gap: 10px 14px;
  margin-bottom: 0;
}

.posts-summary {
  display: flex;
  justify-content: flex-end;
  margin: 10px 0 18px;
  color: var(--muted);
  font-size: 12px;
  font-weight: 650;
  text-align: right;
}

.post-search {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  min-width: 0;
  max-width: 330px;
  min-height: 38px;
  padding: 0 11px;
  border: 1px solid #e5def2;
  border-radius: 9px;
  background: #fff;
  /* color: #7545ce; */
  color: var(--text);
  font: inherit;
  font-size: 12px;
}

.post-search:focus-within {
  border-color: #8f50f8;
  box-shadow: 0 0 0 3px #8f50f81a;
}

.post-search input {
  width: 100%;
  min-width: 0;
  height: 36px;
  box-sizing: border-box;
  border: 0;
  outline: none;
  background: transparent;
  color: var(--text);
  font: inherit;
  font-size: 13px;
}

.post-search input::placeholder {
  color: #a09aad;
}

.post-search input:focus {
  outline: none;
}

.post-filter-controls {
  display: flex;
  align-items: flex-end;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 10px;
  min-width: 0;
  width: 100%;
}

.post-filter-field {
  display: grid;
  flex: 0 1 145px;
  min-width: 125px;
  gap: 6px;
}

.post-filter-field label {
  color: #716b88;
  font-size: 11px;
  font-weight: 750;
}

.post-filter-field select {
  box-sizing: border-box;
  width: 100%;
  min-height: 36px;
  padding: 6px 9px;
  border: 1px solid #e5def2;
  border-radius: 8px;
  outline: none;
  background: #fff;
  color: #37304c;
  font: inherit;
  font-size: 12px;
}

.post-filter-field select:focus {
  border-color: #8f50f8;
  box-shadow: 0 0 0 3px #8f50f81a;
}

.post-filter-field select:disabled {
  cursor: not-allowed;
  background: #f2f0f6;
  color: #a09aad;
}

.clear-filter-button {
  flex: none;
  min-height: 38px;
  white-space: nowrap;
}

@media (max-width: 760px) {
  .post-filters {
    grid-template-columns: minmax(0, 1fr);
  }

  .post-search {
    max-width: 330px;
  }

  .post-filter-controls {
    width: 100%;
    justify-content: flex-start;
    justify-self: stretch;
  }
}

@media (max-width: 480px) {
  .post-filter-controls {
    flex-direction: column;
    align-items: stretch;
  }

  .post-filter-field {
    width: 100%;
  }

  .clear-filter-button {
    width: 100%;
  }
}
</style>
