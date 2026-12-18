<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useQuery, useQueryClient } from '@tanstack/vue-query'

import { http } from '@/services/http'

import { Search, Download, Upload } from '@lucide/vue'

import BaseCard from '@/components/ui/BaseCard.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import BaseClearFiltersButton from '@/components/ui/ClearFiltersButton.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BulkImport from '@/components/common/BulkImport.vue'

import { useToast } from '@/composables/useToast'

import StudentEnrollmentForm from '../components/student-enrollments/StudentEnrollmentForm.vue'
import StudentEnrollmentTable from '../components/student-enrollments/StudentEnrollmentTable.vue'
import StudentEnrollmentDetailModal from '../components/student-enrollments/StudentEnrollmentDetailModal.vue'

import { useStudentEnrollments, studentEnrollmentKeys } from '../queries/studentEnrollment.queries'

import { studentEnrollmentApi } from '../api/studentEnrollment.api'
import type { StudentEnrollmentImportResult } from '../api/studentEnrollment.api'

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

import type { AdminStudent } from '@/features/admin/api/adminStudents.api'

// ==========================================
// TOAST
// ==========================================

const toast = useToast()
const queryClient = useQueryClient()

// ==========================================
// API ERROR MESSAGE
// ==========================================

function getApiErrorMessage(
  error: unknown,
  fallback = 'Something went wrong. Please try again.',
): string {
  if (typeof error !== 'object' || error === null) {
    return fallback
  }

  const axiosError = error as {
    response?: {
      status?: number
      data?: {
        message?: string
        errors?: Record<string, string[] | string>
      }
    }
    message?: string
  }

  const response = axiosError.response
  const status = response?.status
  const data = response?.data

  if (status === 422 && data?.errors) {
    const messages = Object.values(data.errors).flatMap((value) =>
      Array.isArray(value) ? value : [value],
    )

    const firstError = messages.find(
      (message) => typeof message === 'string',
    )

    if (firstError) return firstError
  }

  if (status === 401) {
    return 'Your session has expired. Please log in again.'
  }

  if (status === 403) {
    return 'You do not have permission to perform this action.'
  }

  if (status === 404) {
    return 'The requested enrollment could not be found.'
  }

  if (status === 409) {
    return data?.message || 'This enrollment conflicts with existing data.'
  }

  if (status === 422) {
    return data?.message || 'Please check your input and try again.'
  }

  if (status === 429) {
    return 'Too many requests. Please wait a moment and try again.'
  }

  if (status !== undefined && status >= 500) {
    return 'A server error occurred. Please try again later.'
  }

  if (!response) {
    return 'Unable to connect to the server. Please check your internet connection.'
  }

  return data?.message || fallback
}

// ==========================================
// BULK IMPORT STATE
// ==========================================

const showBulkImportModal = ref(false)
const isDownloadingTemplate = ref(false)

// ==========================================
// DOWNLOAD STUDENT ENROLLMENT TEMPLATE
// ==========================================

async function handleDownloadStudentEnrollmentTemplate() {
  if (isDownloadingTemplate.value) return

  isDownloadingTemplate.value = true

  try {
    await studentEnrollmentApi.downloadImportTemplate()

    toast.success('Student enrollment template downloaded successfully.')
  } catch (error: unknown) {
    console.error('Failed to download student enrollment template:', error)

    toast.error(
      getApiErrorMessage(
        error,
        'Unable to download student enrollment template. Please try again.',
      ),
    )
  } finally {
    isDownloadingTemplate.value = false
  }
}

// ==========================================
// STUDENT ENROLLMENT IMPORT
// ==========================================

function previewStudentEnrollmentImport(file: File) {
  return studentEnrollmentApi.previewImport(file)
}

function confirmStudentEnrollmentImport(file: File) {
  return studentEnrollmentApi.confirmImport(file)
}

function downloadStudentEnrollmentErrorReport(file: File) {
  return studentEnrollmentApi.downloadErrorReport(file)
}

function getStudentEnrollmentImportSuccessMessage(
  result: StudentEnrollmentImportResult,
): string {
  return `${result.enrollments_created} student enrollment(s) imported successfully.`
}

function getStudentEnrollmentImportFailureMessage(
  result: StudentEnrollmentImportResult,
): string {
  return `Import cancelled. ${result.invalid_rows} invalid row(s) found. Please download the error report.`
}

