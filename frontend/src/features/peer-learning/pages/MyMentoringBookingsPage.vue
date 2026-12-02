<template>
  <section class="my-bookings" aria-labelledby="my-bookings-title">
    <PageHero
      title="My Mentoring Bookings"
      title-id="my-bookings-title"
      description="Review the mentoring sessions you have been invited to, confirm your place, and join your meetings."
      :icon="CalendarDays"
    />

    <BaseCard as="section" padded class="panel" aria-labelledby="bookings-heading">
      <div class="panel-heading">
        <span class="heading-icon" aria-hidden="true">
          <CalendarDays :size="20" />
        </span>
        <div>
          <h2 id="bookings-heading">My bookings</h2>
          <p>Sessions proposed by your mentors.</p>
        </div>
        <span v-if="bookings.length" class="total-count">{{ bookings.length }} total</span>
      </div>

      <BaseEmptyState
        v-if="loading"
        title="Loading bookings..."
        description="Your mentoring bookings will appear here shortly."
      />

      <div v-else-if="error" class="error-state" role="alert">
        <strong>Mentoring bookings could not be loaded.</strong>
        <p>{{ loadErrorMessage }}</p>
        <BaseButton variant="outline" size="sm" @click="refetch">
          <RotateCcw :size="15" aria-hidden="true" />
          Try again
        </BaseButton>
      </div>

      <BaseEmptyState
        v-else-if="!bookings.length"
        title="No bookings yet"
        description="When a mentor proposes a session, it will appear here for you to confirm."
      >
        <template #icon><CalendarDays :size="38" /></template>
      </BaseEmptyState>

      <ul v-else class="booking-list">
        <li v-for="booking in bookings" :key="booking.id" class="booking-card">
          <div class="booking-card-top">
            <div class="booking-topic">
              <span class="booking-topic-title">{{ booking.mentor_post?.title ?? 'Mentoring session' }}</span>
              <span class="booking-mentor">with {{ booking.mentor?.name ?? 'your mentor' }}</span>
            </div>
            <span class="status-badge" :class="`status-badge--${booking.status}`">
              {{ booking.status }}
            </span>
          </div>

          <dl class="booking-meta">
            <div class="booking-meta-item">
              <dt><CalendarDays :size="14" aria-hidden="true" /> Date</dt>
              <dd>{{ formatDateTime(booking.scheduled_at) }}</dd>
            </div>
            <div class="booking-meta-item">
              <dt><Clock3 :size="14" aria-hidden="true" /> Duration</dt>
              <dd>{{ booking.duration_minutes }} minutes</dd>
            </div>
            <div class="booking-meta-item">
              <dt><MapPin :size="14" aria-hidden="true" /> Mode</dt>
              <dd>{{ formatMode(booking.mode) }}</dd>
            </div>
          </dl>

          <div class="booking-card-actions">
            <template v-if="booking.status === 'pending'">
              <BaseButton
                size="sm"
                :disabled="isPending"
                @click="onConfirm(booking.id)"
              >
                {{ pendingId === booking.id ? 'Confirming...' : 'Confirm' }}
              </BaseButton>
              <BaseButton
                size="sm"
                variant="outline"
                :disabled="isPending"
                @click="onReject(booking.id)"
              >
                Decline Session
              </BaseButton>
            </template>

            <BaseButton
              v-if="booking.status === 'pending' || booking.status === 'confirmed'"
              size="sm"
              variant="danger"
              :disabled="isPending"
              @click="onCancel(booking.id)"
            >
              Cancel Booking
            </BaseButton>

            <a
              v-if="booking.status === 'confirmed' && booking.mode === 'online' && booking.location_or_link"
              class="join-link"
              :href="booking.location_or_link"
              target="_blank"
              rel="noopener noreferrer"
            >
              <Video :size="15" aria-hidden="true" />
              Join Meeting
            </a>

            <span
              v-if="booking.status === 'confirmed' && booking.mode === 'in_person' && booking.location_or_link"
              class="location-chip"
            >
              <MapPin :size="15" aria-hidden="true" />
              {{ booking.location_or_link }}
            </span>

            <p v-if="closedHint(booking.status)" class="closed-hint">
              {{ closedHint(booking.status) }}
            </p>
          </div>
        </li>
      </ul>
    </BaseCard>

    <ConfirmDialog
      :open="confirmDialogOpen"
      :title="confirmDialogTitle"
      :message="confirmDialogMessage"
      :confirm-label="confirmDialogConfirmLabel"
      :cancel-label="confirmDialogCancelLabel"
      confirm-variant="danger"
      :busy="isPending"
      @confirm="onConfirmDialog"
      @cancel="onCancelDialog"
    />
  </section>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import {
  CalendarDays,
  Clock3,
  MapPin,
  RotateCcw,
  Video,
} from '@lucide/vue'
import PageHero from '@/components/layout/PageHero.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import {
  useLearnerBookings,
  useConfirmBooking,
  useRejectBooking,
  useCancelBooking,
} from '../queries/useMentoringBooking'
import { getPeerLearningApiErrorMessage } from '../utils/apiErrorMessage'
import { sortBookingsByLatestActivity } from '../utils/sortBookingsByLatestActivity'
import type { BookingStatus, MentoringBooking } from '../interfaces/mentoringBooking.interface'

