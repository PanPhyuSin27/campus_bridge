<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Plus, X } from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import { addMinutesToTime } from '@/utils/time'
import CustomTopicPicker from './CustomTopicPicker.vue'
import type {
  CreatePeerLearningRequestPayload,
  PeerLearningRequest,
  PeerLearningMode,
} from '../interfaces/peerLearningRequest.interface'
import { useSubjectOfferings } from '../queries/useSubjectOfferings'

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
const topicSource = ref<'subject_offering' | 'custom_topic'>(
  initialRequest?.custom_topic_id && !initialRequest.subject_offering_id
    ? 'custom_topic'
    : 'subject_offering',
)
const subjectOfferingId = ref<number | null>(
  initialRequest?.subject_offering_id ?? null,
)
const academicYearId = ref<number | null>(null)
const yearLevelId = ref<number | null>(null)
const majorId = ref<number | null>(null)
const semesterId = ref<number | null>(null)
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
const preferredStartDate = ref(initialRequest?.preferred_start_date ?? getTodayDateString())
const preferredEndDate = ref(initialRequest?.preferred_end_date ?? '')
const startDefault = initialRequest?.preferred_start_time ?? getCurrentTimeString()
const preferredStartTime = ref(startDefault)
const preferredEndTime = ref(
  initialRequest?.preferred_end_time ?? addMinutesToTime(startDefault, 30) ?? startDefault,
)
const additionalNotes = ref(initialRequest?.preferred_availability ?? '')


const {
  data: subjectOfferingPage,
  isPending: isSubjectOfferingsPending,
  isError: isSubjectOfferingsError,
} = useSubjectOfferings()

const subjectOfferings = computed(() => subjectOfferingPage.value?.data ?? [])
const filteredSubjectOfferings = computed(() => subjectOfferings.value.filter((offering) => (
  (!academicYearId.value || offering.academic_year.id === academicYearId.value)
  && (!yearLevelId.value || offering.year_level.id === yearLevelId.value)
  && (!majorId.value || offering.major.id === majorId.value)
  && (!semesterId.value || offering.semester.id === semesterId.value)
)))

function uniqueOptions(
  options: Array<{ id: number | null; name: string | null }>,
): Array<{ id: number; name: string }> {
  const seen = new Set<number>()

  return options.reduce<Array<{ id: number; name: string }>>((result, option) => {
    if (option.id !== null && !seen.has(option.id)) {
      seen.add(option.id)
      result.push({ id: option.id, name: option.name ?? 'Unnamed' })
    }

    return result
  }, [])
}

const academicYearOptions = computed(() => uniqueOptions(
  subjectOfferings.value.map((offering) => offering.academic_year),
))
const yearLevelOptions = computed(() => uniqueOptions(
  subjectOfferings.value
    .filter((offering) => !academicYearId.value || offering.academic_year.id === academicYearId.value)
    .map((offering) => offering.year_level),
))
const majorOptions = computed(() => uniqueOptions(
  subjectOfferings.value
    .filter((offering) => (
      (!academicYearId.value || offering.academic_year.id === academicYearId.value)
      && (!yearLevelId.value || offering.year_level.id === yearLevelId.value)
    ))
    .map((offering) => offering.major),
))
const semesterOptions = computed(() => uniqueOptions(
  subjectOfferings.value
    .filter((offering) => (
      (!academicYearId.value || offering.academic_year.id === academicYearId.value)
      && (!yearLevelId.value || offering.year_level.id === yearLevelId.value)
      && (!majorId.value || offering.major.id === majorId.value)
    ))
    .map((offering) => offering.semester),
))

let syncingAcademicFilters = false

watch(academicYearId, () => {
  if (syncingAcademicFilters) return
  yearLevelId.value = null
  majorId.value = null
  semesterId.value = null
  subjectOfferingId.value = null
}, { flush: 'sync' })

watch(yearLevelId, () => {
  if (syncingAcademicFilters) return
  majorId.value = null
  semesterId.value = null
  subjectOfferingId.value = null
}, { flush: 'sync' })

watch(majorId, () => {
  if (syncingAcademicFilters) return
  semesterId.value = null
  subjectOfferingId.value = null
}, { flush: 'sync' })

watch(semesterId, () => {
  if (syncingAcademicFilters) return
  subjectOfferingId.value = null
}, { flush: 'sync' })

