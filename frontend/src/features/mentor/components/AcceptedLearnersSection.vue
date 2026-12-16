<template>
  <BaseCard as="section" padded class="panel" aria-labelledby="accepted-learners-heading">
    <div class="panel-heading">
      <div v-if="matches.length" class="heading-controls">
        <label class="sr-only" for="accepted-learner-post-filter">Filter learners by mentor post</label>
        <select id="accepted-learner-post-filter" v-model="selectedPostId">
          <option value="all">All mentor posts ({{ matches.length }})</option>
          <option v-for="post in postOptions" :key="post.id" :value="String(post.id)">
            {{ post.title }} ({{ post.count }} waiting)
          </option>
        </select>
      </div>
    </div>
    <div v-if="matches.length" class="learners-summary" aria-live="polite">
      {{ filteredMatches.length }} waiting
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
      <div v-if="visibleMatches.length" class="app-table-wrapper accepted-learners-table-wrapper">
        <div class="app-table-scroll">
          <BaseTable
            class="app-table accepted-learners-table"
            :columns="acceptedLearnerColumns"
            :column-classes="acceptedLearnerColumnClasses"
            caption="Accepted learners awaiting a mentoring session"
          >
            <template #colgroup>
              <colgroup>
                <col style="width: 55px" />
                <col style="width: 22%" />
                <col style="width: 15%" />
                <col style="width: 17%" />
                <col style="width: 24%" />
                <col style="width: 16%" />
              </colgroup>
            </template>
            <tbody>
              <template v-for="(match, index) in visibleMatches" :key="match.id">
                <tr :id="`accepted-learner-${match.id}`">
                  <td class="number-cell">{{ (currentPage - 1) * ITEMS_PER_PAGE + index + 1 }}</td>
                  <td class="accepted-topic-title">
                    {{ match.peer_learning_request?.title ?? 'Learning request' }}
                  </td>
                  <td>{{ topicName(match) }}</td>
                  <td>{{ match.peer_learning_request?.learner?.name ?? 'Learner' }}</td>
                  <td class="accepted-request-message">
                    {{ match.message ? `“${match.message}”` : '—' }}
                  </td>
                  <td class="actions-column">
                    <div class="action-buttons">
                      <BaseButton
                        size="sm"
                        :variant="actionFor(match).kind === 'view'
                          ? 'ghost'
                          : actionFor(match).kind === 'reschedule'
                            ? 'outline'
                            : 'primary'"
                        :disabled="!canAct(match)"
                        :title="actionFor(match).disabled ? actionFor(match).label : undefined"
                        @click="onAction(match)"
                      >
                        <CalendarPlus
                          v-if="actionFor(match).kind === 'schedule' || actionFor(match).kind === 'reschedule'"
                          :size="15"
                          aria-hidden="true"
                        />
                        {{ actionFor(match).label }}
                      </BaseButton>
                    </div>
                  </td>
                </tr>
                <tr
                  v-if="postStateNote(match)"
                  class="post-state-note-row"
                >
                  <td colspan="6">
                    <span
                      class="post-state-note"
                      :class="`post-state-note--${match.mentor_post?.status}`"
                    >
                      {{ postStateNote(match) }}
                    </span>
                  </td>
                </tr>
              </template>
            </tbody>
          </BaseTable>
        </div>
      </div>
      <BaseEmptyState
        v-else
        title="No learners for this post"
        description="Choose another mentor post to see learners waiting for a session."
      />
    </template>

    <BasePagination
      v-if="!loading && !error && filteredMatches.length > ITEMS_PER_PAGE"
      label="Accepted learners pagination"
      :current-page="currentPage"
      :last-page="matchesLastPage"
      :total="filteredMatches.length"
      :per-page="ITEMS_PER_PAGE"
      item-label="learners"
      :busy="loading"
      @page="currentPage = $event"
    />
  </BaseCard>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import {
  CalendarPlus,
  CalendarCheck,
  RotateCcw,
  UserRoundCheck,
} from '@lucide/vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import BaseTable from '@/components/ui/BaseTable.vue'
import { ITEMS_PER_PAGE } from '@/constants/pagination'
import { useMentorAcceptedMatches, useMentorBookings } from '../../peer-learning/queries/useMentoringBooking'
import { getPeerLearningApiErrorMessage } from '../../peer-learning/utils/apiErrorMessage'
import type { AvailableMatch, MentoringBooking } from '../../peer-learning/interfaces/mentoringBooking.interface'

