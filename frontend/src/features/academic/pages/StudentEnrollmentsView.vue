
<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import {
  Plus,
  Search,
  ClipboardList,
  CheckCircle,
  Users,
  BookOpen,
} from '@lucide/vue'

import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BasePageMessage from '@/components/ui/BasePageMessage.vue'

import { usePageMessage } from '@/composables/usePageMessage'

import StudentEnrollmentForm from '../components/student-enrollments/StudentEnrollmentForm.vue'
import StudentEnrollmentTable from '../components/student-enrollments/StudentEnrollmentTable.vue'

import { useStudentEnrollments } from '../queries/studentEnrollment.queries'

import {
  useCreateStudentEnrollment,
  useUpdateStudentEnrollment,
  useDeleteStudentEnrollment,
} from '../mutations/studentEnrollment.mutations'

import {
  getEmptyStudentEnrollmentForm,
  validateStudentEnrollmentForm,
} from '../utils/studentEnrollment.utils'

import type {
  StudentEnrollment,
  StudentEnrollmentFormData,
  StudentEnrollmentFilters,
  PaginationMeta,
  EnrollmentStatus,
} from '../interfaces/studentEnrollment.interface'

// ==========================================
// STATE
// ==========================================

const search = ref('')
const statusFilter = ref<EnrollmentStatus | ''>('')
const currentPage = ref(1)

const showModal = ref(false)
const editingId = ref<number | null>(null)

const {
  showSuccess,
  showError,
  clearError,
  clearMessages,
} = usePageMessage()

const formData = ref<StudentEnrollmentFormData>(
  getEmptyStudentEnrollmentForm(),
)

// ==========================================
// QUERY
// ==========================================

const filters = computed<StudentEnrollmentFilters>(() => ({
  search: search.value.trim() || undefined,
  status: statusFilter.value || undefined,
  page: currentPage.value,
  per_page: 10,
}))

const {
  data,
  isPending,
  isFetching,
  error,
} = useStudentEnrollments(filters)

const enrollments = computed<StudentEnrollment[]>(
  () => data.value?.data ?? [],
)

const pagination = computed<PaginationMeta>(
  () => data.value?.meta ?? {
    current_page: 1,
    last_page: 1,
    per_page: 10,
    total: 0,
  },
)

const loading = computed(
  () => isPending.value || isFetching.value,
)

// ==========================================
// QUERY ERROR
// ==========================================

watch(error, (queryError) => {
  if (queryError) {
    showError(
      queryError instanceof Error
        ? queryError.message
        : 'Unable to load student enrollments.',
    )
  }
})

// ==========================================
// MUTATIONS
// ==========================================

const createEnrollment = useCreateStudentEnrollment()
const updateEnrollment = useUpdateStudentEnrollment()
const deleteEnrollmentMutation = useDeleteStudentEnrollment()

const saving = computed(
  () =>
    createEnrollment.isPending.value ||
    updateEnrollment.isPending.value,
)

// ==========================================
// STATISTICS
// These are current-page counts.
// ==========================================

const activeCount = computed(
  () => enrollments.value.filter(
    (item) => item.status === 'active',
  ).length,
)

const completedCount = computed(
  () => enrollments.value.filter(
    (item) => item.status === 'completed',
  ).length,
)

const uniqueStudents = computed(
  () => new Set(
    enrollments.value.map((item) => item.user?.id),
  ).size,
)

// ==========================================
// MODAL TITLE
// ==========================================

const modalTitle = computed(() =>
  editingId.value === null
    ? 'Create Student Enrollment'
    : 'Edit Student Enrollment',
)

const submitLabel = computed(() =>
  editingId.value === null
    ? 'Create Enrollment'
    : 'Update Enrollment',
)

// ==========================================
// CREATE
// ==========================================

function openCreateModal() {
  editingId.value = null
  formData.value = getEmptyStudentEnrollmentForm()

  clearMessages()

  showModal.value = true
}

// ==========================================
// EDIT
// ==========================================

function openEditModal(enrollment: StudentEnrollment) {
  editingId.value = enrollment.id

  formData.value = {
    user_id: enrollment.user?.id ?? 0,
    academic_year_id: enrollment.academic_year?.id ?? 0,
    year_level_id: enrollment.year_level?.id ?? 0,
    major_id: enrollment.major?.id ?? 0,
    semester_id: enrollment.semester?.id ?? 0,
    status: enrollment.status,
  }

  clearMessages()

  showModal.value = true
}

// ==========================================
// CLOSE MODAL
// ==========================================

function closeModal() {
  if (saving.value) return

  showModal.value = false
  editingId.value = null
  formData.value = getEmptyStudentEnrollmentForm()
}

// ==========================================
// API ERROR MESSAGE
// ==========================================

function getApiErrorMessage(error: unknown): string {
  const response = (
    error as {
      response?: {
        data?: {
          message?: string
          errors?: Record<string, string[]>
        }
      }
    }
  )?.response?.data

  if (response?.errors) {
    const firstError = Object.values(response.errors)[0]?.[0]

    if (firstError) return firstError
  }

  return response?.message
    ?? (error instanceof Error ? error.message : 'Something went wrong.')
}

