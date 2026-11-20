<script setup lang="ts">
import { computed } from 'vue'
import { useQuery } from '@tanstack/vue-query'

import BaseButton from '../../../../components/ui/BaseButton.vue'

import { fetchAllStudents } from '@/features/admin/api/adminStudents.api.ts'

import { useAcademicYears } from '../../queries/academicYear.queries'
import { useYearLevels } from '../../queries/yearLevel.queries'
import { useMajors } from '../../queries/major.queries'
import { useSemesters } from '../../queries/semester.queries'

import type {
  StudentEnrollmentFormData,
} from '../../interfaces/studentEnrollment.interface'

const formData = defineModel<StudentEnrollmentFormData>({
  required: true,
})

const props = withDefaults(
  defineProps<{
    loading?: boolean
    submitLabel?: string
  }>(),
  {
    loading: false,
    submitLabel: 'Save Enrollment',
  },
)

const emit = defineEmits<{
  submit: []
  cancel: []
}>()

// ==========================================
// STUDENT QUERY
// ==========================================

const {
  data: studentsData,
  isPending: studentsLoading,
} = useQuery({
  queryKey: ['admin-students', 'all'],
  queryFn: fetchAllStudents,
})

const students = computed(
  () => studentsData.value ?? [],
)

// ==========================================
// ACADEMIC YEAR QUERY
// ==========================================

const {
  data: academicYearsData,
  isPending: academicYearsLoading,
} = useAcademicYears({
  is_active: true,
  per_page: 100,
})

// ==========================================
// YEAR LEVEL QUERY
// ==========================================

const {
  data: yearLevelsData,
  isPending: yearLevelsLoading,
} = useYearLevels({
  per_page: 100,
})

// ==========================================
// MAJOR QUERY
// ==========================================

const {
  data: majorsData,
  isPending: majorsLoading,
} = useMajors({
  per_page: 100,
})

// ==========================================
// SEMESTER QUERY
// ==========================================

const {
  data: semestersData,
  isPending: semestersLoading,
} = useSemesters({
  per_page: 100,
})

// ==========================================
// DROPDOWN OPTIONS
// ==========================================

const academicYears = computed(
  () => academicYearsData.value?.data ?? [],
)

const yearLevels = computed(
  () => yearLevelsData.value?.data ?? [],
)

const majors = computed(
  () => majorsData.value?.data ?? [],
)

const semesters = computed(
  () => semestersData.value?.data ?? [],
)

// ==========================================
// LOADING
// ==========================================

const optionsLoading = computed(
  () =>
    studentsLoading.value ||
    academicYearsLoading.value ||
    yearLevelsLoading.value ||
    majorsLoading.value ||
    semestersLoading.value,
)

// ==========================================
// SUBMIT
// ==========================================

function handleSubmit() {
  emit('submit')
}
</script>