const emit = defineEmits<{
  (e: 'schedule', payload: { mentorPostId: number; matchId?: number }): void
}>()
const props = defineProps<{ matches: AvailableMatch[] }>()

const router = useRouter()

const query = useMentorAcceptedMatches()
const bookingsQuery = useMentorBookings()
const selectedPostId = ref('all')
const currentPage = ref(1)
const acceptedLearnerColumns = [
  'No.',
  'Topic title',
  'Topic name',
  'Learner name',
  'Request message',
  'Actions',
] as const
const acceptedLearnerColumnClasses = ['number-column'] as const

function topicName(match: AvailableMatch): string {
  const requestTopic = match.peer_learning_request?.topic_title?.trim()
  if (requestTopic) return requestTopic

  const postTopics = match.mentor_post?.topic_titles?.filter(Boolean) ?? []
  return postTopics.length ? postTopics.join(', ') : '—'
}

const allBookings = computed<MentoringBooking[]>(() => bookingsQuery.data.value ?? [])

/**
 * Latest booking for a match, by id. The eligibility decision needs both the
 * match state and the booking state: a match that is still accepted but whose
 * proposal was declined can be rescheduled, while a cancelled match cannot be
 * scheduled at all.
 */
function latestBookingFor(match: AvailableMatch): MentoringBooking | null {
  const candidates = allBookings.value.filter((booking) => booking.peer_learning_match_id === match.id)
  if (!candidates.length) return null

  return candidates.reduce((latest, current) => (current.id > latest.id ? current : latest))
}

type MatchAction =
  | { kind: 'schedule'; label: string; disabled: false }
  | { kind: 'reschedule'; label: string; disabled: false }
  | { kind: 'view'; label: string; disabled: false }
  | { kind: 'none'; label: string; disabled: true }

/**
 * Eligibility is derived from BOTH the match state and the booking state, not
 * from the latest booking status alone, so legacy rows are handled predictably.
 *
 * - Match cancelled  -> no action (the commitment ended; a new request is needed).
 * - Match completed  -> history only.
 * - Match accepted + no booking            -> Schedule Session.
 * - Match accepted + pending/confirmed     -> View Booking (the real booking).
 * - Match accepted + latest proposal declined -> Reschedule Session.
 *
 * A legacy `accepted` match whose only booking is `cancelled` cannot be
 * rescheduled (the backend rejects any non-accepted match) so it is shown as
 * unavailable rather than offering an action that would fail.
 */
function actionFor(match: AvailableMatch): MatchAction {
  if (match.status === 'cancelled') {
    return { kind: 'none', label: 'Cancelled · new request required', disabled: true }
  }

  if (match.status === 'completed') {
    return { kind: 'none', label: 'Session completed', disabled: true }
  }

  // The learner has not acknowledged the latest arrangement. Existing bookings
  // stay manageable, but nothing new may be scheduled until they confirm.
  if (match.requires_confirmation === true) {
    return { kind: 'none', label: 'Awaiting Learner Confirmation', disabled: true }
  }

  const booking = latestBookingFor(match)

  if (booking === null) {
    // An accepted learner keeps their commitment on a paused post: pausing only
    // stops new recruitment. The archived case is the narrow legacy exception
    // for a learner accepted before the post was retired.
    return { kind: 'schedule', label: scheduleLabel(match), disabled: false }
  }

  if (booking.status === 'pending' || booking.status === 'confirmed') {
    return { kind: 'view', label: 'View Booking', disabled: false }
  }

  if (booking.status === 'rejected') {
    return { kind: 'reschedule', label: 'Reschedule Session', disabled: false }
  }

  if (booking.status === 'completed') {
    return { kind: 'none', label: 'Session completed', disabled: true }
  }

  return { kind: 'none', label: 'Cancelled · new request required', disabled: true }
}

