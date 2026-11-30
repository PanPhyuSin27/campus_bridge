<template>
  <section class="matched-mentors" aria-labelledby="matched-mentors-title">
    <PageHero
      eyebrow="PEER LEARNING"
      title="Matched Mentors"
      title-id="matched-mentors-title"
      description="Mentors you have been matched with, your session status, and whether a session has been scheduled yet."
      :icon="Sparkles"
    />

    <BaseCard as="section" padded class="panel" aria-labelledby="matches-heading">
      <div class="panel-heading">
        <span class="heading-icon" aria-hidden="true">
          <Sparkles :size="20" />
        </span>
        <div>
          <h2 id="matches-heading">My mentor matches</h2>
          <p>Accepted and completed matches with your mentors.</p>
        </div>
        <span v-if="matches.length" class="total-count">{{ matches.length }} total</span>
      </div>

      <BaseEmptyState
        v-if="loading"
        title="Loading matches..."
        description="Your mentor matches will appear here shortly."
      />

      <div v-else-if="error" class="error-state" role="alert">
        <strong>Mentor matches could not be loaded.</strong>
        <p>{{ loadErrorMessage }}</p>
        <BaseButton variant="outline" size="sm" @click="refetch">
          <RotateCcw :size="15" aria-hidden="true" />
          Try again
        </BaseButton>
      </div>

      <BaseEmptyState
        v-else-if="!matches.length"
        title="No mentor matches yet"
        description="When a mentor accepts your request, they will appear here."
      >
        <template #icon><Sparkles :size="38" /></template>
        <template #action>
          <BaseButton size="sm" @click="goToFindMentors">Find Mentors</BaseButton>
        </template>
      </BaseEmptyState>

      <ul v-else class="match-list">
        <li v-for="match in matches" :key="match.id" class="match-card">
          <div class="match-card-top">
            <div class="mentor-identity">
              <span class="mentor-avatar" :class="{ 'mentor-avatar--empty': !match.mentor?.avatar_url }">
                <img
                  v-if="match.mentor?.avatar_url"
                  :src="match.mentor.avatar_url"
                  :alt="match.mentor.name"
                />
                <span v-else aria-hidden="true">{{ initials(match.mentor?.name) }}</span>
              </span>
              <div class="mentor-copy">
                <span class="mentor-name">{{ match.mentor?.name ?? 'Mentor' }}</span>
                <span class="mentor-topic">
                  {{ match.mentor_post?.title ?? 'Mentoring session' }}
                  <template v-if="match.topic_title"> · {{ match.topic_title }}</template>
                </span>
              </div>
            </div>
            <span class="status-badge" :class="`status-badge--${match.status}`">
              {{ match.status }}
            </span>
          </div>

          <dl class="match-meta">
            <div class="match-meta-item">
              <dt><CalendarCheck :size="14" aria-hidden="true" /> Booking</dt>
              <dd>
                <template v-if="match.booking">
                  <span class="status-badge status-badge--sm" :class="`status-badge--${match.booking.status}`">
                    {{ match.booking.status }}
                  </span>
                  <span class="match-meta-sub">{{ formatDateTime(match.booking.scheduled_at) }}</span>
                </template>
                <template v-else>No booking yet</template>
              </dd>
            </div>
            <div class="match-meta-item">
              <dt><Clock3 :size="14" aria-hidden="true" /> Status</dt>
              <dd>
                <span v-if="match.awaiting_scheduling" class="awaiting-chip">
                  Awaiting scheduling
                </span>
                <template v-else-if="match.status === 'completed'">Session completed</template>
                <template v-else>Match {{ match.status }}</template>
              </dd>
            </div>
          </dl>

          <div class="match-card-actions">
            <BaseButton
              v-if="match.booking"
              size="sm"
              @click="goToBookings"
            >
              <CalendarDays :size="15" aria-hidden="true" />
              View Booking
            </BaseButton>
            <span v-else-if="match.status === 'accepted'" class="awaiting-label">
              Your mentor will propose a session soon.
            </span>
            <span v-else-if="match.status === 'completed'" class="awaiting-label">
              This mentoring match is complete.
            </span>
          </div>
        </li>
      </ul>
    </BaseCard>
  </section>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import {
  CalendarCheck,
  CalendarDays,
  Clock3,
  RotateCcw,
  Sparkles,
} from '@lucide/vue'
import PageHero from '@/components/layout/PageHero.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import { useLearnerMatches } from '../queries/useMentoringBooking'
import { getPeerLearningApiErrorMessage } from '../utils/apiErrorMessage'
import type { LearnerMatch } from '../interfaces/mentoringBooking.interface'

