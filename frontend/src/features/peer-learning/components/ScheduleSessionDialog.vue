<template>
  <dialog ref="dialog" class="booking-dialog" aria-labelledby="schedule-session-title" @close="close" @cancel.prevent="close">
    <section class="dialog-shell">
      <header class="dialog-heading">
        <h2 id="schedule-session-title">Schedule Session</h2>
        <BaseButton variant="ghost" @click="close">Close</BaseButton>
      </header>
      <div class="dialog-content">
        <div v-if="matchesLoading">Loading accepted learners...</div>
        <div v-else-if="matches.length === 0">No accepted learners available.</div>
        <template v-else>
          <div class="form-field">
            <label class="field-label">Accepted learners</label>
            <div v-for="m in matches" :key="m.id" class="learner-row">
              <label>
                <input type="checkbox" :value="m.id" v-model="selectedMatchIds" />
                {{ m.peer_learning_request?.learner?.name ?? 'Learner' }}
              </label>
            </div>
          </div>
          <div class="form-grid">
            <div class="form-field">
              <label class="field-label">Date</label>
              <input v-model="date" type="date" class="field-control" />
            </div>
            <div class="form-field">
              <label class="field-label">Start time</label>
              <input v-model="startTime" type="time" class="field-control" />
            </div>
            <div class="form-field">
              <label class="field-label">Duration (min)</label>
              <input v-model.number="duration" type="number" class="field-control" />
            </div>
            <div class="form-field">
              <label class="field-label">Mode</label>
              <select v-model="mode" class="field-control">
                <option value="online">Online</option>
                <option value="in_person">In person</option>
              </select>
            </div>
          </div>
          <p v-if="propose.isError.value" class="error-message" role="alert">
            {{ (propose.error.value as Error)?.message || 'Failed to propose session.' }}
          </p>
          <div class="dialog-actions">
            <BaseButton variant="outline" @click="close">Cancel</BaseButton>
            <BaseButton
              :disabled="propose.isPending.value || selectedMatchIds.length === 0 || !date || !startTime"
              @click="submit"
            >
              {{ propose.isPending.value ? 'Proposing...' : 'Propose' }}
            </BaseButton>
          </div>
        </template>
      </div>
    </section>
  </dialog>
</template>
<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import { useAvailableMatches, useProposeMentoringSession } from '../queries/useMentoringBooking'

const props = defineProps<{ mentorPostId: number | null; open?: boolean }>()
const emit = defineEmits<{ (e: 'close'): void }>()

const dialog = ref<HTMLDialogElement | null>(null)
onMounted(() => { dialog.value?.showModal() })
const selectedMatchIds = ref<number[]>([])
const date = ref('')
const startTime = ref('')
const duration = ref<number>(60)
const mode = ref<'online' | 'in_person'>('online')

const matchesQuery = useAvailableMatches(() => props.mentorPostId)
const matches = computed(() => matchesQuery.data.value ?? [])
const matchesLoading = computed(() => matchesQuery.isPending.value)
const propose = useProposeMentoringSession()

function close() { emit('close') }
function submit() {
  if (!props.mentorPostId || selectedMatchIds.value.length === 0 || !date.value || !startTime.value) return
  const scheduled_at = new Date(`${date.value}T${startTime.value}:00+06:30`).toISOString()
  propose.mutate({ matchId: selectedMatchIds.value[0] as number, payload: { match_ids: selectedMatchIds.value, scheduled_at, duration_minutes: duration.value, mode: mode.value } }, {
    onSuccess: () => close(),
  })
}
</script>
<style scoped>
.booking-dialog { position: fixed; inset: 0; margin: auto; }
.dialog-shell { background: #fff; padding: 16px; border-radius: 12px; }
.form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.field-label { font-weight: 600; font-size: 13px; }
.field-control { width: 100%; min-height: 38px; }
.learner-row { margin: 4px 0; }
.dialog-actions { display: flex; gap: 8px; justify-content: flex-end; margin-top: 12px; }
</style>
