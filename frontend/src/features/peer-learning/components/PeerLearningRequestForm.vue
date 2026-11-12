<script setup lang="ts">
import { ref } from 'vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import CustomTopicPicker from './CustomTopicPicker.vue'
import type {
  CreatePeerLearningRequestPayload,
  PeerLearningRequest,
  PeerLearningMode,
} from '../interfaces/peerLearningRequest.interface'

const props = withDefaults(
  defineProps<{
    submitting?: boolean
    initialRequest?: PeerLearningRequest | null
  }>(),
  { submitting: false },
)

const emit = defineEmits<{
  submit: [payload: CreatePeerLearningRequestPayload]
  cancel: []
}>()

const initialRequest = props.initialRequest
const customTopicId = ref<number | null>(initialRequest?.custom_topic_id ?? null)
const title = ref(initialRequest?.title ?? '')
const description = ref(initialRequest?.description ?? '')
const learningGoal = ref(initialRequest?.learning_goal ?? null)
const preferredMode = ref<PeerLearningMode>(initialRequest?.preferred_mode ?? 'either')
const includeSchedule = ref(Boolean(
  initialRequest?.preferred_start_date
  || initialRequest?.preferred_end_date
  || initialRequest?.preferred_start_time
  || initialRequest?.preferred_end_time,
))
const preferredStartDate = ref(initialRequest?.preferred_start_date ?? '')
const preferredEndDate = ref(initialRequest?.preferred_end_date ?? '')
const preferredStartTime = ref(initialRequest?.preferred_start_time ?? '')
const preferredEndTime = ref(initialRequest?.preferred_end_time ?? '')
const additionalNotes = ref(initialRequest?.preferred_availability ?? '')

function toggleSchedule(): void {
  if (includeSchedule.value) return

  preferredStartDate.value = ''
  preferredEndDate.value = ''
  preferredStartTime.value = ''
  preferredEndTime.value = ''
}

function submitForm(): void {
  if (!customTopicId.value || !title.value.trim() || !description.value.trim()) return
  if (
    includeSchedule.value
    && (
      !preferredStartDate.value
      || !preferredStartTime.value
      || !preferredEndTime.value
    )
  ) return

  emit('submit', {
    custom_topic_id: customTopicId.value,
    title: title.value.trim(),
    description: description.value.trim(),
    learning_goal: learningGoal.value,
    preferred_mode: preferredMode.value,
    preferred_availability: additionalNotes.value.trim() || null,
    preferred_start_date: includeSchedule.value ? preferredStartDate.value : null,
    preferred_end_date: includeSchedule.value ? preferredEndDate.value : null,
    preferred_start_time: includeSchedule.value ? preferredStartTime.value : null,
    preferred_end_time: includeSchedule.value ? preferredEndTime.value : null,
  })
}
</script>