async function handleStudentEnrollmentImported() {
  await queryClient.invalidateQueries({
    queryKey: studentEnrollmentKeys.all,
  })

  currentPage.value = 1

  showBulkImportModal.value = false

  if (props.student) {
    emit('completed')
  }
}

// ==========================================
// VIEW DETAIL MODAL
// ==========================================

const selectedDetailEnrollment = ref<StudentEnrollment | null>(null)

const showDetailModal = ref(false)

const detailError = ref('')

// ==========================================
// ENROLLMENT DETAIL QUERY
// ==========================================

const {
  data: enrollmentDetailData,
  isPending: isDetailPending,
  isFetching: isDetailFetching,
  error: enrollmentDetailQueryError,
} = useQuery({
  queryKey: [
    'student-enrollment-detail',
    computed(() => selectedDetailEnrollment.value?.id),
  ],

  queryFn: async () => {
    const id = selectedDetailEnrollment.value?.id

    if (!id) {
      throw new Error('Enrollment ID not found.')
    }

    const response = await http.get(
      `/academic/studentacademicenrollments/${id}`,
    )

    return response.data?.data ?? response.data
  },

  enabled: computed(
    () => showDetailModal.value && !!selectedDetailEnrollment.value?.id,
  ),
})

const enrollmentDetail = computed<StudentEnrollment | null>(
  () => enrollmentDetailData.value ?? null,
)

const detailLoading = computed(
  () => isDetailPending.value || isDetailFetching.value,
)

watch(enrollmentDetailQueryError, (queryError) => {
  detailError.value = queryError
    ? getApiErrorMessage(
        queryError,
        'Unable to load enrollment details. Please try again.',
      )
    : ''
})

// ==========================================
// VIEW ENROLLMENT DETAIL
// ==========================================

function openDetailModal(enrollment: StudentEnrollment) {
  selectedDetailEnrollment.value = enrollment
  detailError.value = ''
  showDetailModal.value = true
}

// ==========================================
// CLOSE DETAIL MODAL
// ==========================================

function closeDetailModal() {
  showDetailModal.value = false
  selectedDetailEnrollment.value = null
  detailError.value = ''
}

// ==========================================
// PROPS
// ==========================================

const props = withDefaults(
  defineProps<{
    student?: Pick<AdminStudent, 'id' | 'name' | 'email'> | null
  }>(),
  {
    student: null,
  },
)

const emit = defineEmits<{
  cancel: []
  completed: []
}>()

// ==========================================
// STATE
// ==========================================

const search = ref('')
const statusFilter = ref<EnrollmentStatus | ''>('')
const yearLevelFilter = ref<number | ''>('')
const majorFilter = ref<number | ''>('')
const semesterFilter = ref<number | ''>('')

const currentPage = ref(1)

const showModal = ref(false)
const editingId = ref<number | null>(null)

const formData = ref<StudentEnrollmentFormData>(
  getEmptyStudentEnrollmentForm(),
)

// ==========================================
// DELETE CONFIRMATION STATE
// ==========================================

const selectedDeleteEnrollment = ref<StudentEnrollment | null>(null)

const showDeleteModal = ref(false)

// ==========================================
// COMPLETE ALL CONFIRMATION STATE
// ==========================================

const showCompleteAllModal = ref(false)
const isCompletingAll = ref(false)

// ==========================================
// FILTER OPTIONS
// ==========================================

const { data: yearLevelsData } = useQuery({
  queryKey: ['year-levels', 'enrollment-filter'],
  queryFn: async () => {
    const { yearLevelsApi } = await import('../api/yearLevels.api')
    return yearLevelsApi.getAll({ per_page: 100 })
  },
})

const { data: majorsData } = useQuery({
  queryKey: ['majors', 'enrollment-filter'],
  queryFn: async () => {
    const { majorsApi } = await import('../api/majors.api')
    return majorsApi.getAll({ per_page: 100 })
  },
})

const { data: semestersData } = useQuery({
  queryKey: ['semesters', 'enrollment-filter'],
  queryFn: async () => {
    const { semestersApi } = await import('../api/semesters.api')
    return semestersApi.getAll({ per_page: 100 })
  },
})

const yearLevels = computed(() => yearLevelsData.value?.data ?? [])

