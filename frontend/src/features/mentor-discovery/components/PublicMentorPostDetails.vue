<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { isAxiosError } from 'axios'
import {
  BookOpen,
  CalendarDays,
  GraduationCap,
  MapPin,
  UsersRound,
  Video,
} from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import FormDialogHeader from '@/components/ui/FormDialogHeader.vue'
import { useToast } from '@/composables/useToast'
import { mentorDiscoveryQueryKeys } from '../queries/mentorDiscoveryQueryKeys'
import { mentoringBookingQueryKeys } from '@/features/peer-learning/queries/mentoringBookingQueryKeys'
import { peerLearningQueryKeys } from '@/features/peer-learning/queries/peerLearningQueryKeys'
import { authApi } from '@/modules/auth/api/authApi'
import { sendDirectMentorRequest, sendMentorRequest } from '../api/mentorMatch.api'
import { getMentorDiscoveryApiError } from '../utils/apiErrorMessage'
import type { MentorAvailabilitySlot, PublicMentorPostDetail } from '../interfaces/mentorDiscovery.interface'
import { usePublicMentorPost } from '../queries/useMentorDiscovery'
import {
  teachingModeLabel,
} from '../utils/format'
import {
  formatAvailabilitySlot,
  sortUpcomingSlots,
  upcomingSlots as selectUpcomingSlots,
} from '../utils/availability'

const props = defineProps<{
  postId: number | null
  recommendationRequestId: number | null
}>()

const emit = defineEmits<{
  close: []
}>()

const postId = computed(() => props.postId)
const recommendationRequestId = computed(() => props.recommendationRequestId)
const mentorAvatarFailed = ref(false)
const toast = useToast()
const queryClient = useQueryClient()
const currentUserQuery = useQuery({
  queryKey: ['auth', 'me'],
  queryFn: authApi.me,
})
const requestMessage = ref('')

const {
  data: post,
  isPending,
  isError,
  isFetchedAfterMount,
  error,
  refetch,
} = usePublicMentorPost(postId, recommendationRequestId)

const sendRequestMutation = useMutation({
  mutationFn: ({ postId, requestId, message }: { postId: number; requestId: number | null; message: string | null }) =>
    requestId === null
      ? sendDirectMentorRequest(postId, { message })
      : sendMentorRequest(requestId, { mentor_post_id: postId, message }),
  onSuccess: async (status, submitted) => {
    const postQueries = { queryKey: mentorDiscoveryQueryKeys.post(submitted.postId) }
    await queryClient.cancelQueries(postQueries)
    queryClient.setQueriesData<PublicMentorPostDetail>(postQueries, (cached) =>
      cached && { ...cached, viewer_request_status: status },
    )
    if (postId.value === submitted.postId && recommendationRequestId.value === submitted.requestId) {
      requestMessage.value = ''
    }
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: peerLearningQueryKeys.requestLists() }),
      queryClient.invalidateQueries({ queryKey: peerLearningQueryKeys.feed() }),
      queryClient.invalidateQueries({ queryKey: mentoringBookingQueryKeys.learnerMatches() }),
      queryClient.invalidateQueries({ queryKey: mentorDiscoveryQueryKeys.recommendationLists() }),
      queryClient.invalidateQueries(postQueries),
    ])
    toast.success('Mentor request sent successfully!', { duration: 4000 })
  },
  onError: async (error, submitted) => {
    toast.error(getMentorDiscoveryApiError(error, 'send this mentor request'), { duration: 4000 })
    if (isAxiosError(error) && error.response?.data?.code === 'duplicate_request') {
      await queryClient.invalidateQueries({ queryKey: mentorDiscoveryQueryKeys.post(submitted.postId) })
    }
  },
})

watch(
  [postId, recommendationRequestId],
  () => {
    // A different post is a different request attempt.
    mentorAvatarFailed.value = false
    requestMessage.value = ''
    sendRequestMutation.reset()
  },
)