<template>
  <form class="request-form" @submit.prevent="submitForm">
    <section class="form-section" aria-labelledby="topic-section-title">
      <div class="section-heading">
        <span class="step-number">1</span>
        <h3 id="topic-section-title">What do you want to learn?</h3>
      </div>

      <CustomTopicPicker
        v-model="customTopicId"
        :initial-topic="initialRequest?.custom_topic"
        :disabled="props.submitting"
      />

      <div class="form-field">
        <label class="field-label" for="request-title">
          Request Title <span class="required-mark">*</span>
        </label>
        <input
          id="request-title"
          v-model="title"
          class="field-control"
          type="text"
          maxlength="180"
          placeholder="e.g. Understanding MySQL Relationships"
          required
          :disabled="props.submitting"
        />
      </div>

      <div class="form-field">
        <label class="field-label" for="request-description">
          Description <span class="required-mark">*</span>
        </label>
        <textarea
          id="request-description"
          v-model="description"
          class="field-control description-control"
          rows="4"
          placeholder="Explain your learning goals"
          required
          :disabled="props.submitting"
        />
      </div>

      <div class="form-field">
        <label class="field-label" for="preferred-mode">
          Preferred Learning Mode <span class="required-mark">*</span>
        </label>
        <select
          id="preferred-mode"
          v-model="preferredMode"
          class="field-control"
          :disabled="props.submitting"
        >
          <option value="either">Either</option>
          <option value="online">Online</option>
          <option value="in_person">In person</option>
        </select>
      </div>
    </section>

    <section class="form-section availability-section" aria-labelledby="availability-section-title">
      <div class="section-heading">
        <span class="step-number">2</span>
        <h3 id="availability-section-title">Preferred Availability <span>— optional</span></h3>
      </div>

      <label class="schedule-toggle">
        <input
          v-model="includeSchedule"
          type="checkbox"
          :disabled="props.submitting"
          @change="toggleSchedule"
        />
        <span>
          <strong>Specify preferred date and time</strong>
          <small>Leave unchecked to share without date or time constraints.</small>
        </span>
      </label>

      <div v-if="includeSchedule" class="schedule-fields">
        <div class="date-range-group">
          <div class="date-range-heading">
            <strong>Preferred date</strong>
            <span>Choose one day or a date range.</span>
          </div>
          <div class="date-range-inputs">
            <div class="form-field">
              <label class="field-label" for="preferred-start-date">Start date *</label>
              <input
                id="preferred-start-date"
                v-model="preferredStartDate"
                class="field-control"
                type="date"
                required
                :disabled="props.submitting"
              />
            </div>
            <span class="date-range-connector" aria-hidden="true">to</span>
            <div class="form-field">
              <label class="field-label optional-date-label" for="preferred-end-date">
                End date <span>Optional</span>
              </label>
              <input
                id="preferred-end-date"
                v-model="preferredEndDate"
                class="field-control"
                type="date"
                :min="preferredStartDate || undefined"
                :disabled="props.submitting"
              />
            </div>
          </div>
          <small class="field-hint">Leave the end date blank if you only want to choose one day.</small>
        </div>
        <div class="form-field">
          <label class="field-label" for="preferred-start-time">From *</label>
          <input
            id="preferred-start-time"
            v-model="preferredStartTime"
            class="field-control"
            type="time"
            required
            :disabled="props.submitting"
          />
        </div>
        <div class="form-field">
          <label class="field-label" for="preferred-end-time">To *</label>
          <input
            id="preferred-end-time"
            v-model="preferredEndTime"
            class="field-control"
            type="time"
            required
            :min="preferredStartTime || undefined"
            :disabled="props.submitting"
          />
        </div>
      </div>

      <div class="form-field">
        <label class="field-label" for="additional-notes">Additional Notes (Optional)</label>
        <textarea
          id="additional-notes"
          v-model="additionalNotes"
          class="field-control notes-control"
          rows="3"
          placeholder="Anything else your learning partner should know?"
          :disabled="props.submitting"
        />
      </div>

      <p class="availability-note">
        Without a preferred date and time, matching can focus on your topic and learning mode.
      </p>
    </section>

    <footer class="form-footer">
      <BaseButton
        type="button"
        variant="outline"
        :disabled="props.submitting"
        @click="emit('cancel')"
      >
        Cancel
      </BaseButton>
      <BaseButton
        type="submit"
        :disabled="props.submitting || !customTopicId || !title.trim() || !description.trim()"
      >
        {{ props.submitting ? 'Posting...' : 'Post Request' }}
      </BaseButton>
    </footer>
  </form>
</template>

<style scoped>
.request-form {
  display: grid;
  gap: 24px;
}

.form-section {
  display: grid;
  gap: 18px;
}

.section-heading {
  display: flex;
  min-height: 64px;
  align-items: center;
  gap: 10px;
  padding: 12px 17px;
  border-radius: 17px;
  background: #f4edff;
  color: #6231cc;
}