const query = useLearnerBookings()
const confirm = useConfirmBooking()
const reject = useRejectBooking()
const cancel = useCancelBooking()

const pendingId = ref<number | null>(null)

/** Which confirmation the learner is currently answering, if any. */
const pendingAction = ref<{ id: number; action: 'reject' | 'cancel' } | null>(null)

const confirmDialogOpen = computed(() => pendingAction.value !== null)
const confirmDialogIsCancel = computed(() => pendingAction.value?.action === 'cancel')
const confirmDialogTitle = computed(() => (
  confirmDialogIsCancel.value ? 'Cancel Mentoring Booking?' : 'Decline Proposed Session?'
))
const confirmDialogMessage = computed(() => (
  confirmDialogIsCancel.value
    ? 'This will cancel the mentoring booking and its associated request. '
      + 'Neither party will be able to reschedule it. '
      + 'Other participants\' bookings will not be affected.'
    : 'Your mentoring request will remain accepted. '
      + 'Your mentor can propose another session time.'
))
const confirmDialogConfirmLabel = computed(() => (
  confirmDialogIsCancel.value ? 'Cancel Booking' : 'Decline Session'
))
const confirmDialogCancelLabel = computed(() => (
  confirmDialogIsCancel.value ? 'Keep Booking' : 'Go Back'
))

const bookings = computed<MentoringBooking[]>(() =>
  sortBookingsByLatestActivity(query.data.value ?? []),
)
const loading = computed(() => query.isPending.value)
const error = computed(() => query.isError.value)
const isPending = computed(() => pendingId.value !== null)

const loadErrorMessage = computed(() =>
  getPeerLearningApiErrorMessage(query.error.value, 'load your mentoring bookings'),
)

function refetch() {
  void query.refetch()
}