function scheduleLabel(match: AvailableMatch): string {
  // The legacy archived case is called out so the mentor can tell it apart from
  // ordinary scheduling and knows the post is not being revived.
  return match.mentor_post?.status === 'archived'
    ? 'Continue Session'
    : 'Schedule Session'
}

/**
 * Explains a non-default post state next to the learner, so a paused or
 * retired post never looks like a broken or missing session.
 */
function postStateNote(match: AvailableMatch): string | null {
  if (match.mentor_post?.status === 'paused') {
    return 'This post is paused, so it no longer takes new learners. Your accepted session can still be scheduled.'
  }

  if (match.mentor_post?.status === 'archived') {
    return 'This post is archived. It can still fulfil the session you were already accepted for, but takes no new learners.'
  }

  return null
}

function canAct(match: AvailableMatch): boolean {
  return !actionFor(match).disabled
}

function onAction(match: AvailableMatch) {
  const action = actionFor(match)

  if (action.disabled) return

  // Viewing an existing booking must never open a new scheduling form, and a
  // mentor must never be sent to the learner's booking list. The Mentor Center
  // owns the mentor's own bookings section; the booking id is carried through so
  // the section can focus the exact row.
  if (action.kind === 'view') {
    const booking = latestBookingFor(match)
    if (booking === null) return
    void router.push({
      name: 'mentor-center',
      query: { section: 'bookings', booking: String(booking.id) },
    })
    return
  }

  if (match.mentor_post_id === null) return

  emit('schedule', { mentorPostId: match.mentor_post_id, matchId: match.id })
}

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
const filteredMatches = computed(() => selectedPostId.value === 'all'
  ? matches.value
  : matches.value.filter((match) => match.mentor_post_id === Number(selectedPostId.value)))
const matchesLastPage = computed(() =>
  Math.max(1, Math.ceil(filteredMatches.value.length / ITEMS_PER_PAGE)),
)
const visibleMatches = computed(() => {
  const start = (currentPage.value - 1) * ITEMS_PER_PAGE
  return filteredMatches.value.slice(start, start + ITEMS_PER_PAGE)
})

watch(selectedPostId, () => {
  currentPage.value = 1
}, { flush: 'sync' })

watch(filteredMatches, () => {
  if (currentPage.value > matchesLastPage.value) {
    currentPage.value = matchesLastPage.value
  }
})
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
  box-sizing: border-box;
  width: min(330px, 38vw);
  min-width: 125px;
  min-height: 36px;
  padding: 6px 9px;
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

.learners-summary {
  display: flex;
  justify-content: flex-end;
  margin: 10px 0 18px;
  color: var(--muted);
  font-size: 12px;
  font-weight: 650;
  text-align: right;
}

.error-state {
  color: var(--danger);
}

.error-state p {
  margin: 5px 0 10px;
}

.accepted-learners-table {
  min-width: 1050px;
}

.panel :deep(.accepted-learners-table td) {
  overflow-wrap: anywhere;
}

.panel :deep(.accepted-topic-title) {
  color: #302744 !important;
  font-weight: 650;
}

.panel :deep(.accepted-post-title) {
  display: block;
  margin-top: 5px;
  color: var(--muted);
  font-size: 11px;
  font-weight: 400;
}

.panel :deep(.accepted-request-message) {
  font-style: italic;
}

.panel :deep(.accepted-learners-table .post-state-note-row td) {
  padding-top: 0;
  border-bottom: 1px solid #f0edf4;
  color: #8a5a00;
  font-size: 11px;
  font-weight: 650;
}

.panel :deep(.accepted-learners-table .post-state-note--archived) {
  color: #6b6478;
}

@media (max-width: 640px) {
  .heading-controls {
    width: 100%;
    margin-left: 51px;
  }

  .heading-controls select {
    width: 100%;
    max-width: 330px;
    min-width: 125px;
  }

}

@media (max-width: 420px) {
  .heading-controls {
    align-items: stretch;
    flex-direction: column;
    margin-left: 0;
  }

}
</style>