.section-heading h3 {
  margin: 0;
  font-size: 16px;
  font-weight: 800;
}

.section-heading h3 span {
  font-weight: 650;
}

.step-number {
  display: grid;
  flex: none;
  width: 34px;
  height: 34px;
  place-items: center;
  border-radius: 50%;
  background: #7138df;
  color: #fff;
  font-weight: 800;
}

.form-field {
  display: grid;
  gap: 7px;
}

.field-label {
  color: var(--text);
  font-size: 13px;
  font-weight: 750;
}

.required-mark {
  color: #dc4860;
}

.field-control {
  width: 100%;
  min-height: 48px;
  padding: 11px 14px;
  border: 1px solid #dcd8ef;
  border-radius: 11px;
  background: #fff;
  color: var(--text);
  font: inherit;
}

.field-control::placeholder {
  color: #9699aa;
}

.field-control:focus-visible {
  border-color: var(--purple);
  outline: 2px solid #6c2dea30;
  outline-offset: 1px;
}

textarea.field-control {
  resize: vertical;
}

.description-control {
  min-height: 115px;
}

.notes-control {
  min-height: 96px;
}

.availability-section {
  padding-top: 24px;
  border-top: 1px solid #e7e0f4;
}

.schedule-toggle {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  padding: 16px;
  border: 1px solid #e2dafa;
  border-radius: 13px;
  background: #fbfaff;
  cursor: pointer;
}

.schedule-toggle input {
  flex: none;
  width: 19px;
  height: 19px;
  margin: 1px 0 0;
  accent-color: #7138df;
}

.schedule-toggle span {
  display: grid;
  gap: 4px;
}

.schedule-toggle strong {
  color: var(--text);
  font-size: 14px;
}

.schedule-toggle small {
  color: var(--muted);
  font-size: 12px;
}

.schedule-fields {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 13px;
}

.date-range-group {
  display: grid;
  grid-column: 1 / -1;
  gap: 12px;
  min-width: 0;
  padding: 15px;
  border: 1px solid #e2dafa;
  border-radius: 13px;
  background: #fcfbff;
}

.date-range-heading {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 5px 10px;
}

.date-range-heading strong {
  color: var(--text);
  font-size: 13px;
}

.date-range-heading > span,
.field-hint {
  color: var(--muted);
  font-size: 12px;
}

.date-range-inputs {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
  align-items: end;
  gap: 12px;
  min-width: 0;
}

.date-range-connector {
  display: grid;
  width: 30px;
  height: 48px;
  place-items: center;
  color: #8a829f;
  font-size: 12px;
}

.optional-date-label {
  display: flex;
  align-items: center;
  gap: 7px;
}

.optional-date-label span {
  padding: 2px 6px;
  border-radius: 999px;
  background: #f1eaff;
  color: #7043c4;
  font-size: 10px;
  font-weight: 700;
}

.availability-note {
  margin: 0;
  padding: 14px 16px;
  border: 1px solid #b7f0d4;
  border-radius: 12px;
  background: #effcf5;
  color: #16734e;
  font-size: 12px;
  line-height: 1.55;
}

.form-footer {
  position: sticky;
  bottom: -26px;
  z-index: 3;
  display: flex;
  justify-content: flex-end;
  gap: 12px;
  margin: 0 -26px -26px;
  padding: 15px 26px;
  border-top: 1px solid #e7e0f4;
  background: #fcfbff;
}

@media (max-width: 620px) {
  .schedule-fields {
    grid-template-columns: 1fr;
  }

  .date-range-group {
    grid-column: auto;
    padding: 13px;
  }

  .date-range-inputs {
    grid-template-columns: minmax(0, 1fr);
    gap: 11px;
  }

  .date-range-connector {
    display: none;
  }

  .form-footer {
    bottom: -16px;
    margin: 0 -16px -16px;
    padding: 13px 16px;
  }
}
</style>