<template>
  <form
    class="student-enrollment-form"
    @submit.prevent="handleSubmit"
  >
    <!-- STUDENT -->
    <div class="form-group">
      <label for="enrollment-student">
        Student <span class="required">*</span>
      </label>

      <select
        id="enrollment-student"
        v-model.number="formData.user_id"
        class="form-input"
        required
        :disabled="optionsLoading || props.loading"
      >
        <option :value="0" disabled>
          Select Student
        </option>

        <option
          v-for="student in students"
          :key="student.id"
          :value="student.id"
        >
          {{ student.name }} - {{ student.email }}
        </option>
      </select>

      <p
        v-if="!studentsLoading && students.length === 0"
        class="field-hint"
      >
        No students found. Please add students first.
      </p>
    </div>

    <!-- ACADEMIC YEAR -->
    <div class="form-group">
      <label for="enrollment-academic-year">
        Academic Year <span class="required">*</span>
      </label>

      <select
        id="enrollment-academic-year"
        v-model.number="formData.academic_year_id"
        class="form-input"
        required
        :disabled="optionsLoading || props.loading"
      >
        <option :value="0" disabled>
          Select Academic Year
        </option>

        <option
          v-for="year in academicYears"
          :key="year.id"
          :value="year.id"
        >
          {{ year.name }}
        </option>
      </select>
    </div>

    <!-- YEAR LEVEL -->
    <div class="form-group">
      <label for="enrollment-year-level">
        Year Level <span class="required">*</span>
      </label>

      <select
        id="enrollment-year-level"
        v-model.number="formData.year_level_id"
        class="form-input"
        required
        :disabled="optionsLoading || props.loading"
      >
        <option :value="0" disabled>
          Select Year Level
        </option>

        <option
          v-for="yearLevel in yearLevels"
          :key="yearLevel.id"
          :value="yearLevel.id"
        >
          {{ yearLevel.name }}
        </option>
      </select>
    </div>

    <!-- MAJOR -->
    <div class="form-group">
      <label for="enrollment-major">
        Major <span class="required">*</span>
      </label>

      <select
        id="enrollment-major"
        v-model.number="formData.major_id"
        class="form-input"
        required
        :disabled="optionsLoading || props.loading"
      >
        <option :value="0" disabled>
          Select Major
        </option>

        <option
          v-for="major in majors"
          :key="major.id"
          :value="major.id"
        >
          {{ major.code }} - {{ major.name }}
        </option>
      </select>
    </div>

    <!-- SEMESTER -->
    <div class="form-group">
      <label for="enrollment-semester">
        Semester <span class="required">*</span>
      </label>

      <select
        id="enrollment-semester"
        v-model.number="formData.semester_id"
        class="form-input"
        required
        :disabled="optionsLoading || props.loading"
      >
        <option :value="0" disabled>
          Select Semester
        </option>

        <option
          v-for="semester in semesters"
          :key="semester.id"
          :value="semester.id"
        >
          {{ semester.name }}
        </option>
      </select>
    </div>

    <!-- STATUS -->
    <div class="form-group">
      <label for="enrollment-status">
        Status <span class="required">*</span>
      </label>

      <select
        id="enrollment-status"
        v-model="formData.status"
        class="form-input"
        required
        :disabled="props.loading"
      >
        <option value="active">Active</option>
        <option value="completed">Completed</option>
        <option value="withdrawn">Withdrawn</option>
        <option value="suspended">Suspended</option>
      </select>
    </div>

    <!-- LOADING -->
    <div
      v-if="optionsLoading"
      class="loading-message"
    >
      <span class="loading-spinner"></span>
      Loading enrollment options...
    </div>

    <!-- ACTIONS -->
    <div class="form-actions">
      <BaseButton
        variant="outline"
        type="button"
        :disabled="props.loading"
        @click="emit('cancel')"
      >
        Cancel
      </BaseButton>

      <BaseButton
        variant="primary"
        type="submit"
        :disabled="props.loading || optionsLoading"
      >
        {{ props.loading ? 'Saving...' : props.submitLabel }}
      </BaseButton>
    </div>
  </form>
</template>

<style scoped>
.student-enrollment-form {
  display: flex;
  flex-direction: column;
  gap: 14px;
  width: 100%;
}

.form-group {
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-width: 0;
}

.form-group label {
  color: #49415d;
  font-size: 13px;
  font-weight: 650;
}

.required {
  color: #dc4660;
}

.form-input {
  width: 100%;
  min-height: 42px;
  padding: 8px 35px 8px 12px;
  border: 1px solid #e2ddef;
  border-radius: 9px;
  outline: none;
  background-color: #fff;
  color: #302744;
  font-family: inherit;
  font-size: 13px;
  box-sizing: border-box;
  appearance: none;
  cursor: pointer;

  background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%238a849b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
  background-repeat: no-repeat;
  background-position: right 12px center;

  transition: border-color 0.2s, box-shadow 0.2s;
}

.form-input:hover:not(:disabled) {
  border-color: #c8b2f2;
}

.form-input:focus {
  border-color: #8233f4;
  box-shadow: 0 0 0 3px rgb(130 51 244 / 10%);
}

.form-input:disabled {
  cursor: not-allowed;
  background-color: #f8f7fa;
  opacity: 0.7;
}

.field-hint {
  margin: 0;
  color: #c17a26;
  font-size: 11px;
}

.loading-message {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 9px 12px;
  border: 1px solid #e9ddff;
  border-radius: 9px;
  background: #faf7ff;
  color: #7138e5;
  font-size: 12px;
}

.loading-spinner {
  width: 15px;
  height: 15px;
  flex-shrink: 0;
  border: 2px solid #d9c8ff;
  border-top-color: #7138e5;
  border-radius: 50%;
  animation: spin 0.7s linear infinite;
}

.form-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  padding-top: 13px;
  border-top: 1px solid #eae6f2;
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}

@media (max-width: 540px) {
  .form-actions {
    flex-direction: column-reverse;
  }

  .form-actions :deep(button) {
    width: 100%;
  }
}
</style>