watch(subjectOfferingPage, (page) => {
  const selectedOffering = page?.data.find(
    (offering) => offering.id === initialRequest?.subject_offering_id,
  )

  if (!selectedOffering) return

  syncingAcademicFilters = true
  academicYearId.value = selectedOffering.academic_year.id
  yearLevelId.value = selectedOffering.year_level.id
  majorId.value = selectedOffering.major.id
  semesterId.value = selectedOffering.semester.id
  syncingAcademicFilters = false
}, { immediate: true })

watch(preferredStartTime, (newStartTime) => {
  const endTime = addMinutesToTime(newStartTime, 30)
  if (endTime) preferredEndTime.value = endTime
})

function selectTopicSource(source: 'subject_offering' | 'custom_topic'): void {
  topicSource.value = source

  if (source === 'subject_offering') {
    customTopicId.value = null
    return
  }

  subjectOfferingId.value = null
  academicYearId.value = null
  yearLevelId.value = null
  majorId.value = null
  semesterId.value = null
}

function setDefaultTimes(): void {
  if (preferredStartDate.value !== todayStr.value) return
  if (preferredStartTime.value && preferredStartTime.value >= getCurrentTimeString()) return

  preferredStartTime.value = getCurrentTimeString()
  preferredEndTime.value = addMinutesToTime(preferredStartTime.value, 30)
    ?? preferredStartTime.value
}

watch(preferredStartDate, () => setDefaultTimes())

function addScheduleSlot(): void {
  includeSchedule.value = true
  if (!preferredStartDate.value) preferredStartDate.value = getTodayDateString()
  if (!preferredEndDate.value) preferredEndDate.value = getTodayDateString()
  if (!preferredStartTime.value) preferredStartTime.value = getCurrentTimeString()
  if (!preferredEndTime.value) {
    preferredEndTime.value = addMinutesToTime(preferredStartTime.value, 30)
      ?? preferredStartTime.value
  }
}

function removeScheduleSlot(): void {
  includeSchedule.value = false
  preferredStartDate.value = getTodayDateString()
  preferredEndDate.value = ''
  preferredStartTime.value = getCurrentTimeString()
  preferredEndTime.value = addMinutesToTime(preferredStartTime.value, 30)
    ?? preferredStartTime.value
}

const todayStr = computed(() => getTodayDateString())
const nowTimeStr = computed(() => getCurrentTimeString())

const startDateWarning = computed(() => {
  if (!includeSchedule.value || !preferredStartDate.value) return ''
  if (preferredStartDate.value < todayStr.value) {
    return 'This date has already passed. Choose today or a future date.'
  }
  return ''
})

const endDateWarning = computed(() => {
  if (!includeSchedule.value || !preferredEndDate.value) return ''
  if (preferredEndDate.value < todayStr.value) {
    return 'This date has already passed. Choose today or a future date.'
  }
  if (preferredStartDate.value && preferredEndDate.value < preferredStartDate.value) {
    return 'End date cannot be earlier than the start date.'
  }
  return ''
})

const startTimeWarning = computed(() => {
  if (!includeSchedule.value) return ''

  if (
    preferredStartDate.value === todayStr.value
    && preferredStartTime.value
    && preferredStartTime.value < nowTimeStr.value
  ) {
    return 'This time has already passed. Choose the current or a future time.'
  }

  return ''
})

const endTimeWarning = computed(() => {
  if (!includeSchedule.value) return ''

  if (
    preferredStartTime.value
    && preferredEndTime.value
    && preferredEndTime.value <= preferredStartTime.value
  ) {
    return 'End time must be later than the start time.'
  }

  if (
    preferredStartTime.value
    && preferredEndTime.value
    && durationInMinutes(preferredStartTime.value, preferredEndTime.value) < MIN_SESSION_MINUTES
  ) {
    return `The time range must be at least ${MIN_SESSION_MINUTES} minutes.`
  }

  return ''
})

const timeRangeWarning = computed(() => startTimeWarning.value || endTimeWarning.value)

const minimumEndTime = computed(() => (
  addMinutesToTime(preferredStartTime.value, MIN_SESSION_MINUTES) ?? undefined
))

const hasScheduleWarning = computed(() =>
  Boolean(startDateWarning.value || endDateWarning.value || timeRangeWarning.value),
)

const MIN_SESSION_MINUTES = 30