const errorMessage = computed(() =>
  getMentorDiscoveryApiError(error.value, 'load this mentor post'),
)
const isSelfPost = computed(() => {
  const userId = currentUserQuery.data.value?.id
  const ownerUserId = post.value?.mentor?.user_id

  return userId !== undefined && ownerUserId !== undefined && userId === ownerUserId
})
const viewerRequestStatus = computed(() => post.value?.viewer_request_status)
const canRequest = computed(() =>
  isFetchedAfterMount.value
  && viewerRequestStatus.value === null
  && !currentUserQuery.isPending.value
  && !currentUserQuery.isFetching.value
  && currentUserQuery.data.value !== undefined
  && post.value?.mentor?.user_id !== undefined
  && !isSelfPost.value,
)
const isPostFull = computed(() => post.value?.is_full === true)
const spotsLabel = computed(() => {
  if (post.value === undefined) return ''

  return `${post.value.occupied_participants_count} / ${post.value.max_participants} learners`
})
const upcomingSlots = computed(
  () => sortUpcomingSlots(selectUpcomingSlots(post.value?.availability_slots)),
)
const pastSlots = computed(
  () => post.value?.availability_slots.filter((slot) => !slot.is_upcoming) ?? [],
)

function slotLabel(slot: MentorAvailabilitySlot): string {
  return formatAvailabilitySlot(slot)
}

function campusLabel(): string {
  if (!post.value?.campus_location) return 'Not specified'

  return post.value.campus_location.building
    ? `${post.value.campus_location.name} · ${post.value.campus_location.building}`
    : post.value.campus_location.name
}

function sendRequest(): void {
  if (!post.value || !canRequest.value || sendRequestMutation.isPending.value || isPostFull.value) return
  sendRequestMutation.mutate({
    postId: post.value.id,
    requestId: recommendationRequestId.value,
    message: requestMessage.value.trim() || null,
  })
}
</script>