function formatDateTime(value: string): string {
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return 'Not available'

  return new Intl.DateTimeFormat('en-US', {
    timeZone: 'Asia/Yangon',
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(date)
}

function formatMode(mode: string): string {
  return mode === 'in_person' ? 'In person' : 'Online'
}

/** Explains why a closed booking shows no actions. */
function closedHint(status: BookingStatus): string {
  switch (status) {
    case 'rejected':
      return 'This proposal was declined. Your mentor can propose a new time from Matched Mentors.'
    case 'cancelled':
      return 'This session was cancelled. Your mentor can propose a new time from Matched Mentors.'
    case 'completed':
      return 'This session is complete.'
    case 'no_show':
      return 'This session was marked as a no-show.'
    default:
      return ''
  }
}

function runMutation(
  id: number,
  action: 'confirm' | 'reject' | 'cancel',
) {
  if (pendingId.value !== null) return

  // Confirming needs no confirmation step. Declining and cancelling do, and
  // their dialog is only shown here; the mutation runs from onConfirm.
  if (action !== 'confirm') {
    pendingAction.value = { id, action }
    return
  }

  pendingId.value = id
  confirm.mutate(id, {
    onSettled: () => {
      pendingId.value = null
    },
  })
}

/** Dialog confirmed: perform the mutation. Dismissal never reaches here. */
function onConfirmDialog() {
  const action = pendingAction.value
  if (action === null || pendingId.value !== null) return

  pendingAction.value = null
  pendingId.value = action.id

  const mutation = action.action === 'reject' ? reject : cancel
  mutation.mutate(action.id, {
    onSettled: () => {
      pendingId.value = null
    },
  })
}

/** Dialog dismissed: no mutation is performed. */
function onCancelDialog() {
  if (pendingId.value !== null) return
  pendingAction.value = null
}

function onConfirm(id: number) {
  runMutation(id, 'confirm')
}

function onReject(id: number) {
  runMutation(id, 'reject')
}

function onCancel(id: number) {
  runMutation(id, 'cancel')
}
</script>

<style scoped>
.my-bookings {
  display: grid;
  gap: 18px;
  color: var(--text);
}

.panel {
  min-width: 0;
}

.panel-heading {
  display: flex;
  align-items: center;
  gap: 11px;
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

.total-count {
  margin-left: auto;
  padding: 4px 9px;
  border-radius: 999px;
  background: #f6f3ff;
  color: #6541bb;
  font-size: 11px;
  font-weight: 700;
  white-space: nowrap;
}

.error-state {
  color: var(--danger);
}

.error-state p {
  margin: 5px 0 10px;
}

.booking-list {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 15px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.booking-card {
  display: flex;
  flex-direction: column;
  gap: 13px;
  min-width: 0;
  padding: 18px;
  border: 1px solid #e9e3f7;
  border-radius: 15px;
  background: linear-gradient(160deg, #fff, #fcfaff);
  box-shadow: 0 7px 20px #2617480a;
}

.booking-card-top {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px;
}

.booking-topic {
  min-width: 0;
}

.booking-topic-title {
  display: block;
  font-size: 14px;
  font-weight: 700;
  overflow-wrap: anywhere;
}

.booking-mentor {
  display: block;
  margin-top: 2px;
  color: var(--muted);
  font-size: 12px;
}

.status-badge {
  padding: 4px 9px;
  border-radius: 999px;
  background: #f3edff;
  color: #6541bb;
  font-size: 11px;
  font-weight: 750;
  text-transform: capitalize;
  white-space: nowrap;
}

.status-badge--confirmed {
  background: #e9f7f1;
  color: #197b5d;
}

.status-badge--completed {
  background: #e7f0ff;
  color: #1f5fbf;
}

.status-badge--rejected,
.status-badge--cancelled {
  background: #fff1f3;
  color: #b43a52;
}

.status-badge--no_show {
  background: #f0eff5;
  color: #77718f;
}

.booking-meta {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 10px;
  margin: 0;
  padding-top: 11px;
  border-top: 1px solid #f0ecfa;
}

.booking-meta-item {
  min-width: 0;
}

.booking-meta-item dt {
  display: flex;
  align-items: center;
  gap: 5px;
  color: var(--muted);
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

.booking-meta-item dd {
  margin: 5px 0 0;
  font-size: 13px;
  overflow-wrap: anywhere;
}

.booking-card-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin-top: auto;
  padding-top: 11px;
  border-top: 1px solid #f0ecfa;
}

.join-link {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 7px 12px;
  border-radius: 9px;
  background: #197b5d;
  color: #fff;
  font-size: 13px;
  font-weight: 700;
  text-decoration: none;
}

.location-chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 7px 12px;
  border: 1px solid #e9e3f7;
  border-radius: 9px;
  background: #fff;
  color: var(--text);
  font-size: 13px;
  overflow-wrap: anywhere;
}

.closed-hint {
  flex-basis: 100%;
  margin: 0;
  color: var(--muted);
  font-size: 12px;
}

@media (max-width: 760px) {
  .booking-list {
    grid-template-columns: 1fr;
  }

  .booking-meta {
    grid-template-columns: 1fr;
  }
}
</style>