function durationInMinutes(startTime: string, endTime: string): number {
const [startHoursText = '', startMinutesText = ''] = startTime.split(':')
const [endHoursText = '', endMinutesText = ''] = endTime.split(':')

const startHours = Number(startHoursText)
const startMinutes = Number(startMinutesText)
const endHours = Number(endHoursText)
const endMinutes = Number(endMinutesText)

if (
  !startHoursText || !startMinutesText || !endHoursText || !endMinutesText
  || Number.isNaN(startHours) || Number.isNaN(startMinutes)
  || Number.isNaN(endHours) || Number.isNaN(endMinutes)
) {
  return 0
}

  return (endHours * 60 + endMinutes) - (startHours * 60 + startMinutes)
}

function getTodayDateString(): string {
  const now = new Date()
  const year = now.getFullYear()
  const month = String(now.getMonth() + 1).padStart(2, '0')
  const day = String(now.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

function getCurrentTimeString(): string {
  const now = new Date()
  const hours = String(now.getHours()).padStart(2, '0')
  const minutes = String(now.getMinutes()).padStart(2, '0')
  return `${hours}:${minutes}`
}

function submitForm(): void {
  if (!title.value.trim()) return
  if (!description.value.trim()) return
  if (topicSource.value === 'subject_offering' && !subjectOfferingId.value) return
  if (topicSource.value === 'custom_topic' && !customTopicId.value) return
  if (
    includeSchedule.value
    && (
      !preferredStartDate.value
      || !preferredStartTime.value
      || !preferredEndTime.value
    )
  ) return
  if (includeSchedule.value && hasScheduleWarning.value) return

  emit('submit', {
    subject_offering_id: topicSource.value === 'subject_offering'
      ? subjectOfferingId.value
      : null,
    custom_topic_id: topicSource.value === 'custom_topic'
      ? customTopicId.value
      : null,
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

      <div class="topic-source-toggle" role="group" aria-label="Topic source">
        <BaseButton
          size="sm"
          :variant="topicSource === 'subject_offering' ? 'primary' : 'outline'"
          :aria-pressed="topicSource === 'subject_offering'"
          :disabled="props.submitting"
          @click="selectTopicSource('subject_offering')"
        >
          Official Subject
        </BaseButton>
        <BaseButton
          size="sm"
          :variant="topicSource === 'custom_topic' ? 'primary' : 'outline'"
          :aria-pressed="topicSource === 'custom_topic'"
          :disabled="props.submitting"
          @click="selectTopicSource('custom_topic')"
        >
          Custom Topic
        </BaseButton>
      </div>

      <div v-if="topicSource === 'subject_offering'" class="academic-selection">
        <p class="field-hint">
          Select the academic context first. Only subjects configured by an administrator will appear.
        </p>
        <div class="academic-filter-grid">
          <div class="form-field">
            <label class="field-label" for="academic-year">
              Academic Year <span class="required-mark">*</span>
            </label>
            <select
              id="academic-year"
              v-model="academicYearId"
              class="field-control"
              :disabled="props.submitting || isSubjectOfferingsPending || isSubjectOfferingsError"
            >
              <option :value="null">Select academic year</option>
              <option v-for="option in academicYearOptions" :key="option.id" :value="option.id">
                {{ option.name }}
              </option>
            </select>
          </div>

          <div class="form-field">
            <label class="field-label" for="year-level">
              Year Level <span class="required-mark">*</span>
            </label>
            <select
              id="year-level"
              v-model="yearLevelId"
              class="field-control"
              :disabled="props.submitting || !academicYearId || !yearLevelOptions.length"
            >
              <option :value="null">Select year level</option>
              <option v-for="option in yearLevelOptions" :key="option.id" :value="option.id">
                {{ option.name }}
              </option>
            </select>
          </div>

          <div class="form-field">
            <label class="field-label" for="major">
              Major <span class="required-mark">*</span>
            </label>
            <select
              id="major"
              v-model="majorId"
              class="field-control"
              :disabled="props.submitting || !yearLevelId || !majorOptions.length"
            >
              <option :value="null">Select major</option>
              <option v-for="option in majorOptions" :key="option.id" :value="option.id">
                {{ option.name }}
              </option>
            </select>
          </div>

          <div class="form-field">
            <label class="field-label" for="semester">
              Semester <span class="required-mark">*</span>
            </label>
            <select
              id="semester"
              v-model="semesterId"
              class="field-control"
              :disabled="props.submitting || !majorId || !semesterOptions.length"
            >
              <option :value="null">Select semester</option>
              <option v-for="option in semesterOptions" :key="option.id" :value="option.id">
                {{ option.name }}
              </option>
            </select>
          </div>
        </div>

        <div class="form-field">
          <label class="field-label" for="subject-offering">
            Subject <span class="required-mark">*</span>
          </label>
          <select
            id="subject-offering"
            v-model="subjectOfferingId"
            class="field-control"
            :disabled="props.submitting || !semesterId || !filteredSubjectOfferings.length"
          >
            <option :value="null">Select subject</option>
            <option
              v-for="offering in filteredSubjectOfferings"
              :key="offering.id"
              :value="offering.id"
            >
              {{ offering.subject.subject_code }} — {{ offering.subject.subject_name }}
            </option>
          </select>
        </div>
        <small v-if="isSubjectOfferingsPending" class="field-hint">
          Loading official subjects...
        </small>
        <small v-else-if="isSubjectOfferingsError" class="field-message field-message--error">
          Official subjects could not be loaded.
        </small>
        <small v-else-if="!subjectOfferings.length" class="field-hint">
          No official subject offerings are available yet.
        </small>
        <small v-else-if="semesterId && !filteredSubjectOfferings.length" class="field-hint">
          No subjects match this academic selection.
        </small>
      </div>

      <CustomTopicPicker
        v-else
        v-model="customTopicId"
        :initial-topic="initialRequest?.custom_topic"
        :disabled="props.submitting"
      />

      <div class="form-field">
        <label class="field-label" for="request-title">
          Learning need title <span class="required-mark">*</span>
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
          placeholder="Add extra context about what you want to learn"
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

    <section class="form-section" aria-labelledby="availability-section-title">
      <div class="section-heading">
        <span class="step-number">2</span>
        <h3 id="availability-section-title">Preferred Availability <span>— optional</span></h3>
      </div>

      <div v-if="includeSchedule" class="slot-list">
        <div class="slot-row">
          <div class="form-field">
            <label class="field-label" for="preferred-start-date">Start date</label>
            <input
              id="preferred-start-date"
              v-model="preferredStartDate"
              class="field-control"
              type="date"
              :min="todayStr"
              required
              :disabled="props.submitting"
            />
            <small v-if="startDateWarning" class="field-message field-message--warning" role="alert">
              {{ startDateWarning }}
            </small>
          </div>
          <div class="form-field">
            <label class="field-label" for="preferred-end-date">End date</label>
            <input
              id="preferred-end-date"
              v-model="preferredEndDate"
              class="field-control"
              type="date"
              :min="preferredStartDate || todayStr"
              :disabled="props.submitting"
            />
            <small v-if="endDateWarning" class="field-message field-message--warning" role="alert">
              {{ endDateWarning }}
            </small>
          </div>
          <div class="form-field">
            <label class="field-label" for="preferred-start-time">Start time</label>
            <input
              id="preferred-start-time"
              v-model="preferredStartTime"
              class="field-control"
              type="time"
              :min="preferredStartDate === todayStr ? nowTimeStr : undefined"
              max="23:29"
              required
              :disabled="props.submitting"
            />
            <small v-if="startTimeWarning" class="field-message field-message--warning" role="alert">
              {{ startTimeWarning }}
            </small>
          </div>
          <div class="form-field">
            <label class="field-label" for="preferred-end-time">End time</label>
            <input
              id="preferred-end-time"
              v-model="preferredEndTime"
              class="field-control"
              type="time"
              :min="minimumEndTime"
              required
              :disabled="props.submitting"
            />
            <small v-if="endTimeWarning" class="field-message field-message--warning" role="alert">
              {{ endTimeWarning }}
            </small>
          </div>
          <BaseButton
            variant="danger"
            size="sm"
            :disabled="props.submitting"
            aria-label="Remove preferred availability"
            @click="removeScheduleSlot"
          >
            <X :size="15" aria-hidden="true" />
          </BaseButton>
        </div>
      </div>
      <p v-else class="field-hint">Add a time slot if you have a preferred date and time.</p>
      <BaseButton
        v-if="!includeSchedule"
        variant="outline"
        :disabled="props.submitting"
        @click="addScheduleSlot"
      >
        <Plus :size="15" aria-hidden="true" />
        Add Time Slot
      </BaseButton>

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

      <p v-if="!includeSchedule" class="availability-note">
        Without a preferred date and time, matching can focus on your topic and learning mode.
      </p>
    </section>

    <footer class="form-footer">
      <BaseButton
        type="submit"
        :disabled="props.submitting
          || !title.trim()
          || !description.trim()
          || (topicSource === 'subject_offering' && !subjectOfferingId)
          || (topicSource === 'custom_topic' && !customTopicId)
          || (includeSchedule && hasScheduleWarning)"
      >
        {{ props.submitting
          ? initialRequest ? 'Updating...' : 'Posting...'
          : initialRequest ? 'Save Learning Need' : 'Create Learning Need' }}
      </BaseButton>
    </footer>
  </form>
</template>

<style scoped>
.request-form {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 0;
}

.form-section {
  display: grid;
  gap: 14px;
  margin-bottom: 18px;
  padding: 18px;
  border: 1px solid #ece7f6;
  border-radius: 15px;
  background: #fdfcff;
}

.topic-source-toggle {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 6px;
  padding: 5px;
  width: 100%;
  box-sizing: border-box;
  border: 1px solid #e9e5f2;
  border-radius: 13px;
  background: #f5f3fa;
}

.topic-source-toggle .base-button {
  min-width: 0;
  min-height: 42px;
  padding: 10px 12px;
  font-size: 13px;
  line-height: 1.25;
  text-align: center;
  overflow-wrap: anywhere;
  white-space: normal;
}

.academic-selection {
  display: grid;
  gap: 10px;
  padding: 12px;
  border: 1px solid #e9e3f7;
  border-radius: 12px;
  background: #fdfbff;
}

.academic-selection > .field-hint {
  margin: 0;
  line-height: 1.5;
}

.academic-filter-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px;
}

.academic-selection .form-field {
  gap: 5px;
}

.academic-selection .field-label {
  font-size: 12px;
}

.academic-selection .field-control {
  padding: 8px 10px;
}

.section-heading {
  display: flex;
  align-items: center;
  gap: 9px;
}

.section-heading h3 {
  margin: 0;
  font-size: 15px;
}

.section-heading h3 span {
  color: var(--muted);
  font-weight: 500;
}

.step-number {
  display: grid;
  width: 29px;
  height: 29px;
  place-items: center;
  border-radius: 50%;
  background: #eee7ff;
  color: #6335c5;
  font-size: 12px;
  font-weight: 800;
}

.form-field {
  display: grid;
  align-content: start;
  gap: 6px;
  min-width: 0;
}

.field-label {
  color: var(--text);
  font-size: 13px;
  font-weight: 750;
}

.field-hint {
  margin: 0;
  color: var(--muted);
  font-size: 12px;
}

.required-mark {
  color: #dc4860;
  font-weight: 800;
}

.optional-mark {
  color: var(--muted);
  font-size: 11px;
  font-weight: 500;
}

.field-control {
  width: 100%;
  min-height: 42px;
  box-sizing: border-box;
  padding: 9px 11px;
  border: 1px solid #dcd8ef;
  border-radius: 9px;
  background: #fff;
  color: var(--text);
  font: inherit;
}

.field-control::placeholder {
  color: #9699aa;
}

.field-control:focus-visible {
  border-color: var(--purple);
  outline: none;
  box-shadow: 0 0 0 3px #9271ea1f;
}

textarea.field-control {
  resize: vertical;
}

.description-control {
  min-height: 96px;
}

.notes-control {
  min-height: 76px;
}

.slot-list {
  display: grid;
  gap: 10px;
}

.slot-row {
  display: grid;
  grid-template-columns: repeat(4, minmax(110px, 1fr)) auto;
  align-items: start;
  gap: 9px;
  padding: 12px;
  border: 1px solid #ece7f6;
  border-radius: 12px;
  background: #fff;
}

.slot-row > :last-child {
  align-self: end;
}

.field-message--warning {
  color: var(--amber);
}

.availability-note {
  margin: 0;
  padding: 9px 11px;
  border: 1px solid #b7f0d4;
  border-radius: 12px;
  background: #effcf5;
  color: #16734e;
  font-size: 12px;
  line-height: 1.55;
}

.form-footer {
  display: flex;
  justify-content: flex-end;
  gap: 9px;
  margin-top: 0;
  padding: 16px 0 0;
  border-top: 1px solid #f0ecf7;
}

@media (max-width: 760px) {
  .request-form {
    grid-template-columns: 1fr;
  }

  .academic-filter-grid {
    grid-template-columns: 1fr;
  }

  .slot-row {
    grid-template-columns: 1fr;
  }

  .form-footer {
    padding-top: 14px;
  }
}
</style>
