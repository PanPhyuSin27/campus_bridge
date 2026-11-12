<script setup lang="ts">
import { ref } from 'vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import CustomTopicPicker from './CustomTopicPicker.vue'
import type {
  CreatePeerLearningRequestPayload,
  PeerLearningMode,
} from '../interfaces/peerLearningRequest.interface'

const props = withDefaults(
  defineProps<{
    submitting?: boolean
  }>(),
  { submitting: false },
)

const emit = defineEmits<{
  submit: [payload: CreatePeerLearningRequestPayload]
}>()

const customTopicId = ref<number | null>(null)
const title = ref('')
const description = ref('')
const learningGoal = ref('')
const preferredMode = ref<PeerLearningMode>('either')
const preferredAvailability = ref('')

function submitForm() {
  if (!customTopicId.value || !title.value.trim()) return

  emit('submit', {
    custom_topic_id: customTopicId.value,
    title: title.value.trim(),
    description: description.value.trim() || null,
    learning_goal: learningGoal.value.trim() || null,
    preferred_mode: preferredMode.value,
    preferred_availability: preferredAvailability.value.trim() || null,
  })
}
</script>

<template>
  <form class="request-form" @submit.prevent="submitForm">
    <CustomTopicPicker
      v-model="customTopicId"
      :disabled="props.submitting"
    />

    <div class="form-field">
      <label class="field-label" for="request-title">Request title</label>
      <input
        id="request-title"
        v-model="title"
        class="field-control"
        type="text"
        maxlength="180"
        placeholder="What would you like to learn?"
        required
      />
    </div>

    <div class="form-field">
      <label class="field-label" for="request-description">Description</label>
      <textarea
        id="request-description"
        v-model="description"
        class="field-control"
        rows="3"
        placeholder="Add a little context for potential mentors."
      />
    </div>

    <div class="form-field">
      <label class="field-label" for="learning-goal">Learning goal</label>
      <textarea
        id="learning-goal"
        v-model="learningGoal"
        class="field-control"
        rows="2"
        placeholder="What do you hope to achieve?"
      />
    </div>

    <div class="form-row">
      <div class="form-field">
        <label class="field-label" for="preferred-mode">Preferred mode</label>
        <select
          id="preferred-mode"
          v-model="preferredMode"
          class="field-control"
        >
          <option value="either">Either</option>
          <option value="online">Online</option>
          <option value="in_person">In person</option>
        </select>
      </div>

      <div class="form-field">
        <label class="field-label" for="preferred-availability">
          Preferred availability
        </label>
        <input
          id="preferred-availability"
          v-model="preferredAvailability"
          class="field-control"
          type="text"
          placeholder="For example: weekday evenings"
        />
      </div>
    </div>

    <BaseButton
      type="submit"
      :disabled="props.submitting || !customTopicId || !title.trim()"
    >
      {{ props.submitting ? 'Creating...' : 'Create request' }}
    </BaseButton>
  </form>
</template>

<style scoped>
.request-form {
  display: grid;
  gap: 15px;
}

.form-row {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px;
}

.form-field {
  display: grid;
  gap: 6px;
}

.field-label {
  color: var(--text);
  font-size: 12px;
  font-weight: 750;
}

.field-control {
  width: 100%;
  min-height: 42px;
  padding: 9px 11px;
  border: 1px solid var(--line);
  border-radius: 10px;
  background: #fff;
  color: var(--text);
  font: inherit;
}

textarea.field-control {
  min-height: 80px;
  resize: vertical;
}

.field-control::placeholder {
  color: #9699aa;
}

.field-control:focus-visible {
  border-color: var(--purple);
  outline: 2px solid #6c2dea30;
  outline-offset: 1px;
}

@media (max-width: 560px) {
  .form-row {
    grid-template-columns: 1fr;
  }
}
</style>