// ==========================================
// CREATE / UPDATE
// ==========================================

async function submitForm() {
  clearError()

  const validationError =
    validateStudentEnrollmentForm(formData.value)

  if (validationError) {
    showError(validationError)
    return
  }

  const payload: StudentEnrollmentFormData = {
    user_id: Number(formData.value.user_id),
    academic_year_id: Number(formData.value.academic_year_id),
    year_level_id: Number(formData.value.year_level_id),
    major_id: Number(formData.value.major_id),
    semester_id: Number(formData.value.semester_id),
    status: formData.value.status,
  }

  try {
    if (editingId.value !== null) {
      await updateEnrollment.mutateAsync({
        id: editingId.value,
        data: payload,
      })

      showSuccess(
        'Student enrollment updated successfully.',
      )
    } else {
      await createEnrollment.mutateAsync(payload)

      showSuccess(
        'Student enrollment created successfully.',
      )
    }

    showModal.value = false
    editingId.value = null
    formData.value = getEmptyStudentEnrollmentForm()
    currentPage.value = 1
  } catch (error: unknown) {
    console.error('Failed to save student enrollment:', error)
    showError(getApiErrorMessage(error))
  }
}

// ==========================================
// DELETE
// ==========================================

async function handleDelete(enrollment: StudentEnrollment) {
  const studentName =
    enrollment.user?.name ?? 'this student'

  const confirmed = window.confirm(
    `Are you sure you want to delete the enrollment for "${studentName}"?`,
  )

  if (!confirmed) return

  clearMessages()

  const wasLastItem =
    enrollments.value.length === 1 &&
    currentPage.value > 1

  try {
    await deleteEnrollmentMutation.mutateAsync(
      enrollment.id,
    )

    showSuccess(
      'Student enrollment deleted successfully.',
    )

    if (wasLastItem) {
      currentPage.value -= 1
    }
  } catch (error: unknown) {
    console.error('Failed to delete enrollment:', error)
    showError(getApiErrorMessage(error))
  }
}

// ==========================================
// SEARCH
// ==========================================

function handleSearch() {
  clearError()
  currentPage.value = 1
}

// ==========================================
// STATUS FILTER
// ==========================================

function handleStatusFilter() {
  clearError()
  currentPage.value = 1
}

// ==========================================
// PAGINATION
// ==========================================

function handlePageChange(page: number) {
  currentPage.value = page
}
</script>

<template>
  <section class="student-enrollments-page space-y-6">

    <!-- PAGE HEADING -->
    <header class="page-heading">
      <div class="heading-content">
        <div class="heading-icon">
          <ClipboardList :size="22" />
        </div>

        <div>
          <h1>Student Enrollments</h1>
          <p>
            Manage student academic enrollment records, academic years,
            year levels, majors and semesters.
          </p>
        </div>
      </div>
    </header>

    <!-- GLOBAL SUCCESS / ERROR MESSAGE -->
    <BasePageMessage />

    <!-- STATISTICS -->
    <section class="stats-grid">

      <BaseCard padded class="stat-card">
        <div class="stat-content">
          <div>
            <p>Total Enrollments</p>
            <h2>{{ pagination.total }}</h2>
          </div>

          <div class="stat-icon total-icon">
            <ClipboardList :size="23" />
          </div>
        </div>
      </BaseCard>

      <BaseCard padded class="stat-card">
        <div class="stat-content">
          <div>
            <p>Active (Current Page)</p>
            <h2>{{ activeCount }}</h2>
          </div>

          <div class="stat-icon active-icon">
            <CheckCircle :size="23" />
          </div>
        </div>
      </BaseCard>

      <BaseCard padded class="stat-card">
        <div class="stat-content">
          <div>
            <p>Completed (Current Page)</p>
            <h2>{{ completedCount }}</h2>
          </div>

          <div class="stat-icon completed-icon">
            <BookOpen :size="23" />
          </div>
        </div>
      </BaseCard>

    </section>

    <!-- ENROLLMENT LIST -->
    <BaseCard padded class="academic-list-card">

      <!-- SECTION HEADER -->
      <div class="list-header">
        <div class="list-heading">
          <h2>Student Enrollment List</h2>
          <p>
            View and manage all student academic enrollments.
          </p>
        </div>

        <BaseButton
          type="button"
          class="add-academic-button"
          @click="openCreateModal"
        >
          <Plus :size="18" />
          Add Enrollment
        </BaseButton>
      </div>

      <!-- SEARCH AND FILTER -->
      <form
        class="search-form"
        @submit.prevent="handleSearch"
      >
        <div class="search-input-wrapper">
          <Search :size="17" />

          <input
            v-model="search"
            type="search"
            placeholder="Search student name or email..."
          />
        </div>

        <select
          v-model="statusFilter"
          class="status-filter"
          aria-label="Filter by status"
          @change="handleStatusFilter"
        >
          <option value="">All Status</option>
          <option value="active">Active</option>
          <option value="completed">Completed</option>
          <option value="withdrawn">Withdrawn</option>
          <option value="suspended">Suspended</option>
        </select>

        <BaseButton
          type="submit"
          variant="outline"
          class="search-button"
        >
          Search
        </BaseButton>
      </form>

      <!-- TABLE -->
      <StudentEnrollmentTable
        :enrollments="enrollments"
        :loading="loading"
        :pagination="pagination"
        @edit="openEditModal"
        @delete="handleDelete"
        @page="handlePageChange"
      />

    </BaseCard>

    <!-- CREATE / EDIT MODAL -->
    <BaseModal
      v-model="showModal"
      :title="modalTitle"
      @close="closeModal"
    >
      <StudentEnrollmentForm
        v-model="formData"
        :loading="saving"
        :submit-label="submitLabel"
        @submit="submitForm"
        @cancel="closeModal"
      />
    </BaseModal>

  </section>