<template>
  <section class="post-details" aria-live="polite">
    <FormDialogHeader
      class="post-heading"
      eyebrow="MENTOR POST"
      :title="post?.title || 'Post details'"
      title-id="mentor-post-details-title"
      close-label="Close mentor post details"
      @close="emit('close')"
    />

    <div v-if="isPending" class="post-state" role="status">
      Loading post details...
    </div>

    <div v-else-if="isError" class="post-error" role="alert">
      <strong>Mentor post could not be loaded.</strong>
      <p>{{ errorMessage }}</p>
      <BaseButton variant="outline" size="sm" @click="refetch()">
        Try again
      </BaseButton>
    </div>

    <div v-else-if="post" class="post-content">
      <div v-if="post.mentor" class="mentor-summary">
        <span class="mentor-summary__avatar">
          <img
            v-if="post.mentor.avatar_url && !mentorAvatarFailed"
            :src="post.mentor.avatar_url"
            :alt="`${post.mentor.name || 'Mentor'} profile photo`"
            @error="mentorAvatarFailed = true"
          />
          <GraduationCap v-else :size="23" aria-hidden="true" />
        </span>

        <div class="mentor-summary__content">
          <p class="mentor-summary__label">Mentor profile</p>
          <p class="mentor-summary__name">
            {{ post.mentor.name || 'CampusBridge mentor' }}
          </p>
          <p class="mentor-summary__bio">
            {{ post.mentor.introduction || 'No introduction has been provided.' }}
          </p>
          <p class="mentor-summary__experience">
            <strong>Experience:</strong>
            {{ post.mentor.experience || 'No experience details have been provided.' }}
          </p>

          <dl v-if="post.mentor.academic_summary" class="mentor-summary__academics">
            <div v-if="post.mentor.academic_summary.academic_year">
              <dt>Academic year</dt>
              <dd>{{ post.mentor.academic_summary.academic_year }}</dd>
            </div>
            <div v-if="post.mentor.academic_summary.year_level">
              <dt>Year level</dt>
              <dd>{{ post.mentor.academic_summary.year_level }}</dd>
            </div>
            <div v-if="post.mentor.academic_summary.semester">
              <dt>Semester</dt>
              <dd>{{ post.mentor.academic_summary.semester }}</dd>
            </div>
            <div v-if="post.mentor.academic_summary.major">
              <dt>Major</dt>
              <dd>{{ post.mentor.academic_summary.major }}</dd>
            </div>
          </dl>
        </div>
      </div>

      <div class="post-section">
        <h3>Description</h3>
        <p>{{ post.description || 'No description has been provided.' }}</p>
      </div>

      <div class="post-section">
        <h3>Topics</h3>
        <div v-if="post.topics.length" class="topic-list">
          <span
            v-for="topic in post.topics"
            :key="`${topic.type}-${topic.id}`"
            class="topic-chip"
            :class="`topic-chip--${topic.type}`"
          >
            {{ topic.title }}
          </span>
        </div>
        <p v-else>No topics listed.</p>
      </div>

      <dl class="post-facts">
        <div>
          <dt>Teaching mode</dt>
          <dd>
            <BookOpen :size="14" aria-hidden="true" />
            {{ teachingModeLabel(post.teaching_mode) }}
          </dd>
        </div>
        <div>
          <dt>Meeting platform</dt>
          <dd>
            <Video :size="14" aria-hidden="true" />
            {{ post.meeting_platform || 'To be arranged' }}
          </dd>
        </div>
        <div>
          <dt>Campus location</dt>
          <dd>
            <MapPin :size="14" aria-hidden="true" />
            {{ campusLabel() }}
          </dd>
        </div>
        <div>
          <dt>Capacity (booked / total)</dt>
          <dd>
            <UsersRound :size="14" aria-hidden="true" />
            {{ post.occupied_participants_count }} / {{ post.max_participants }} learners
          </dd>
        </div>
      </dl>

      <div class="post-section">
        <h3>Availability</h3>
        <p v-if="!upcomingSlots.length" class="post-state post-state--inline">
          No upcoming slots
        </p>
        <ul v-else class="slot-list">
          <li
            v-for="(slot, index) in upcomingSlots"
            :key="`upcoming-${index}`"
          >
            <CalendarDays :size="14" aria-hidden="true" />
            {{ slotLabel(slot) }}
          </li>
        </ul>

        <template v-if="pastSlots.length">
          <h4 class="past-heading">Past windows</h4>
          <ul class="slot-list slot-list--muted">
            <li v-for="(slot, index) in pastSlots" :key="`past-${index}`">
              <CalendarDays :size="14" aria-hidden="true" />
              {{ slotLabel(slot) }}
            </li>
          </ul>
        </template>
      </div>

      <p v-if="isSelfPost" class="post-note" role="status">
        You cannot request mentoring from your own post.
      </p>

      <p v-else-if="viewerRequestStatus === 'rejected' || viewerRequestStatus === 'cancelled'" class="post-note" role="status">
        Your earlier request for this Learning Request was {{ viewerRequestStatus }}.
      </p>

      <div v-else-if="viewerRequestStatus" class="request-success" role="status">
        <strong>Request sent.</strong>
        <p>
          <template v-if="viewerRequestStatus === 'pending'">Your mentor will review it. </template>
          You can follow the outcome under
          <RouterLink :to="{ name: 'matched-mentors' }">Sent Learning Requests</RouterLink>.
        </p>
      </div>

      <p v-else-if="!isFetchedAfterMount" class="post-state" role="status">
        Checking request status...
      </p>

      <div v-else-if="canRequest" class="request-modal">
        <form
          class="request-modal__form"
          @submit.prevent="sendRequest"
        >
          <header class="request-modal__header">
            <h3 id="request-mentor-title">Request Mentor</h3>
          </header>

          <dl class="request-modal__summary">
            <div>
              <dt>Post</dt>
              <dd>{{ post.title }}</dd>
            </div>
            <div>
              <dt>Mentor</dt>
              <dd>{{ post.mentor?.name || 'CampusBridge mentor' }}</dd>
            </div>
            <div>
              <dt>Capacity (booked / total)</dt>
              <dd :class="{ 'request-modal__spots--full': isPostFull }">
                {{ spotsLabel }}
              </dd>
            </div>
          </dl>

          <p v-if="isPostFull" class="request-modal__notice" role="status">
            This session is full. No more requests can be sent for this post.
          </p>

          <template v-else>
            <label class="request-modal__label" for="mentor-request-message">
              Message <span>(Optional)</span>
            </label>
            <textarea
              id="mentor-request-message"
              v-model="requestMessage"
              class="request-modal__textarea"
              rows="4"
              maxlength="5000"
              placeholder="I would like to join your session."
            />
          </template>

          <footer class="request-modal__actions">
            <BaseButton
              type="submit"
              :disabled="isPostFull || sendRequestMutation.isPending.value"
            >
              {{ sendRequestMutation.isPending.value ? 'Sending...' : 'Send Request' }}
            </BaseButton>
          </footer>
        </form>
      </div>
    </div>
  </section>
