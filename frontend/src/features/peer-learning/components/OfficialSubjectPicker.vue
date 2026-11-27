<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useSubjectOfferings } from '../queries/useSubjectOfferings'
import type { SubjectOffering } from '../interfaces/subjectOffering.interface'

const props = withDefaults(
  defineProps<{
    modelValue: number | null
    initialOfferingId?: number | null
    disabled?: boolean
    error?: string
    errorId?: string
  }>(),
  { initialOfferingId: null, disabled: false, error: '', errorId: undefined },
)

const emit = defineEmits<{
  'update:modelValue': [value: number | null]
  blur: []
}>()

const {
  data: subjectOfferingPage,
  isPending,
  isError,
} = useSubjectOfferings()

const subjectOfferings = computed<SubjectOffering[]>(
  () => subjectOfferingPage.value?.data ?? [],
)

const academicYearId = ref<number | null>(null)
const yearLevelId = ref<number | null>(null)
const majorId = ref<number | null>(null)
const semesterId = ref<number | null>(null)

const selectedOffering = computed<number | null>({
  get: () => props.modelValue,
  set: (value) => emit('update:modelValue', value),
})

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
const filteredSubjectOfferings = computed(() => subjectOfferings.value.filter((offering) => (
  (!academicYearId.value || offering.academic_year.id === academicYearId.value)
  && (!yearLevelId.value || offering.year_level.id === yearLevelId.value)
  && (!majorId.value || offering.major.id === majorId.value)
  && (!semesterId.value || offering.semester.id === semesterId.value)
)))

function resetFilters(): void {
  academicYearId.value = null
  yearLevelId.value = null
  majorId.value = null
  semesterId.value = null
}

function clearSelectedOffering(): void {
  if (props.modelValue !== null) {
    emit('update:modelValue', null)
  }
}

function onAcademicYearChange(): void {
  yearLevelId.value = null
  majorId.value = null
  semesterId.value = null
  clearSelectedOffering()
}

function onYearLevelChange(): void {
  majorId.value = null
  semesterId.value = null
  clearSelectedOffering()
}

function onMajorChange(): void {
  semesterId.value = null
  clearSelectedOffering()
}

function onSemesterChange(): void {
  clearSelectedOffering()
}

function syncFromInitialOffering(id: number | null): void {
  if (!id) {
    resetFilters()
    return
  }

  const offering = subjectOfferings.value.find((candidate) => candidate.id === id)
  if (!offering) return

  academicYearId.value = offering.academic_year.id
  yearLevelId.value = offering.year_level.id
  majorId.value = offering.major.id
  semesterId.value = offering.semester.id
}

watch(
  () => props.initialOfferingId,
  (id) => syncFromInitialOffering(id),
  { immediate: true },
)

watch(subjectOfferings, () => {
  if (props.initialOfferingId) {
    syncFromInitialOffering(props.initialOfferingId)
  }
})
</script>

<template>
  <div class="academic-selection">
    <p class="field-hint">
      Select the academic context first. Only subjects configured by an administrator will appear.
    </p>

    <div class="academic-filter-grid">
      <div class="form-field">
        <label class="field-label" for="mentor-academic-year">
          Academic Year <span class="required-mark">*</span>
        </label>
        <select
          id="mentor-academic-year"
          v-model="academicYearId"
          class="field-control"
          :disabled="props.disabled || isPending || isError"
          @change="onAcademicYearChange"
        >
          <option :value="null">Select academic year</option>
          <option v-for="option in academicYearOptions" :key="option.id" :value="option.id">
            {{ option.name }}
          </option>
        </select>
      </div>

      <div class="form-field">
        <label class="field-label" for="mentor-year-level">
          Year Level <span class="required-mark">*</span>
        </label>
        <select
          id="mentor-year-level"
          v-model="yearLevelId"
          class="field-control"
          :disabled="props.disabled || !academicYearId || !yearLevelOptions.length"
          @change="onYearLevelChange"
        >
          <option :value="null">Select year level</option>
          <option v-for="option in yearLevelOptions" :key="option.id" :value="option.id">
            {{ option.name }}
          </option>
        </select>
      </div>

      <div class="form-field">
        <label class="field-label" for="mentor-major">
          Major <span class="required-mark">*</span>
        </label>
        <select
          id="mentor-major"
          v-model="majorId"
          class="field-control"
          :disabled="props.disabled || !yearLevelId || !majorOptions.length"
          @change="onMajorChange"
        >
          <option :value="null">Select major</option>
          <option v-for="option in majorOptions" :key="option.id" :value="option.id">
            {{ option.name }}
          </option>
        </select>
      </div>

      <div class="form-field">
        <label class="field-label" for="mentor-semester">
          Semester <span class="required-mark">*</span>
        </label>
        <select
          id="mentor-semester"
          v-model="semesterId"
          class="field-control"
          :disabled="props.disabled || !majorId || !semesterOptions.length"
          @change="onSemesterChange"
        >
          <option :value="null">Select semester</option>
          <option v-for="option in semesterOptions" :key="option.id" :value="option.id">
            {{ option.name }}
          </option>
        </select>
      </div>
    </div>

    <div class="form-field">
      <label class="field-label" for="mentor-subject-offering">
        Subject <span class="required-mark">*</span>
      </label>
      <select
        id="mentor-subject-offering"
        v-model="selectedOffering"
        class="field-control"
        :disabled="props.disabled || !semesterId || !filteredSubjectOfferings.length"
        :aria-invalid="Boolean(props.error)"
        :aria-describedby="props.error ? props.errorId : undefined"
        @blur="emit('blur')"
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
      <p
        v-if="props.error"
        :id="props.errorId"
        class="field-message field-message--error"
        role="alert"
      >
        {{ props.error }}
      </p>
    </div>

    <small v-if="isPending" class="field-hint">Loading official subjects...</small>
    <small v-else-if="isError" class="field-message field-message--error">
      Official subjects could not be loaded.
    </small>
    <small v-else-if="!subjectOfferings.length" class="field-hint">
      No official subject offerings are available yet.
    </small>
    <small v-else-if="semesterId && !filteredSubjectOfferings.length" class="field-hint">
      No subjects match this academic selection.
    </small>
  </div>
</template>

<style scoped>
.academic-selection {
  display: grid;
  gap: 10px;
  padding: 12px;
  border: 1px solid #e9e3f7;
  border-radius: 12px;
  background: #fdfbff;
}

.academic-filter-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px;
}

.form-field {
  display: grid;
  gap: 5px;
  min-width: 0;
}

.field-label {
  color: var(--text);
  font-size: 12px;
  font-weight: 750;
}

.required-mark {
  color: #dc4860;
}

.field-control {
  width: 100%;
  min-height: 42px;
  padding: 8px 10px;
  border: 1px solid #dcd8ef;
  border-radius: 9px;
  background: #fff;
  color: var(--text);
  font: inherit;
}

.field-control:focus-visible {
  border-color: var(--purple);
  outline: 2px solid #6c2dea30;
  outline-offset: 1px;
}

.field-control[aria-invalid="true"] {
  border-color: var(--danger);
}

.field-control[aria-invalid="true"]:focus-visible {
  border-color: var(--danger);
  outline-color: #d9405530;
}

.field-hint,
.field-message {
  margin: 0;
  color: var(--muted);
  font-size: 12px;
}

.field-message--error {
  color: var(--danger);
}

@media (max-width: 760px) {
  .academic-filter-grid {
    grid-template-columns: 1fr;
  }
}
</style>