</template>

<style scoped>
.student-enrollments-page {
  width: 100%;
  min-width: 0;
  color: #302744;
}

/* PAGE HEADING */

.page-heading {
  margin-bottom: 16px;
}

.heading-content {
  display: flex;
  align-items: center;
  gap: 13px;
}

.heading-icon {
  display: grid;
  width: 48px;
  height: 48px;
  flex-shrink: 0;
  place-items: center;
  border: 1px solid #e8ddff;
  border-radius: 13px;
  background: #f2ecff;
  color: #8233f4;
}

.heading-content h1 {
  margin: 0;
  color: #302744;
  font-size: 25px;
  font-weight: 750;
}

.heading-content p {
  margin: 5px 0 0;
  color: #8a849b;
  font-size: 13px;
  line-height: 1.5;
}

/* STATISTICS */

.stats-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 16px;
}

.stat-card {
  min-width: 0;
}

.stat-content {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.stat-content p {
  margin: 0;
  color: #8a849b;
  font-size: 12px;
}

.stat-content h2 {
  margin: 9px 0 0;
  color: #302744;
  font-size: 26px;
  font-weight: 750;
}

.stat-icon {
  display: grid;
  width: 46px;
  height: 46px;
  flex-shrink: 0;
  place-items: center;
  border-radius: 12px;
}

.total-icon {
  background: #f2ecff;
  color: #8233f4;
}

.active-icon {
  background: #e5f8ef;
  color: #16845b;
}

.completed-icon {
  background: #eaf2ff;
  color: #3972c6;
}

.students-icon {
  background: #fff3e5;
  color: #c17a26;
}

/* LIST CARD */

.academic-list-card {
  width: 100%;
  min-width: 0;
  margin-top: 12px;
}

/* LIST HEADER */

.list-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  margin-bottom: 22px;
}

.list-heading {
  min-width: 0;
}

.list-heading h2 {
  margin: 0;
  color: #302744;
  font-size: 18px;
  font-weight: 750;
}

.list-heading p {
  margin: 5px 0 0;
  color: #8a849b;
  font-size: 12px;
}

.add-academic-button {
  flex-shrink: 0;
  white-space: nowrap;
}

/* SEARCH */

.search-form {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 9px;
  margin-bottom: 19px;
}

.search-input-wrapper {
  display: flex;
  width: 280px;
  height: 39px;
  align-items: center;
  gap: 9px;
  padding: 0 12px;
  border: 1px solid #e2ddef;
  border-radius: 9px;
  background: #fff;
  color: #9b93ac;
  transition: border-color 0.2s, box-shadow 0.2s;
}

.search-input-wrapper:focus-within {
  border-color: #8233f4;
  box-shadow: 0 0 0 3px #8233f41a;
}

.search-input-wrapper input {
  width: 100%;
  min-width: 0;
  border: 0;
  outline: none;
  background: transparent;
  color: #302744;
  font-size: 12px;
}

.search-input-wrapper input::placeholder {
  color: #aaa3b8;
}

.status-filter {
  min-width: 140px;
  height: 39px;
  padding: 0 30px 0 11px;
  border: 1px solid #e2ddef;
  border-radius: 9px;
  outline: none;
  background: #fff;
  color: #5e566f;
  font-size: 12px;
}

.status-filter:focus {
  border-color: #8233f4;
  box-shadow: 0 0 0 3px #8233f41a;
}

.search-button {
  flex-shrink: 0;
}

/* RESPONSIVE */

@media (max-width: 1100px) {
  .stats-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 640px) {
  .heading-content h1 {
    font-size: 22px;
  }

  .stats-grid {
    grid-template-columns: 1fr;
  }

  .list-header {
    align-items: flex-start;
    flex-wrap: wrap;
  }

  .add-academic-button {
    width: 100%;
  }

  .search-form {
    align-items: stretch;
    flex-direction: column;
  }

  .search-input-wrapper {
    width: auto;
  }

  .status-filter {
    width: 100%;
    height: 40px;
  }

  .search-button {
    width: 100%;
  }
}
</style>