</template>

<style scoped>
.post-details {
  display: grid;
  gap: 16px;
  color: var(--text);
}

.post-heading {
  position: sticky;
  top: 0;
  z-index: 1;
  margin: 0 var(--mentor-dialog-body-inset-negative, -22px);
}

.post-content {
  display: grid;
  gap: 16px;
}

.mentor-summary {
  display: flex;
  align-items: flex-start;
  gap: 11px;
  padding: 12px 14px;
  border: 1px solid #e9e3f7;
  border-radius: 13px;
  background: linear-gradient(160deg, #fff, #fbf8ff);
}

.mentor-summary__avatar {
  display: grid;
  width: 58px;
  height: 58px;
  flex: none;
  overflow: hidden;
  place-items: center;
  border: 1px solid #dfd5f8;
  border-radius: 50%;
  background: #f1eaff;
  color: #6335c5;
}

.mentor-summary__avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.mentor-summary__content {
  flex: 1;
  min-width: 0;
}

.mentor-summary__label {
  margin: 0;
  color: #817998;
  font-size: 10px;
  font-weight: 800;
  letter-spacing: 0.08em;
  text-transform: uppercase;
}

.mentor-summary__name {
  margin: 3px 0 0;
  font-size: 14px;
  font-weight: 750;
  overflow-wrap: anywhere;
}

.mentor-summary__bio {
  margin: 5px 0 0;
  color: var(--muted);
  font-size: 12px;
  line-height: 1.5;
  overflow-wrap: anywhere;
}

.mentor-summary__experience {
  margin: 6px 0 0;
  color: var(--muted);
  font-size: 12px;
  line-height: 1.5;
  overflow-wrap: anywhere;
  white-space: pre-wrap;
}

.mentor-summary__experience strong {
  color: var(--text);
}

.mentor-summary__academics {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(110px, 1fr));
  gap: 7px;
  margin: 10px 0 0;
}

.mentor-summary__academics div {
  min-width: 0;
  padding: 7px 9px;
  border: 1px solid #eee8fa;
  border-radius: 9px;
  background: #fdfbff;
}