const majors = computed(() => majorsData.value?.data ?? [])

const semesters = computed(() => semestersData.value?.data ?? [])

// ==========================================
// FILTER ACTIVE STATE
// ==========================================

const isFilterActive = computed(() => {
  return (
    search.value.trim() !== '' ||
    statusFilter.value !== '' ||
    yearLevelFilter.value !== '' ||
    majorFilter.value !== '' ||
    semesterFilter.value !== ''
  )
})

// ==========================================
// QUERY
// ==========================================

const filters = computed<StudentEnrollmentFilters>(() => ({
  search: search.value.trim() || undefined,
  status: statusFilter.value || undefined,

  year_level_id:
    yearLevelFilter.value !== '' ? Number(yearLevelFilter.value) : undefined,

  major_id: majorFilter.value !== '' ? Number(majorFilter.value) : undefined,

  semester_id:
    semesterFilter.value !== '' ? Number(semesterFilter.value) : undefined,

  page: currentPage.value,
  per_page: 10,
}))

const { data, isPending, isFetching, error } = useStudentEnrollments(filters)

const enrollments = computed<StudentEnrollment[]>(() => data.value?.data ?? [])

const pagination = computed<PaginationMeta>(
  () =>
    data.value?.meta ?? {
      current_page: 1,
      last_page: 1,
      per_page: 10,
      total: 0,
    },
)

const loading = computed(() => isPending.value || isFetching.value)

// ==========================================
// TOTAL ENROLLMENTS
// ==========================================

const totalEnrollments = computed(() => pagination.value.total)

// ==========================================
// QUERY ERROR
// ==========================================

