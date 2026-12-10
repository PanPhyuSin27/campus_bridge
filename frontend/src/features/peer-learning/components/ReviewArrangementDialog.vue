<script setup lang="ts">
import BaseTable from '@/components/ui/BaseTable.vue'
import { computed } from 'vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import type { ArrangementSlot, ArrangementSummary, LearnerMatch } from '../interfaces/mentoringBooking.interface'

const props = withDefaults(
  defineProps<{
    open: boolean
    match: LearnerMatch | null
    busy?: boolean
    mentorName?: string
    notice?: string
  }>(),
  { busy: false, mentorName: 'Your mentor', notice: '' },
)

const emit = defineEmits<{
  confirm: []
  cancelRequest: []
  close: []
}>()

function formatDate(value: string | null): string {
  if (!value) return 'Not specified'
  const [year, month, day] = value.split('-')
  return `${month}/${day}/${year}`
}

function formatTime(value: string | null): string {
  return value ? value.slice(0, 5) : ''
}

function formatMode(mode: string | null): string {
  if (!mode) return 'Not specified'
  if (mode === 'in_person') return 'In person'
  if (mode === 'online') return 'Online'
  if (mode === 'both') return 'Online or in person'
  return mode
}

function describeSlot(slot: ArrangementSlot): string {
  const date = slot.start_date === slot.end_date
    ? formatDate(slot.start_date)
    : `${formatDate(slot.start_date)} to ${formatDate(slot.end_date)}`

  return `${date} · ${formatTime(slot.start_time)}–${formatTime(slot.end_time)}`
}

const acknowledged = computed<ArrangementSummary | null>(() => props.match?.confirmed_arrangement ?? null)
const latest = computed<ArrangementSummary | null>(() => props.match?.current_arrangement ?? null)
const hasActiveBooking = computed(() => {
  const status = props.match?.booking?.status

  return status === 'pending' || status === 'confirmed'
})

/** Only the parts that genuinely differ are shown. */
const differences = computed(() => {
  const before = acknowledged.value
  const after = latest.value

  if (!before || !after) return []

  const rows: Array<{ label: string; previous: string; updated: string }> = []

  const beforeSlots = before.availability.map(describeSlot)
  const afterSlots = after.availability.map(describeSlot)

  if (beforeSlots.join('|') !== afterSlots.join('|')) {
    rows.push({
      label: 'Availability',
      previous: beforeSlots.join('; ') || 'None',
      updated: afterSlots.join('; ') || 'None',
    })
  }

  if (before.teaching_mode !== after.teaching_mode) {
    rows.push({
      label: 'Learning mode',
      previous: formatMode(before.teaching_mode),
      updated: formatMode(after.teaching_mode),
    })
  }

  if (before.meeting_platform !== after.meeting_platform) {
    // The link itself is never rendered; this is a safe summary only.
    rows.push({
      label: 'Meeting arrangements',
      previous: before.meeting_platform ?? 'Not specified',
      updated: after.meeting_platform ?? 'Not specified',
    })
  } else if (after.meeting_arrangements_changed) {
    // Same platform, different private join link. Only a boolean crosses the API.
    rows.push({
      label: 'Meeting arrangements',
      previous: 'Previous join details',
      updated: 'Join details were updated',
    })
  }

  if (before.campus_location_id !== after.campus_location_id) {
    rows.push({
      label: 'Campus location',
      previous: before.campus_location_id ? `Location #${before.campus_location_id}` : 'Not specified',
      updated: after.campus_location_id ? `Location #${after.campus_location_id}` : 'Not specified',
    })
  }

  return rows
})
</script>