.mentor-summary__academics dt {
  color: #817998;
  font-size: 9px;
  font-weight: 750;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.mentor-summary__academics dd {
  margin: 3px 0 0;
  font-size: 11px;
  font-weight: 700;
  overflow-wrap: anywhere;
}

.post-section {
  display: grid;
  gap: 7px;
}

.post-section h3 {
  margin: 0;
  font-size: 15px;
}

.post-section p {
  margin: 0;
  color: var(--muted);
  font-size: 13px;
  line-height: 1.6;
  overflow-wrap: anywhere;
  white-space: pre-wrap;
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

.post-facts {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
  gap: 9px;
  margin: 0;
}

.post-facts div {
  padding: 10px 12px;
  border: 1px solid #eee8fa;
  border-radius: 10px;
  background: #fdfbff;
}

.post-facts dt {
  color: #817998;
  font-size: 10px;
  font-weight: 750;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

.post-facts dd {
  display: flex;
  align-items: center;
  gap: 5px;
  margin: 5px 0 0;
  font-size: 12px;
  font-weight: 700;
  overflow-wrap: anywhere;
}

.slot-list {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.slot-list li {
  display: flex;
  align-items: center;
  gap: 6px;
  padding: 8px 10px;
  border: 1px solid #e9f4ef;
  border-radius: 9px;
  background: #f6fcf9;
  color: #17664f;
  font-size: 12px;
  font-weight: 650;
}

.slot-list--muted li {
  border-color: #f0ecfa;
  background: #fbfaff;
  color: #817998;
}

.past-heading {
  margin: 4px 0 0;
  color: #817998;
  font-size: 11px;
  font-weight: 800;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

.post-state,
.post-error {
  padding: 22px 14px;
  border: 1px dashed #dbd4ee;
  border-radius: 12px;
  background: #fff;
  color: #7d7694;
  text-align: center;
}

.post-state--inline {
  padding: 13px;
  border-style: solid;
  border-color: #f0ecfa;
  background: #fbfaff;
  font-size: 12px;
  font-weight: 650;
}

.post-error {
  border-color: #ffc9d0;
  background: #fff7f8;
  color: #a72b43;
  text-align: left;
}

.post-error p {
  margin: 6px 0 11px;
}

.post-note {
  margin: 0;
  color: #6335c5;
  font-size: 11px;
  text-align: center;
}

.request-modal {
  border: 1px solid #e7e0f5;
  border-radius: 16px;
  background: #fff;
  box-shadow: 0 18px 44px -26px rgba(74, 44, 140, 0.38);
}

.request-modal__form {
  display: grid;
  gap: 14px;
  padding: 18px;
  min-width: 0;
}

.request-modal__textarea {
  width: 100%;
  max-width: 100%;
  box-sizing: border-box;
  padding: 10px 11px;
  border: 1px solid #d8d1e6;
  border-radius: 10px;
  background: #fff;
  color: var(--text);
  font: inherit;
  resize: vertical;
}

.request-modal__header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.request-modal__header h3 {
  margin: 0;
  font-size: 17px;
}

.request-modal__summary {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 12px 14px;
  border: 1px solid #efebf9;
  border-radius: 12px;
  background: #faf8ff;
}

.request-modal__summary div {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 12px;
}

.request-modal__summary dt {
  color: #817998;
  font-size: 11px;
  font-weight: 800;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

.request-modal__summary dd {
  margin: 0;
  font-size: 13px;
  font-weight: 700;
  text-align: right;
  overflow-wrap: anywhere;
}

.request-modal__spots--full {
  color: #a72b43;
}

.request-modal__notice {
  margin: 0;
  padding: 10px 12px;
  border: 1px solid #ffc9d0;
  border-radius: 10px;
  background: #fff7f8;
  color: #a72b43;
  font-size: 12px;
  line-height: 1.55;
}

.request-modal__label {
  font-size: 13px;
  font-weight: 700;
}

.request-modal__label span {
  color: #817998;
  font-weight: 600;
}

.request-modal__textarea {
  width: 100%;
  padding: 10px 11px;
  border: 1px solid #d8d1e6;
  border-radius: 10px;
  background: #fff;
  color: var(--text);
  font: inherit;
  resize: vertical;
}

.request-modal__actions {
  display: flex;
  justify-content: flex-end;
  gap: 9px;
}

.post-actions {
  display: flex;
  justify-content: flex-end;
}

.request-success {
  display: grid;
  gap: 8px;
  justify-items: start;
  padding: 14px 16px;
  border: 1px solid #c8ecdd;
  border-radius: 13px;
  background: #f3fcf8;
  color: #17664f;
}

.request-success p {
  margin: 0;
  font-size: 13px;
  line-height: 1.55;
}

.request-success a {
  color: #12765a;
  font-weight: 700;
}
</style>