watch(error, (queryError) => {
  if (queryError) {
    toast.error(
      getApiErrorMessage(
        queryError,
        'Unable to load student enrollments. Please try again.',
      ),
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
  () => createEnrollment.isPending.value || updateEnrollment.isPending.value,
)

const deleting = computed(() => deleteEnrollmentMutation.isPending.value)

// ==========================================
// EDIT MODAL
// ==========================================

const modalTitle = computed(() =>
  editingId.value !== null
    ? 'Edit Student Enrollment'
    : 'Add Student Enrollment',
)

const modalEyebrow = computed(() =>
  editingId.value !== null
    ? 'ENROLLMENT MANAGEMENT'
    : 'NEW ENROLLMENT',
)

const modalSubtitle = computed(() =>
  editingId.value !== null
    ? 'Update the student academic enrollment information.'
    : 'Add the student to an academic year, year level, major, and semester.',
)

const submitLabel = computed(() =>
  editingId.value !== null ? 'Update Enrollment' : 'Add Enroll',
)

const modalStudent = computed(() => {
  if (editingId.value !== null) {
    const enrollment = enrollments.value.find(
      (item) => item.id === editingId.value,
    )

    return {
      id: enrollment?.user?.id ?? 0,
      name: enrollment?.user?.name ?? '',
      email: enrollment?.user?.email ?? '',
    }
  }

  return props.student
})

// ==========================================
// CREATE MODAL
// ==========================================

function openCreateModal() {
  if (!props.student?.id) {
    toast.warning('Please create a student before creating an enrollment.')
    return
  }

  editingId.value = null

  formData.value = {
    ...getEmptyStudentEnrollmentForm(),
    user_id: Number(props.student.id),
    status: 'active',
  }

  showModal.value = true
}

// ==========================================
// EDIT MODAL
// ==========================================

function openEditModal(enrollment: StudentEnrollment) {
  editingId.value = enrollment.id

  formData.value = {
    user_id: Number(enrollment.user?.id ?? 0),
    academic_year_id: Number(enrollment.academic_year?.id ?? 0),
    year_level_id: Number(enrollment.year_level?.id ?? 0),
    major_id: Number(enrollment.major?.id ?? 0),
    semester_id: Number(enrollment.semester?.id ?? 0),
    status: enrollment.status,
  }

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
// CREATE / UPDATE
// ==========================================

async function submitForm() {
  if (saving.value) return

  if (editingId.value === null && !props.student?.id) {
    toast.warning('Please create a student before creating an enrollment.')
    return
  }

  const payload: StudentEnrollmentFormData = {
    user_id:
      editingId.value !== null
        ? Number(formData.value.user_id)
        : Number(props.student!.id),

    academic_year_id: Number(formData.value.academic_year_id),
    year_level_id: Number(formData.value.year_level_id),
    major_id: Number(formData.value.major_id),
    semester_id: Number(formData.value.semester_id),

    status: editingId.value !== null ? formData.value.status : 'active',
  }

  const validationError = validateStudentEnrollmentForm(payload)

  if (validationError) {
    console.error('Enrollment validation failed:', payload)
    toast.warning(validationError)
    return
  }

  try {
    if (editingId.value !== null) {
      await updateEnrollment.mutateAsync({
        id: editingId.value,
        data: payload,
      })

      toast.success('Student enrollment updated successfully.')
    } else {
      await createEnrollment.mutateAsync(payload)

      toast.success('Student enrollment created successfully.')
    }

    showModal.value = false
    editingId.value = null
    formData.value = getEmptyStudentEnrollmentForm()

    currentPage.value = 1

    if (props.student) {
      emit('completed')
    }
  } catch (error: unknown) {
    console.error('Failed to save enrollment:', error)

    toast.error(
      getApiErrorMessage(
        error,
        'Unable to save student enrollment. Please try again.',
      ),
    )
  }
}

// ==========================================
// DELETE CONFIRMATION
// ==========================================

function openDeleteModal(enrollment: StudentEnrollment) {
  selectedDeleteEnrollment.value = enrollment
  showDeleteModal.value = true
}

function closeDeleteModal() {
  if (deleting.value) return

  showDeleteModal.value = false
  selectedDeleteEnrollment.value = null
}

// ==========================================
// CONFIRM DELETE
// ==========================================

async function handleDelete() {
  const enrollment = selectedDeleteEnrollment.value

  if (!enrollment || deleting.value) return

  const wasLastItem = enrollments.value.length === 1 && currentPage.value > 1

  try {
    await deleteEnrollmentMutation.mutateAsync(enrollment.id)

    toast.success('Student enrollment deleted successfully.')

    showDeleteModal.value = false
    selectedDeleteEnrollment.value = null

    if (wasLastItem) {
      currentPage.value -= 1
    }
  } catch (error: unknown) {
    console.error('Failed to delete enrollment:', error)

    toast.error(
      getApiErrorMessage(
        error,
        'Unable to delete student enrollment. Please try again.',
      ),
    )
  }
}

// ==========================================
// COMPLETE ALL ENROLLMENTS
// ==========================================

async function handleCompleteAll() {
  if (isCompletingAll.value) return

  isCompletingAll.value = true

  try {
    const result = await studentEnrollmentApi.completeAll()

    showCompleteAllModal.value = false

    await queryClient.invalidateQueries({
      queryKey: studentEnrollmentKeys.all,
    })

    currentPage.value = 1

    if (result.updated_count > 0) {
      toast.success(
        `${result.updated_count} student enrollment(s) completed successfully.`,
      )
    } else {
      toast.warning('There are no active student enrollments to complete.')
    }

    if (props.student) {
      emit('completed')
    }
  } catch (error: unknown) {
    console.error('Failed to complete all student enrollments:', error)

    toast.error(
      getApiErrorMessage(
        error,
        'Unable to complete student enrollments. Please try again.',
      ),
    )
  } finally {
    isCompletingAll.value = false
  }
}

// ==========================================
// SEARCH AND FILTERS
// ==========================================

watch(search, () => {
  currentPage.value = 1
})

function handleFilterChange() {
  currentPage.value = 1
}

function clearFilters() {
  search.value = ''
  statusFilter.value = ''
  yearLevelFilter.value = ''
  majorFilter.value = ''
  semesterFilter.value = ''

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
    <header class="page-header">
      <div>
        <p class="eyebrow">ADMINISTRATION</p>
        <h1>Student Enrollment</h1>
      </div>
    </header>

    <!-- STUDENT ENROLLMENT LIST -->
    <BaseCard padded class="academic-list-card">

      <!-- LIST HEADER -->
      <div class="list-header">
        <div class="list-heading">
          <p>
            View and manage student academic enrollments across academic years and semesters.
          </p>
        </div>

        <div class="list-header-actions">

          <!-- DOWNLOAD TEMPLATE BUTTON -->
          <BaseButton
            type="button"
            variant="outline"
            class="download-template-button"
            :disabled="isDownloadingTemplate"
            @click="handleDownloadStudentEnrollmentTemplate"
          >
            <Download :size="18" aria-hidden="true" />
            {{
              isDownloadingTemplate
                ? 'Downloading...'
                : 'Download Template'
            }}
          </BaseButton>

          <!-- BULK IMPORT BUTTON -->
          <BaseButton
            type="button"
            variant="outline"
            class="bulk-import-button"
            @click="showBulkImportModal = true"
          >
            <Upload :size="18" aria-hidden="true" />
            Bulk Import
          </BaseButton>

          <!-- COMPLETE ALL ENROLLMENTS BUTTON -->
          <BaseButton
            v-if="!student"
            type="button"
            variant="outline"
            class="complete-all-button"
            :disabled="isCompletingAll"
            @click="showCompleteAllModal = true"
          >
            {{
              isCompletingAll
                ? 'Completing...'
                : 'Complete All Enrollments'
            }}
          </BaseButton>

          <!-- ADD ENROLL BUTTON -->
          <button
            v-if="student"
            type="button"
            class="add-enroll-button"
            @click="openCreateModal"
          >
            + Add Enroll
          </button>
        </div>
      </div>

      <!-- FILTERS -->
      <div class="filters-toolbar">
        <!-- SEARCH -->
        <div class="search-input-wrapper">
          <Search :size="17" />

          <input
            v-model="search"
            type="search"
            placeholder="Search student name or email..."
          />
        </div>

        <!-- STATUS -->
        <div class="filter-group">
          <select
            v-model="statusFilter"
            class="filter-input"
            aria-label="Filter by status"
            @change="handleFilterChange"
          >
            <option value="">All statuses</option>
            <option value="active">Active</option>
            <option value="completed">Completed</option>
            <option value="withdrawn">Withdrawn</option>
            <option value="suspended">Suspended</option>
          </select>
        </div>

        <!-- YEAR LEVEL -->
        <div class="filter-group">
          <select
            v-model="yearLevelFilter"
            class="filter-input"
            aria-label="Filter by year level"
            @change="handleFilterChange"
          >
            <option value="">All levels</option>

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
        <div class="filter-group">
          <select
            v-model="majorFilter"
            class="filter-input"
            aria-label="Filter by major"
            @change="handleFilterChange"
          >
            <option value="">All majors</option>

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
        <div class="filter-group">
          <select
            v-model="semesterFilter"
            class="filter-input"
            aria-label="Filter by semester"
            @change="handleFilterChange"
          >
            <option value="">All semesters</option>

            <option
              v-for="semester in semesters"
              :key="semester.id"
              :value="semester.id"
            >
              {{ semester.name }}
            </option>
          </select>
        </div>

        <!-- CLEAR FILTERS -->
        <BaseClearFiltersButton
          v-if="isFilterActive"
          @clear="clearFilters"
        />
      </div>

      <div class="admin-list-summary" aria-live="polite">
        {{ pagination.total }}
        {{
          pagination.total === 1
            ? 'student enrollment'
            : 'student enrollments'
        }}
      </div>

      <!-- TABLE -->
      <StudentEnrollmentTable
        :enrollments="enrollments"
        :loading="loading"
        :pagination="pagination"
        @viewDetail="openDetailModal"
        @edit="openEditModal"
        @delete="openDeleteModal"
        @page="handlePageChange"
      />
    </BaseCard>

    <!-- BULK IMPORT MODAL -->
    <BaseModal
      v-model="showBulkImportModal"
      eyebrow="BULK IMPORT"
      title="Import Student Enrollments"
      subtitle="Upload an Excel file to create student academic enrollments."
      :manage-focus="true"
      @close="showBulkImportModal = false"
    >
      <BulkImport
        title="Student Enrollment Import"
        description="Upload the completed student enrollment Excel template. Only .xlsx files up to 5 MB are supported."
        :preview-import="previewStudentEnrollmentImport"
        :confirm-import="confirmStudentEnrollmentImport"
        :download-error-report="downloadStudentEnrollmentErrorReport"
        :get-success-message="getStudentEnrollmentImportSuccessMessage"
        :get-failure-message="getStudentEnrollmentImportFailureMessage"
        :get-error-message="getApiErrorMessage"
        :on-imported="handleStudentEnrollmentImported"
        @close="showBulkImportModal = false"
      />
    </BaseModal>

    <!-- CREATE / EDIT ENROLLMENT MODAL -->
    <BaseModal
      v-model="showModal"
      :eyebrow="modalEyebrow"
      :title="modalTitle"
      :subtitle="modalSubtitle"
      :manage-focus="true"
      :dismissible="!saving"
      @close="closeModal"
    >
      <StudentEnrollmentForm
        v-model="formData"
        :student="modalStudent"
        :loading="saving"
        :submit-label="submitLabel"
        :is-editing="editingId !== null"
        @submit="submitForm"
        @cancel="closeModal"
      />
    </BaseModal>

    <!-- STUDENT ENROLLMENT DETAIL MODAL -->
    <BaseModal
      v-model="showDetailModal"
      eyebrow="ENROLLMENT DETAILS"
      title="Student Enrollment Details"
      subtitle="View the student academic enrollment information."
      :manage-focus="true"
      @close="closeDetailModal"
    >
      <StudentEnrollmentDetailModal
        :enrollment="enrollmentDetail"
        :loading="detailLoading"
        :error="detailError"
        @close="closeDetailModal"
      />
    </BaseModal>

    <!-- COMPLETE ALL CONFIRMATION DIALOG -->
    <BaseConfirmDialog
      :open="showCompleteAllModal"
      title="Complete All Student Enrollments"
      message="Are you sure you want to complete all active student enrollments in the system? Every active enrollment will be changed to completed. Withdrawn and suspended enrollments will remain unchanged."
      confirm-label="Complete All"
      cancel-label="Cancel"
      confirm-variant="primary"
      :busy="isCompletingAll"
      @confirm="handleCompleteAll"
      @cancel="showCompleteAllModal = false"
    />

    <!-- DELETE CONFIRMATION DIALOG -->
    <BaseConfirmDialog
      :open="showDeleteModal"
      title="Delete Student Enrollment"
      :message="`Are you sure you want to delete the enrollment for '${selectedDeleteEnrollment?.user?.name ?? 'this student'}'? This action cannot be undone.`"
      confirm-label="Delete"
      cancel-label="Cancel"
      confirm-variant="danger"
      :busy="deleting"
      @confirm="handleDelete"
      @cancel="closeDeleteModal"
    />
  </section>
</template>

<style scoped>
.page-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  margin-bottom: 18px;
}

.eyebrow {
  margin: 0 0 8px;
  color: #6a43cc;
  font-size: 10px;
  font-weight: 800;
  letter-spacing: 0.15em;
  text-transform: uppercase;
}

.page-header h1 {
  margin: 0;
  font-size: clamp(28px, 2.7vw, 36px);
}

@media (max-width: 760px) {
  .page-header {
    align-items: flex-start;
  }
}

.student-enrollments-page {
  width: 100%;
  min-width: 0;
  color: #302744;
}

.academic-list-card {
  width: 100%;
  min-width: 0;
  margin-top: 12px;
}

.list-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  width: 100%;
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
  margin: 0;
  color: #8a849b;
  font-size: 12px;
}

.list-header-actions {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  flex-wrap: wrap;
  gap: 10px;
  margin-left: auto;
}

.total-badge {
  padding: 6px 11px;
  border-radius: 20px;
  background: #f0eaff;
  color: #7138e5;
  font-size: 12px;
  font-weight: 600;
  white-space: nowrap;
}

.total-count {
  display: flex;
  align-items: center;
  gap: 9px;
  white-space: nowrap;
}

.total-count span {
  color: #8a849b;
  font-size: 12px;
  font-weight: 600;
}

.total-count strong {
  display: grid;
  min-width: 34px;
  height: 34px;
  padding: 0 9px;
  place-items: center;
  border: 1px solid #e8ddff;
  border-radius: 9px;
  background: #f5efff;
  color: #7138e5;
  font-size: 15px;
  font-weight: 750;
}

/* DOWNLOAD TEMPLATE BUTTON */
.download-template-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  height: 40px;
  padding: 0 16px;
  border: 1px solid #6c2dea !important;
  border-radius: 10px;
  background-color: #ffffff !important;
  color: #6c2dea !important;
  font-size: 13px;
  font-weight: 600;
  white-space: nowrap;
  flex-shrink: 0;
  transition: all 0.2s ease;
}

.download-template-button:hover:not(:disabled) {
  background-color: #6c2dea !important;
  color: #ffffff !important;
  border-color: #6c2dea !important;
}

.download-template-button:focus {
  outline: none;
  box-shadow: 0 0 0 3px rgba(108, 45, 234, 0.15);
}

/* BULK IMPORT BUTTON */
.bulk-import-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  height: 40px;
  padding: 0 16px;
  border: 1px solid #6c2dea !important;
  border-radius: 10px;
  background-color: #ffffff !important;
  color: #6c2dea !important;
  font-size: 13px;
  font-weight: 600;
  white-space: nowrap;
  flex-shrink: 0;
  transition: all 0.2s ease;
}

.bulk-import-button:hover {
  background-color: #6c2dea !important;
  color: #ffffff !important;
  border-color: #6c2dea !important;
}

.bulk-import-button:focus {
  outline: none;
  box-shadow: 0 0 0 3px rgba(108, 45, 234, 0.15);
}

.add-enroll-button {
  display: inline-flex;
  height: 39px;
  align-items: center;
  justify-content: center;
  gap: 6px;
  padding: 0 15px;
  border: 1px solid #7138e5;
  border-radius: 9px;
  background: #7138e5;
  color: #fff;
  font-family: inherit;
  font-size: 12px;
  font-weight: 600;
  white-space: nowrap;
  cursor: pointer;
  transition: all 0.2s;
}

.add-enroll-button:hover {
  background: #5e2bc5;
  border-color: #5e2bc5;
}

.filters-toolbar {
  display: grid;
  grid-template-columns:
    minmax(180px, 1.5fr)
    minmax(120px, 1fr)
    minmax(120px, 1fr)
    minmax(120px, 1fr)
    minmax(120px, 1fr)
    auto;
  align-items: center;
  gap: 10px;
  width: 100%;
  margin-bottom: 20px;
}

.search-input-wrapper {
  display: flex;
  width: 100%;
  height: 39px;
  min-width: 0;
  align-items: center;
  gap: 9px;
  padding: 0 12px;
  border: 1px solid #e2ddef;
  border-radius: 9px;
  background: #fff;
  color: #9b93ac;
  transition:
    border-color 0.2s,
    box-shadow 0.2s;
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

.filter-group {
  width: 100%;
  min-width: 0;
}

.filter-input {
  width: 100%;
  height: 39px;
  padding: 0 10px;
  border: 1px solid #e2ddef;
  border-radius: 9px;
  outline: none;
  background: #fff;
  color: #49415d;
  font-family: inherit;
  font-size: 12px;
  cursor: pointer;
  transition:
    border-color 0.2s,
    box-shadow 0.2s;
}

.filter-input:hover {
  border-color: #c8b2f2;
}

.filter-input:focus {
  border-color: #8233f4;
  box-shadow: 0 0 0 3px #8233f41a;
}

@media (max-width: 1200px) {
  .filters-toolbar {
    grid-template-columns:
      minmax(180px, 1.5fr)
      repeat(4, minmax(100px, 1fr))
      auto;
    gap: 8px;
  }

  .filter-input {
    padding: 0 8px;
    font-size: 11px;
  }
}

@media (max-width: 1050px) {
  .filters-toolbar {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .search-input-wrapper {
    grid-column: span 2;
  }
}

@media (max-width: 640px) {
  .list-header {
    align-items: flex-start;
    flex-direction: column;
  }

  .list-header-actions {
    width: 100%;
    justify-content: flex-start;
  }

  .filters-toolbar {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .search-input-wrapper {
    grid-column: span 2;
  }

  .filter-group {
    grid-column: span 1;
  }

  :deep(.clear-filters-button) {
    width: 100%;
  }
}

/* COMPLETE ALL ENROLLMENTS BUTTON */
.complete-all-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  height: 40px;
  padding: 0 16px;
  border: 1px solid #6c2dea !important;
  border-radius: 10px;
  background-color: #ffffff !important;
  color: #6c2dea !important;
  font-size: 13px;
  font-weight: 600;
  white-space: nowrap;
  flex-shrink: 0;
  transition: all 0.2s ease;
}

.complete-all-button:hover:not(:disabled) {
  background-color: #6c2dea !important;
  color: #ffffff !important;
}

.complete-all-button:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

</style>