<template>
  <dialog v-if="props.open" class="review-dialog" open aria-labelledby="review-dialog-title">
    <section class="dialog-shell">
      <header class="dialog-heading">
        <div>
          <p class="dialog-eyebrow">MENTOR POST UPDATED</p>
          <h2 id="review-dialog-title">Review Changes</h2>
        </div>
      </header>

      <div class="dialog-content">
        <p v-if="props.notice" class="stale-notice" role="alert">
          {{ props.notice }}
        </p>

        <dl class="meta">
          <div>
            <dt>Post</dt>
            <dd>{{ props.match?.mentor_post?.title ?? 'Mentoring session' }}</dd>
          </div>
          <div>
            <dt>Mentor</dt>
            <dd>{{ props.mentorName }}</dd>
          </div>
        </dl>

        <p v-if="!differences.length" class="empty">
          No meaningful changes are pending, but the mentor has updated this post.
        </p>

        <BaseTable caption="Arrangement changes" v-else class="diff-table">
          <thead>
            <tr>
              <th scope="col">What changed</th>
              <th scope="col">Last acknowledged</th>
              <th scope="col">Latest</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in differences" :key="row.label">
              <th scope="row">{{ row.label }}</th>
              <td>{{ row.previous }}</td>
              <td>{{ row.updated }}</td>
            </tr>
          </tbody>
        </BaseTable>

        <p class="note">
          Confirming these changes does not modify your existing bookings.
        </p>
        <p class="note">
          Confirming keeps your request active with the same status. You can still
          cancel the request if the new arrangements no longer suit you.
        </p>
        <p v-if="hasActiveBooking" class="note note--warning">
          If you cancel this request, your active booking for this mentor will also be
          cancelled and the occupied capacity released.
        </p>

        <div class="actions">
          <BaseButton variant="ghost" :disabled="props.busy" @click="emit('close')">
            Go Back
          </BaseButton>
          <BaseButton
            variant="danger"
            :disabled="props.busy"
            @click="emit('cancelRequest')"
          >
            Cancel Request
          </BaseButton>
          <BaseButton
            :disabled="props.busy"
            @click="emit('confirm')"
          >
            {{ props.busy ? 'Confirming...' : 'Confirm Changes' }}
          </BaseButton>
        </div>
      </div>
    </section>
  </dialog>
</template>

<style scoped>
.review-dialog {
  position: fixed;
  inset: 0;
  z-index: 1100;
  display: flex;
  align-items: center;
  justify-content: center;
  width: 100%;
  height: 100%;
  max-width: 100%;
  max-height: 100%;
  margin: 0;
  padding: 16px;
  border: 0;
  background: rgb(31 20 52 / 48%);
  overflow: auto;
}

.dialog-shell {
  display: grid;
  width: min(640px, 100%);
  overflow: hidden;
  border: 1px solid #e7ddff;
  border-radius: 16px;
  background: #fff;
  box-shadow: 0 24px 50px rgb(54 32 96 / 20%);
}

.dialog-heading {
  padding: 18px 22px;
  background: linear-gradient(105deg, #f3edff, #e6ddff);
}

.dialog-eyebrow {
  margin: 0 0 4px;
  color: #6939d2;
  font-size: 11px;
  font-weight: 850;
  letter-spacing: 0.13em;
}

.dialog-heading h2 {
  margin: 0;
  font-size: 20px;
}

.dialog-content {
  display: grid;
  gap: 14px;
  padding: 20px 22px;
}

.meta {
  display: grid;
  gap: 8px;
  margin: 0;
}

.meta > div {
  display: flex;
  gap: 10px;
}

.meta dt {
  min-width: 70px;
  color: var(--muted);
  font-size: 12px;
  font-weight: 750;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

.meta dd {
  margin: 0;
  font-size: 13px;
  overflow-wrap: anywhere;
}

.diff-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 13px;
}

.diff-table th,
.diff-table td {
  padding: 9px 10px;
  border: 1px solid #ece7f6;
  text-align: left;
  vertical-align: top;
  overflow-wrap: anywhere;
}

.diff-table thead th {
  background: #faf8ff;
  color: #6335c5;
  font-size: 11px;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

.diff-table tbody th {
  color: var(--muted);
  font-weight: 750;
}

.stale-notice {
  margin: 0;
  padding: 10px 12px;
  border: 1px solid #f0dcae;
  border-radius: 10px;
  background: #fffaf0;
  color: #8a6100;
  font-size: 12px;
  font-weight: 600;
  line-height: 1.5;
}

.note,
.empty {
  margin: 0;
  color: var(--muted);
  font-size: 12px;
  line-height: 1.55;
}

.note--warning {
  padding: 10px 12px;
  border: 1px solid #f3d1d7;
  border-radius: 10px;
  background: #fff7f8;
  color: #9b3347;
  font-weight: 600;
}

.actions {
  display: flex;
  justify-content: flex-end;
  flex-wrap: wrap;
  gap: 10px;
  margin-top: 4px;
}
</style>