const router = useRouter()
const query = useLearnerMatches()

const matches = computed<LearnerMatch[]>(() => query.data.value ?? [])
const loading = computed(() => query.isPending.value)
const error = computed(() => query.isError.value)

const loadErrorMessage = computed(() =>
  getPeerLearningApiErrorMessage(query.error.value, 'load your mentor matches'),
)

function refetch() {
  void query.refetch()
}

function goToBookings() {
  void router.push({ name: 'peer-learning-bookings' })
}

function goToFindMentors() {
  void router.push({ name: 'find-mentors' })
}

function initials(name?: string): string {
  if (!name) return '?'
  return name
    .split(' ')
    .map((part) => part.charAt(0))
    .join('')
    .slice(0, 2)
    .toUpperCase()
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
</script>

<style scoped>
.matched-mentors {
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

.match-list {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 15px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.match-card {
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

.match-card-top {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px;
}

.mentor-identity {
  display: flex;
  align-items: center;
  gap: 11px;
  min-width: 0;
}

.mentor-avatar {
  display: grid;
  flex: none;
  width: 42px;
  height: 42px;
  place-items: center;
  overflow: hidden;
  border-radius: 50%;
  background: #ede6ff;
  color: #6541bb;
  font-size: 14px;
  font-weight: 800;
}

.mentor-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.mentor-avatar--empty {
  background: #f3edff;
}

.mentor-copy {
  min-width: 0;
}

.mentor-name {
  display: block;
  font-size: 14px;
  font-weight: 700;
  overflow-wrap: anywhere;
}

.mentor-topic {
  display: block;
  margin-top: 2px;
  color: var(--muted);
  font-size: 12px;
  overflow-wrap: anywhere;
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

.status-badge--sm {
  padding: 2px 8px;
  font-size: 10px;
}

.status-badge--accepted {
  background: #e7f0ff;
  color: #1f5fbf;
}

.status-badge--completed {
  background: #e9f7f1;
  color: #197b5d;
}

.status-badge--pending {
  background: #fff6e5;
  color: #9a6a00;
}

.status-badge--confirmed {
  background: #e9f7f1;
  color: #197b5d;
}

.status-badge--rejected,
.status-badge--cancelled {
  background: #fff1f3;
  color: #b43a52;
}

.match-meta {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px;
  margin: 0;
  padding-top: 11px;
  border-top: 1px solid #f0ecfa;
}

.match-meta-item {
  min-width: 0;
}

.match-meta-item dt {
  display: flex;
  align-items: center;
  gap: 5px;
  color: var(--muted);
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

.match-meta-item dd {
  margin: 5px 0 0;
  font-size: 13px;
  overflow-wrap: anywhere;
}

.match-meta-sub {
  display: inline-block;
  margin-left: 6px;
  color: var(--muted);
  font-size: 11px;
}

.awaiting-chip {
  display: inline-flex;
  align-items: center;
  padding: 3px 9px;
  border-radius: 999px;
  background: #fff6e5;
  color: #9a6a00;
  font-size: 11px;
  font-weight: 700;
}

.match-card-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin-top: auto;
  padding-top: 11px;
  border-top: 1px solid #f0ecfa;
}

.awaiting-label {
  color: var(--muted);
  font-size: 12px;
}

@media (max-width: 760px) {
  .match-list {
    grid-template-columns: 1fr;
  }

  .match-meta {
    grid-template-columns: 1fr;
  }
}
</style>