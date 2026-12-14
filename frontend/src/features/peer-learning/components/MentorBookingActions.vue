<script setup lang="ts">
import { CalendarPlus, Clock3, MapPin, Video } from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import type { MentoringBooking } from '../interfaces/mentoringBooking.interface'

defineProps<{
  booking: MentoringBooking
  busy: boolean
  canComplete: boolean
  completionHint: string
}>()

const emit = defineEmits<{
  cancel: []
  complete: []
  reschedule: []
}>()
</script>

<template>
  <div class="booking-card-actions">
    <BaseButton
      v-if="booking.status === 'pending' || booking.status === 'confirmed'"
      size="sm"
      variant="danger"
      :disabled="busy"
      @click="emit('cancel')"
    >
      Cancel Booking
    </BaseButton>
    <BaseButton
      v-if="booking.status === 'confirmed'"
      size="sm"
      :disabled="busy || !canComplete"
      :title="canComplete ? 'Mark this session as completed' : completionHint"
      @click="emit('complete')"
    >
      Complete
    </BaseButton>
    <BaseButton
      v-if="booking.status === 'rejected' && booking.mentor_post !== null"
      size="sm"
      variant="outline"
      :disabled="busy"
      @click="emit('reschedule')"
    >
      <CalendarPlus :size="15" aria-hidden="true" />
      Reschedule
    </BaseButton>

    <a
      v-if="booking.status === 'confirmed' && booking.mode === 'online' && booking.location_or_link"
      class="join-link"
      :href="booking.location_or_link"
      target="_blank"
      rel="noopener noreferrer"
    >
      <Video :size="15" aria-hidden="true" />
      Meeting Link
    </a>
    <span
      v-if="booking.status === 'confirmed' && booking.mode === 'in_person' && booking.location_or_link"
      class="location-chip"
    >
      <MapPin :size="15" aria-hidden="true" />
      {{ booking.location_or_link }}
    </span>
  </div>

  <p v-if="booking.status === 'confirmed'" class="completion-hint">
    <Clock3 :size="13" aria-hidden="true" />
    {{ completionHint }}
  </p>
</template>

<style scoped>
.booking-card-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin-top: auto;
  padding-top: 11px;
  border-top: 1px solid #f0ecfa;
}

.completion-hint {
  display: flex;
  align-items: center;
  gap: 5px;
  margin: 0;
  color: var(--muted);
  font-size: 12px;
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
</style>
