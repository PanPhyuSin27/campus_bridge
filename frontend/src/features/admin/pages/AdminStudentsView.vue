<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import {
  Pencil,
  Plus,
  Search,
  ShieldX,
  Trash2,
  UserCog,
} from '@lucide/vue'
import { useForm } from 'vee-validate'
import { toTypedSchema } from '@vee-validate/zod'
import { z } from 'zod'

import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import BaseClearFiltersButton from '@/components/ui/ClearFiltersButton.vue'

import { useToast } from '@/composables/useToast'
import { ITEMS_PER_PAGE } from '@/constants/pagination'

import {
  createStudentWithEnrollment,
  deleteStudent,
  downloadStudentImportTemplate,
  fetchAllStudents,
  updateStudent,
  previewStudentImport,
  confirmStudentImport,
} from '@/features/admin/api/adminStudents.api'

import type {
  AdminStudent,
  CreateStudentPayload,
  CreateStudentWithEnrollmentPayload,
  StudentUpdatePayload,
  StudentImportPreviewResponse,
  StudentImportResult,
} from '@/features/admin/api/adminStudents.api'

import { studentEnrollmentApi } from '@/features/academic/api/studentEnrollment.api'

import CreateStudentForm from '../components/CreateStudentForm.vue'
import StudentEnrollmentForm from '@/features/academic/components/student-enrollments/StudentEnrollmentForm.vue'

import type { StudentEnrollmentFormData } from '@/features/academic/interfaces/studentEnrollment.interface'

// INITIALIZATION
const route = useRoute()
const queryClient = useQueryClient()
const toast = useToast()

// PAGE STATE
const searchQuery = ref('')
const statusFilter = ref('all')
const currentPage = ref(1)

const allowedStatusFilters = ['all', 'active', 'suspended', 'inactive']

function isAllowedStatus(value: unknown): value is string {
  return typeof value === 'string' && allowedStatusFilters.includes(value)
}

if (isAllowedStatus(route.query.status)) {
  statusFilter.value = route.query.status
}

watch(
  () => route.query.status,
  (value) => {
    if (isAllowedStatus(value)) {
      statusFilter.value = value
    }
  },
)

const selectedStudentId = ref<number | null>(null)

// STUDENT BULK IMPORT STATE
const studentImportFile = ref<File | null>(null)

const studentImportPreview = ref<
  StudentImportPreviewResponse['data'] | null
>(null)

const isPreviewingStudentImport = ref(false)
const isConfirmingStudentImport = ref(false)

const canConfirmStudentImport = computed(
  () =>
    !!studentImportFile.value &&
    !!studentImportPreview.value &&
    studentImportPreview.value.total_rows > 0 &&
    studentImportPreview.value.valid_rows > 0 &&
    studentImportPreview.value.invalid_rows === 0 &&
    !isPreviewingStudentImport.value &&
    !isConfirmingStudentImport.value,
)

// CREATE STUDENT + ENROLLMENT STATE
const showCreateStudentModal = ref(false)
const pendingStudentPayload = ref<CreateStudentPayload | null>(null)

const enrollmentStudent = ref<{
  name: string
  email: string
} | null>(null)

const showCreateStudentForm = ref(false)
const showEnrollmentForm = ref(false)

const emptyEnrollmentForm = (): StudentEnrollmentFormData => ({
  user_id: 0,
  academic_year_id: 0,
  year_level_id: 0,
  major_id: 0,
  semester_id: 0,
  status: 'active',
})

const enrollmentFormData = ref<StudentEnrollmentFormData>(
  emptyEnrollmentForm(),
)

// CREATE ENROLLMENT FOR EXISTING STUDENT STATE
const showCreateEnrollmentModal = ref(false)
const selectedEnrollmentStudent = ref<AdminStudent | null>(null)

// EDIT MODAL STATE
const showEditModal = ref(false)
const deleteConfirmOpen = ref(false)
const statusConfirmOpen = ref(false)

const statusAction = ref<
  'suspend' | 'reactivate' | 'mark-inactive' | null
>(null)

// EDIT FORM VALIDATION
const editStudentSchema = toTypedSchema(
  z.object({
    name: z
      .string()
      .trim()
      .min(1, 'Enter the student name.')
      .max(120, 'Name is too long.'),

    email: z
      .string()
      .trim()
      .min(1, 'Enter the student email.')
      .email('Enter a valid university email address.')
      .refine(
        (value) => /^[A-Za-z0-9._%+-]+@ucspyay\.edu\.mm$/i.test(value),
        {
          message: 'Use a valid @ucspyay.edu.mm university email.',
        },
      ),

    status: z.enum(['active', 'suspended', 'inactive']),
  }),
)

const { errors, resetForm, defineField, handleSubmit } = useForm({
  validationSchema: editStudentSchema,
  initialValues: {
    name: '',
    email: '',
    status: 'active' as 'active' | 'suspended' | 'inactive',
  },
})

const [name, nameAttrs] = defineField('name')
const [email, emailAttrs] = defineField('email')
const [status, statusAttrs] = defineField('status')

// FETCH STUDENTS
const { data, isLoading, isError } = useQuery({
  queryKey: ['admin-students'],
  queryFn: fetchAllStudents,
})

const students = computed(() => data.value ?? [])

const totalStudents = computed(() => students.value.length)

const filteredStudents = computed(() => {
  const query = searchQuery.value.trim().toLowerCase()

  return students.value.filter((student) => {
    const matchesSearch =
      !query ||
      student.name.toLowerCase().includes(query) ||
      student.email.toLowerCase().includes(query) ||
      (student.student_number ?? '').toLowerCase().includes(query)

    const matchesStatus =
      statusFilter.value === 'all' ||
      student.status === statusFilter.value

    return matchesSearch && matchesStatus
  })
})

const totalPages = computed(() =>
  Math.max(
    1,
    Math.ceil(filteredStudents.value.length / ITEMS_PER_PAGE),
  ),
)

const paginatedStudents = computed(() => {
  const start = (currentPage.value - 1) * ITEMS_PER_PAGE

  return filteredStudents.value.slice(
    start,
    start + ITEMS_PER_PAGE,
  )
})

watch([searchQuery, statusFilter], () => {
  currentPage.value = 1
})

watch(totalPages, (pageCount) => {
  if (currentPage.value > pageCount) {
    currentPage.value = pageCount
  }
})

const selectedStudent = computed(
  () =>
    students.value.find(
      (student) => student.id === selectedStudentId.value,
    ) ?? null,
)

// DOWNLOAD STUDENT IMPORT TEMPLATE
async function handleDownloadStudentTemplate() {
  try {
    await downloadStudentImportTemplate()
    toast.success('Student import template downloaded successfully.')
  } catch (error) {
    toast.error(
      getErrorMessage(
        error,
        'Unable to download the student import template. Please try again.',
      ),
    )
  }
}

// STUDENT BULK IMPORT
function handleStudentImportFileChange(event: Event) {
  const target = event.target as HTMLInputElement
  const file = target.files?.[0] ?? null

  studentImportFile.value = file
  studentImportPreview.value = null

  if (!file) return

  if (!file.name.toLowerCase().endsWith('.xlsx')) {
    studentImportFile.value = null
    target.value = ''
    toast.error('Please select a valid .xlsx Excel file.')
    return
  }

  if (file.size > 5 * 1024 * 1024) {
    studentImportFile.value = null
    target.value = ''
    toast.error('The Excel file must not exceed 5 MB.')
  }
}

async function handlePreviewStudentImport() {
  const file = studentImportFile.value

  if (!file) {
    toast.error('Please select an Excel file first.')
    return
  }

  isPreviewingStudentImport.value = true
  studentImportPreview.value = null

  try {
    const response = await previewStudentImport(file)

    studentImportPreview.value = response.data

    if (response.data.total_rows === 0) {
      toast.error('No student data found in the Excel file.')
    } else if (response.data.invalid_rows > 0) {
      toast.error(
        `${response.data.invalid_rows} invalid row(s) found. Please fix them before importing.`,
      )
    } else {
      toast.success(
        `${response.data.valid_rows} valid student row(s) ready to import.`,
      )
    }
  } catch (error) {
    toast.error(
      getErrorMessage(
        error,
        'Unable to preview the Excel file. Please check the template and try again.',
      ),
    )
  } finally {
    isPreviewingStudentImport.value = false
  }
}

async function handleConfirmStudentImport() {
  const file = studentImportFile.value
  const preview = studentImportPreview.value

  if (!file || !preview || !canConfirmStudentImport.value) {
    toast.error('Please preview a valid Excel file before importing.')
    return
  }

  isConfirmingStudentImport.value = true

  try {
    const response: StudentImportResult = await confirmStudentImport(file)
    const result = response.data

    if (result.failed_count > 0 || result.imported_count === 0) {
      toast.error(
        `${result.failed_count} row(s) failed. No students were imported.`,
      )
      studentImportPreview.value = null
      return
    }

    await refreshStudentQueries()

    toast.success(
      `${result.imported_count} student(s) imported successfully.`,
    )

    studentImportFile.value = null
    studentImportPreview.value = null
  } catch (error) {
    toast.error(
      getErrorMessage(
        error,
        'Student import failed. Please check the Excel file and try again.',
      ),
    )
  } finally {
    isConfirmingStudentImport.value = false
  }
}

// ERROR HANDLING
function isSafeErrorMessage(message: unknown): message is string {
  return (
    typeof message === 'string' &&
    message.length <= 240 &&
    !/(?:stack trace|sqlstate|vendor\/|#\d+\s| in \S+\.php:\d+)/i.test(
      message,
    )
  )
}

function getErrorMessage(error: unknown, fallback: string): string {
  if (
    typeof error !== 'object' ||
    error === null ||
    !('response' in error)
  ) {
    return fallback
  }

  const response = (
    error as {
      response?: {
        status?: number
        data?: Record<string, unknown>
      }
    }
  ).response

  if (!response || response.status === undefined) {
    return fallback
  }

  if (response.status >= 500) {
    return fallback
  }

  if (isSafeErrorMessage(response.data?.message)) {
    return response.data.message
  }

  const validationErrors = response.data?.errors

  if (
    typeof validationErrors === 'object' &&
    validationErrors !== null
  ) {
    const firstError = Object.values(validationErrors)[0]

    if (
      Array.isArray(firstError) &&
      firstError.length > 0 &&
      isSafeErrorMessage(firstError[0])
    ) {
      return firstError[0]
    }
  }

  return fallback
}

// EDIT MODAL
function resetEditForm(student?: AdminStudent) {
  resetForm({
    values: student
      ? {
          name: student.name,
          email: student.email,
          status: student.status,
        }
      : {
          name: '',
          email: '',
          status: 'active',
        },
  })
}

function clearConfirmationState() {
  deleteConfirmOpen.value = false
  statusConfirmOpen.value = false
  statusAction.value = null
}

function openEditModal(student: AdminStudent) {
  selectedStudentId.value = student.id
  resetEditForm(student)
  clearConfirmationState()
  showEditModal.value = true
}

function closeEditModal() {
  showEditModal.value = false
}

function handleEditModalClose() {
  selectedStudentId.value = null
  resetEditForm()
  clearConfirmationState()
}

function clearFilters() {
  searchQuery.value = ''
  statusFilter.value = 'all'
  currentPage.value = 1
}

// MUTATIONS
const createStudentWithEnrollmentMutation = useMutation({
  mutationFn: (payload: CreateStudentWithEnrollmentPayload) =>
    createStudentWithEnrollment(payload),
})

const createEnrollmentMutation = useMutation({
  mutationFn: (payload: StudentEnrollmentFormData) =>
    studentEnrollmentApi.create(payload),
})

const updateMutation = useMutation({
  mutationFn: ({
    studentId,
    payload,
  }: {
    studentId: number
    payload: StudentUpdatePayload
  }) => updateStudent(studentId, payload),
})

const deleteMutation = useMutation({
  mutationFn: (studentId: number) => deleteStudent(studentId),
})

// REFRESH QUERIES
async function refreshStudentQueries() {
  await Promise.all([
    queryClient.invalidateQueries({
      queryKey: ['admin-students'],
    }),
    queryClient.invalidateQueries({
      queryKey: ['admin-dashboard-students'],
    }),
    queryClient.invalidateQueries({
      queryKey: ['student-enrollments'],
    }),
  ])
}

// RESET ENROLLMENT DATA
function resetEnrollmentData() {
  pendingStudentPayload.value = null
  enrollmentStudent.value = null
  enrollmentFormData.value = emptyEnrollmentForm()
}

// GLOBAL CREATE MODAL HEADER
const modalEyebrow = computed(() =>
  showEnrollmentForm.value
    ? 'STUDENT REGISTRATION'
    : 'NEW STUDENT',
)

const modalTitle = computed(() =>
  showEnrollmentForm.value
    ? 'Student Enrollment'
    : 'Create Student',
)

const modalSubtitle = computed(() =>
  showEnrollmentForm.value
    ? `Complete the academic information for ${enrollmentStudent.value?.name ?? 'the new student'}.`
    : "Enter the new student's account information.",
)

// GLOBAL EDIT MODAL HEADER
const editModalEyebrow = computed(() => 'STUDENT MANAGEMENT')

const editModalTitle = computed(
  () => selectedStudent.value?.name ?? 'Edit Student',
)

const editModalSubtitle = computed(() =>
  selectedStudent.value
    ? `Update account information for ${selectedStudent.value.email}.`
    : 'Update student account information.',
)

// CREATE STUDENT MODAL
function openCreateStudentForm() {
  resetEnrollmentData()

  showEnrollmentForm.value = false
  showCreateStudentForm.value = true
  showCreateStudentModal.value = true
}

function closeCreateDialog() {
  if (createStudentWithEnrollmentMutation.isPending.value) return

  showCreateStudentModal.value = false
}

function handleCreateDialogClose() {
  showCreateStudentForm.value = false
  showEnrollmentForm.value = false
  resetEnrollmentData()
}

// CREATE STUDENT - STEP 1
function handleCreateStudent(payload: CreateStudentPayload) {
  pendingStudentPayload.value = payload

  enrollmentStudent.value = {
    name: payload.name,
    email: payload.email,
  }

  enrollmentFormData.value = emptyEnrollmentForm()

  showCreateStudentForm.value = false
  showEnrollmentForm.value = true
}

// CREATE STUDENT + ENROLLMENT - STEP 2
async function handleCreateEnrollment() {
  const studentPayload = pendingStudentPayload.value

  if (!studentPayload || !enrollmentStudent.value) {
    toast.error('Student information is missing. Please try again.')
    return
  }

  if (createStudentWithEnrollmentMutation.isPending.value) {
    return
  }

  const payload: CreateStudentWithEnrollmentPayload = {
    ...studentPayload,
    academic_year_id: enrollmentFormData.value.academic_year_id,
    year_level_id: enrollmentFormData.value.year_level_id,
    major_id: enrollmentFormData.value.major_id,
    semester_id: enrollmentFormData.value.semester_id,
    status: enrollmentFormData.value.status,
  }

  try {
    const response =
      await createStudentWithEnrollmentMutation.mutateAsync(payload)

    showCreateStudentModal.value = false

    await refreshStudentQueries()

    toast.success(response.message)
  } catch (error) {
    toast.error(
      getErrorMessage(
        error,
        'The student and enrollment could not be created. Please try again.',
      ),
    )
  }
}

// CANCEL CREATE / ENROLLMENT
function cancelEnrollment() {
  closeCreateDialog()
}

function cancelCreateStudent() {
  closeCreateDialog()
}

// CREATE ENROLLMENT FOR EXISTING STUDENT
function openCreateEnrollmentModal(student: AdminStudent) {
  selectedEnrollmentStudent.value = student

  enrollmentFormData.value = {
    ...emptyEnrollmentForm(),
    user_id: student.id,
  }

  showCreateEnrollmentModal.value = true
}

function closeCreateEnrollmentModal() {
  if (createEnrollmentMutation.isPending.value) return

  showCreateEnrollmentModal.value = false
}

function handleCreateEnrollmentModalClose() {
  selectedEnrollmentStudent.value = null
  enrollmentFormData.value = emptyEnrollmentForm()
}

async function handleCreateEnrollmentForStudent() {
  const student = selectedEnrollmentStudent.value

  if (!student || createEnrollmentMutation.isPending.value) {
    return
  }

  const payload: StudentEnrollmentFormData = {
    ...enrollmentFormData.value,
    user_id: student.id,
  }

  try {
    await createEnrollmentMutation.mutateAsync(payload)

    showCreateEnrollmentModal.value = false

    await refreshStudentQueries()

    toast.success('Student enrollment created successfully.')
  } catch (error) {
    toast.error(
      getErrorMessage(
        error,
        'The student enrollment could not be created. Please try again.',
      ),
    )
  }
}

function cancelCreateEnrollment() {
  closeCreateEnrollmentModal()
}

// UPDATE STUDENT
const saveStudentChanges = handleSubmit(async (values) => {
  const student = selectedStudent.value

  if (!student || updateMutation.isPending.value) return

  try {
    await updateMutation.mutateAsync({
      studentId: student.id,
      payload: {
        name: values.name.trim(),
        email: values.email.trim(),
        status: values.status,
      },
    })

    closeEditModal()
    await refreshStudentQueries()

    toast.success('Student information updated successfully.')
  } catch (error) {
    toast.error(
      getErrorMessage(
        error,
        'The student could not be updated. Please try again.',
      ),
    )
  }
})

// STUDENT STATUS
function getStatusActionTarget(
  action: 'suspend' | 'reactivate' | 'mark-inactive',
) {
  if (action === 'suspend') return 'suspended'
  if (action === 'mark-inactive') return 'inactive'
  return 'active'
}

async function updateStudentStatus(
  student: AdminStudent,
  action: 'suspend' | 'reactivate' | 'mark-inactive',
) {
  const nextStatus = getStatusActionTarget(action)

  try {
    await updateMutation.mutateAsync({
      studentId: student.id,
      payload: {
        status: nextStatus,
      },
    })

    const successMessage =
      nextStatus === 'suspended'
        ? `${student.email} has been suspended successfully.`
        : nextStatus === 'inactive'
          ? `${student.email} has been marked as inactive successfully.`
          : `${student.email} has been reactivated successfully.`

    closeEditModal()
    await refreshStudentQueries()

    toast.success(successMessage)
  } catch (error) {
    const fallback =
      nextStatus === 'suspended'
        ? 'The student could not be suspended. Please try again.'
        : nextStatus === 'inactive'
          ? 'The student could not be marked inactive. Please try again.'
          : 'The student could not be reactivated. Please try again.'

    toast.error(getErrorMessage(error, fallback))
  }
}

const statusConfirmationTitle = computed(() => {
  if (statusAction.value === 'suspend') return 'Suspend student'
  if (statusAction.value === 'mark-inactive') return 'Mark student inactive'
  return 'Reactivate student'
})

const statusConfirmationMessage = computed(() => {
  const student = selectedStudent.value

  if (!student) return 'Are you sure you want to update this student status?'

  if (statusAction.value === 'suspend') {
    return `Are you sure you want to suspend ${student.email}?`
  }

  if (statusAction.value === 'mark-inactive') {
    return `Are you sure you want to mark ${student.email} as inactive? This student will no longer be able to log in.`
  }

  return `Are you sure you want to reactivate ${student.email}?`
})

const statusConfirmationLabel = computed(() => {
  if (statusAction.value === 'suspend') return 'Suspend'
  if (statusAction.value === 'mark-inactive') return 'Mark Inactive'
  return 'Reactivate'
})

function openStatusConfirmation(
  student: AdminStudent,
  action: 'suspend' | 'reactivate' | 'mark-inactive',
) {
  selectedStudentId.value = student.id
  statusAction.value = action
  statusConfirmOpen.value = true
}

async function confirmStatusAction() {
  const student = selectedStudent.value
  const action = statusAction.value

  if (!student || !action || updateMutation.isPending.value) return

  statusConfirmOpen.value = false

  await updateStudentStatus(student, action)

  statusAction.value = null
}

// DELETE STUDENT
function openDeleteConfirmation(student: AdminStudent) {
  selectedStudentId.value = student.id
  deleteConfirmOpen.value = true
}

async function handleDelete() {
  const student = selectedStudent.value

  if (!student || deleteMutation.isPending.value) return

  try {
    await deleteMutation.mutateAsync(student.id)

    deleteConfirmOpen.value = false
    showEditModal.value = false
    selectedStudentId.value = null

    await refreshStudentQueries()

    toast.success(`${student.email} has been deleted successfully.`)
  } catch (error) {
    toast.error(
      getErrorMessage(
        error,
        'The student could not be deleted. Please try again.',
      ),
    )
  }
}

function cancelDeleteConfirmation() {
  deleteConfirmOpen.value = false
  selectedStudentId.value = null
}

// STATUS FILTER OPTIONS
const statusOptions = [
  { value: 'all', label: 'All statuses' },
  { value: 'active', label: 'Active' },
  { value: 'suspended', label: 'Suspended' },
  { value: 'inactive', label: 'Inactive' },
]
</script>


<template>
  <section class="students-page" aria-labelledby="admin-students-title">
    <!-- PAGE HEADER -->
    <header class="page-header">
      <div>
        <p class="eyebrow">ADMINISTRATION</p>
        <h1 id="admin-students-title">Student Management</h1>
      </div>

      <BaseButton
        type="button"
        variant="outline"
        @click="handleDownloadStudentTemplate"
      >
        Download Excel Template
      </BaseButton>
    </header>

    <!-- STUDENT BULK IMPORT -->
    <section class="bulk-import-section">
      <div class="bulk-import-header">
        <div>
          <h2>Bulk Import Students</h2>
          <p>
            Upload an Excel file, preview the student records, and import all
            valid rows.
          </p>
        </div>
      </div>

      <div class="bulk-import-controls">
        <label class="bulk-import-file">
          <span>Select Excel File (.xlsx)</span>
          <input
            type="file"
            accept=".xlsx"
            @change="handleStudentImportFileChange"
          />
        </label>

        <span v-if="studentImportFile" class="selected-file">
          {{ studentImportFile.name }}
        </span>

        <div class="bulk-import-actions">
          <BaseButton
            type="button"
            variant="outline"
            :disabled="
              !studentImportFile ||
              isPreviewingStudentImport ||
              isConfirmingStudentImport
            "
            @click="handlePreviewStudentImport"
          >
            {{ isPreviewingStudentImport ? 'Previewing...' : 'Preview Excel' }}
          </BaseButton>

          <BaseButton
            type="button"
            :disabled="!canConfirmStudentImport"
            @click="handleConfirmStudentImport"
          >
            {{ isConfirmingStudentImport ? 'Importing...' : 'Confirm Import' }}
          </BaseButton>
        </div>
      </div>

      <!-- PREVIEW SUMMARY -->
      <div v-if="studentImportPreview" class="import-preview">
        <h3>Import Preview</h3>

        <div class="import-summary">
          <div>
            <span>Total Rows</span>
            <strong>{{ studentImportPreview.total_rows }}</strong>
          </div>

          <div>
            <span>Valid Rows</span>
            <strong class="valid-count">
              {{ studentImportPreview.valid_rows }}
            </strong>
          </div>

          <div>
            <span>Invalid Rows</span>
            <strong class="invalid-count">
              {{ studentImportPreview.invalid_rows }}
            </strong>
          </div>
        </div>

        <p
          v-if="studentImportPreview.invalid_rows > 0"
          class="import-warning"
        >
          Import is disabled because some rows contain errors. Please fix the
          Excel file and preview it again.
        </p>

        <p
          v-else-if="studentImportPreview.total_rows > 0"
          class="import-success"
        >
          All rows are valid. You can confirm the import.
        </p>

        <!-- PREVIEW TABLE -->
        <div class="import-table-wrap">
          <table class="import-table">
            <thead>
              <tr>
                <th>Excel Row</th>
                <th>Name</th>
                <th>Email</th>
                <th>Roll No</th>
                <th>Academic Year</th>
                <th>Status</th>
                <th>Validation</th>
              </tr>
            </thead>

            <tbody>
              <tr
                v-for="row in studentImportPreview.rows"
                :key="row.row_number"
              >
                <td>{{ row.row_number }}</td>
                <td>{{ row.data.name || '—' }}</td>
                <td>{{ row.data.email || '—' }}</td>
                <td>{{ row.data.student_number || '—' }}</td>
                <td>{{ row.data.academic_year || '—' }}</td>
                <td>{{ row.data.status || '—' }}</td>

                <td>
                  <span v-if="row.errors.length === 0" class="import-valid">
                    Valid
                  </span>

                  <ul v-else class="import-errors">
                    <li
                      v-for="(error, index) in row.errors"
                      :key="index"
                    >
                      {{ error }}
                    </li>
                  </ul>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- LOADING -->
    <div v-if="isLoading" class="empty-state-wrap">
      <BaseEmptyState
        title="Loading students"
        description="Fetching active records from the admin API."
      >
        <template #icon>
          <UserCog :size="42" />
        </template>
      </BaseEmptyState>
    </div>

    <!-- ERROR -->
    <div v-else-if="isError" class="empty-state-wrap">
      <BaseEmptyState
        title="Unable to load students"
        description="The admin student list is temporarily unavailable. Please refresh and try again."
      >
        <template #icon>
          <ShieldX :size="42" />
        </template>
      </BaseEmptyState>
    </div>

    <!-- STUDENT TABLE -->
    <BaseCard v-else class="student-list-card" padded>
      <div class="student-list-wrap" aria-label="Student list">

        <!-- LIST HEADER -->
        <div class="list-header">
          <p>View and Manage all students.</p>

          <BaseButton
            type="button"
            @click="openCreateStudentForm"
          >
            <Plus :size="16" aria-hidden="true" />
            Create Student
          </BaseButton>
        </div>

        <!-- SEARCH AND FILTER -->
        <form
          class="filters-toolbar"
          aria-label="Student search and filters"
          @submit.prevent="currentPage = 1"
        >
          <label class="search-input-wrapper">
            <Search :size="17" aria-hidden="true" />

            <input
              v-model="searchQuery"
              type="search"
              placeholder="Search student name, email or roll no..."
              aria-label="Search students by name, email or roll number"
            />
          </label>

          <div class="filter-group">
            <select
              v-model="statusFilter"
              class="filter-input"
              aria-label="Filter students by account status"
            >
              <option
                v-for="option in statusOptions"
                :key="option.value"
                :value="option.value"
              >
                {{ option.label === 'All statuses' ? 'All Status' : option.label }}
              </option>
            </select>
          </div>

          <BaseClearFiltersButton
            v-if="searchQuery || statusFilter !== 'all'"
            @clear="clearFilters"
          />
        </form>

        <!-- EMPTY SEARCH RESULT -->
        <div v-if="!filteredStudents.length" class="empty-state-wrap">
          <BaseEmptyState
            title="No matching students"
            description="Try a different search term or change the status filter."
          >
            <template #icon>
              <Search :size="42" />
            </template>
          </BaseEmptyState>
        </div>

        <template v-else>
          <!-- GLOBAL TABLE -->
          <div class="app-table-scroll">
            <table class="app-table student-table">
              <caption class="sr-only">Students</caption>
              <thead>
                <tr>
                  <th class="number-column">No.</th>
                  <th class="roll-column">Roll No</th>
                  <th class="student-column">Student</th>
                  <th class="status-column">Status</th>
                  <th class="actions-column">Actions</th>
                </tr>
              </thead>

              <tbody>
                <tr
                  v-for="(student, index) in paginatedStudents"
                  :key="student.id"
                  :class="{ active: selectedStudentId === student.id }"
                >
                  <td class="number-cell">
                    {{ (currentPage - 1) * ITEMS_PER_PAGE + index + 1 }}
                  </td>

                  <td>
                    <span class="roll-number">
                      {{ student.student_number ?? '—' }}
                    </span>
                  </td>

                  <td>
                    <div class="student-info">
                      <span class="student-name">
                        {{ student.name }}
                      </span>

                      <span class="student-email">
                        {{ student.email }}
                      </span>
                    </div>
                  </td>

                  <td>
                    <span
                      class="status-pill"
                      :class="`status-${student.status}`"
                    >
                      <span class="status-dot" />
                      {{ student.status }}
                    </span>
                  </td>

                  <td>
                    <div class="table-actions">
                      <BaseButton
                        type="button"
                        variant="ghost"
                        size="sm"
                        title="Create enrollment"
                        @click="openCreateEnrollmentModal(student)"
                      >
                        <Plus :size="14" aria-hidden="true" />
                        Create Enrollment
                      </BaseButton>

                      <BaseButton
                        type="button"
                        variant="ghost"
                        size="sm"
                        title="Edit student"
                        @click="openEditModal(student)"
                      >
                        <Pencil :size="14" aria-hidden="true" />
                        Edit
                      </BaseButton>

                      <BaseButton
                        type="button"
                        variant="danger"
                        size="sm"
                        title="Delete student"
                        :disabled="deleteMutation.isPending.value"
                        @click="openDeleteConfirmation(student)"
                      >
                        <Trash2 :size="14" aria-hidden="true" />
                        Delete
                      </BaseButton>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- GLOBAL PAGINATION -->
          <BasePagination
            :current-page="currentPage"
            :last-page="totalPages"
            :total="filteredStudents.length"
            :per-page="ITEMS_PER_PAGE"
            item-label="students"
            label="Student list pagination"
            @page="currentPage = $event"
          />
        </template>
      </div>
    </BaseCard>

    <!-- CREATE STUDENT / ENROLLMENT GLOBAL MODAL -->
    <BaseModal
      v-model="showCreateStudentModal"
      :eyebrow="modalEyebrow"
      :title="modalTitle"
      :subtitle="modalSubtitle"
      :manage-focus="true"
      :dismissible="!createStudentWithEnrollmentMutation.isPending.value"
      @close="handleCreateDialogClose"
    >
      <!-- STEP 1: CREATE STUDENT FORM -->
      <div v-if="showCreateStudentForm">
        <CreateStudentForm
          :submitting="false"
          @submit="handleCreateStudent"
          @cancel="cancelCreateStudent"
        />
      </div>

      <!-- STEP 2: STUDENT ENROLLMENT FORM -->
      <div v-else-if="showEnrollmentForm">
        <StudentEnrollmentForm
          v-model="enrollmentFormData"
          :student="enrollmentStudent"
          :loading="createStudentWithEnrollmentMutation.isPending.value"
          @submit="handleCreateEnrollment"
          @cancel="cancelEnrollment"
        />
      </div>
    </BaseModal>

    <!-- CREATE ENROLLMENT FOR EXISTING STUDENT -->
    <BaseModal
      v-model="showCreateEnrollmentModal"
      eyebrow="STUDENT REGISTRATION"
      title="Create Enrollment"
      :subtitle="
        selectedEnrollmentStudent
          ? `Complete the academic information for ${selectedEnrollmentStudent.name}.`
          : 'Complete the student academic information.'
      "
      :manage-focus="true"
      :dismissible="!createEnrollmentMutation.isPending.value"
      @close="handleCreateEnrollmentModalClose"
    >
      <StudentEnrollmentForm
        v-if="selectedEnrollmentStudent"
        v-model="enrollmentFormData"
        :student="{
          id: selectedEnrollmentStudent.id,
          name: selectedEnrollmentStudent.name,
          email: selectedEnrollmentStudent.email,
        }"
        :loading="createEnrollmentMutation.isPending.value"
        @submit="handleCreateEnrollmentForStudent"
        @cancel="cancelCreateEnrollment"
      />
    </BaseModal>

    <!-- EDIT STUDENT GLOBAL MODAL -->
    <BaseModal
      v-model="showEditModal"
      :eyebrow="editModalEyebrow"
      :title="editModalTitle"
      :subtitle="editModalSubtitle"
      :manage-focus="true"
      :dismissible="!updateMutation.isPending.value"
      @close="handleEditModalClose"
    >
      <template v-if="selectedStudent">
        <div class="detail-meta">
          <p><strong>ID:</strong> {{ selectedStudent.id }}</p>
          <p><strong>Role:</strong> {{ selectedStudent.role }}</p>
          <p>
            <strong>Member since:</strong>
            {{ new Date(selectedStudent.created_at).toLocaleDateString() }}
          </p>
        </div>

        <!-- EDIT FIELDS -->
        <div class="detail-fields">
          <label>
            <span>Name</span>
            <input
              v-model="name"
              v-bind="nameAttrs"
              type="text"
              :aria-invalid="Boolean(errors.name)"
            />
            <small v-if="errors.name" class="field-error" role="alert">
              {{ errors.name }}
            </small>
          </label>

          <label>
            <span>Email</span>
            <input
              v-model="email"
              v-bind="emailAttrs"
              type="email"
              :aria-invalid="Boolean(errors.email)"
            />
            <small v-if="errors.email" class="field-error" role="alert">
              {{ errors.email }}
            </small>
          </label>

          <label>
            <span>Roll No</span>
            <input
              :value="selectedStudent.student_number ?? '—'"
              type="text"
              readonly
            />
          </label>

          <label>
            <span>Status</span>
            <select
              v-model="status"
              v-bind="statusAttrs"
              class="edit-status-select"
              :aria-invalid="Boolean(errors.status)"
            >
              <option value="active">Active</option>
              <option value="suspended">Suspended</option>
              <option value="inactive">Inactive</option>
            </select>

            <small v-if="errors.status" class="field-error" role="alert">
              {{ errors.status }}
            </small>
          </label>
        </div>

        <!-- ACTIONS -->
        <div class="actions">
          <BaseButton
            type="button"
            :disabled="
              updateMutation.isPending.value ||
              deleteMutation.isPending.value
            "
            @click="saveStudentChanges"
          >
            {{ updateMutation.isPending.value ? 'Updating...' : 'Update Student' }}
          </BaseButton>

          <template v-if="selectedStudent.status === 'active'">
            <BaseButton
              type="button"
              variant="outline"
              :disabled="
                updateMutation.isPending.value ||
                deleteMutation.isPending.value
              "
              @click="openStatusConfirmation(selectedStudent, 'suspend')"
            >
              Suspend
            </BaseButton>

            <BaseButton
              type="button"
              variant="outline"
              :disabled="
                updateMutation.isPending.value ||
                deleteMutation.isPending.value
              "
              @click="
                openStatusConfirmation(selectedStudent, 'mark-inactive')
              "
            >
              Mark Inactive
            </BaseButton>
          </template>

          <template v-else>
            <BaseButton
              type="button"
              variant="outline"
              :disabled="
                updateMutation.isPending.value ||
                deleteMutation.isPending.value
              "
              @click="openStatusConfirmation(selectedStudent, 'reactivate')"
            >
              Reactivate
            </BaseButton>
          </template>

          <BaseButton
            type="button"
            variant="danger"
            :disabled="
              deleteMutation.isPending.value ||
              updateMutation.isPending.value
            "
            @click="openDeleteConfirmation(selectedStudent)"
          >
            <Trash2 :size="16" aria-hidden="true" />
            Delete
          </BaseButton>
        </div>
      </template>
    </BaseModal>

    <!-- DELETE CONFIRMATION GLOBAL MODAL -->
    <ConfirmDialog
      :open="deleteConfirmOpen"
      title="Delete student"
      :message="
        selectedStudent
          ? `Are you sure you want to delete ${selectedStudent.email}? This action cannot be undone.`
          : 'Are you sure you want to delete this student?'
      "
      confirm-label="Delete"
      confirm-variant="danger"
      :busy="deleteMutation.isPending.value"
      @confirm="handleDelete"
      @cancel="cancelDeleteConfirmation"
    />

    <!-- STATUS CONFIRMATION GLOBAL MODAL -->
    <ConfirmDialog
      :open="statusConfirmOpen"
      :title="statusConfirmationTitle"
      :message="statusConfirmationMessage"
      :confirm-label="statusConfirmationLabel"
      :busy="updateMutation.isPending.value"
      @confirm="confirmStatusAction"
      @cancel="clearConfirmationState"
    />
  </section>
</template>

<style scoped>
.students-page {
  color: var(--text);
}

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

h1,
h2 {
  margin: 0;
}

h1 {
  font-size: clamp(28px, 2.7vw, 36px);
}

.student-list-card {
  width: 100%;
  min-width: 0;
  margin-top: 12px;
}

.student-list-wrap {
  width: 100%;
  min-width: 0;
}

.list-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  width: 100%;
  margin-bottom: 22px;
}

.list-header p {
  margin: 0;
  color: #8a849b;
  font-size: 12px;
}

.list-heading {
  min-width: 0;
}

.list-heading p {
  margin: 0;
  color: #8a849b;
  font-size: 12px;
}

/* SEARCH AND FILTER */
.filters-toolbar {
  display: grid;
  grid-template-columns: minmax(0, 280px) 180px 75px;
  align-items: center;
  gap: 10px;
  width: 100%;
  margin-bottom: 20px;
}

.search-input-wrapper,
.filter-group {
  width: 100%;
  min-width: 0;
}

.search-input-wrapper {
  display: flex;
  width: 100%;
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

.filter-group {
  width: 180px;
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
  transition: border-color 0.2s, box-shadow 0.2s;
}

.filter-input:hover {
  border-color: #c8b2f2;
}

.filter-input:focus {
  border-color: #8233f4;
  box-shadow: 0 0 0 3px #8233f41a;
}

/* GLOBAL CLEAR FILTER BUTTON */
.filters-toolbar :deep(.clear-filters-button) {
  width: 75px;
  min-width: 75px;
  height: 39px;
  min-height: 39px;
  justify-self: start;
  padding: 0 6px;
}

/* GLOBAL TABLE OVERRIDES */
.student-table {
  min-width: 1050px;
}

.student-table th:nth-child(1) {
  width: 65px;
}

.student-table th:nth-child(2) {
  width: 170px;
}

.student-table th:nth-child(3) {
  width: 360px;
}

.student-table th:nth-child(4) {
  width: 150px;
}

.student-table .actions-column {
  width: 300px;
}

/* ROW CONTENT */
.number-cell {
  color: #8a849b !important;
  font-size: 12px;
}

.roll-number {
  color: #514963;
  font-weight: 600;
  white-space: nowrap;
}

.student-info {
  display: flex;
  min-width: 0;
  flex-direction: column;
  gap: 5px;
}

.student-name {
  overflow: hidden;
  color: #302744;
  font-weight: 650;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.student-email {
  overflow: hidden;
  color: #8a849b;
  font-size: 11px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

/* STATUS */
.status-pill {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 5px 9px;
  border-radius: 20px;
  font-size: 10px;
  font-weight: 650;
  text-transform: capitalize;
  white-space: nowrap;
}

.status-active {
  background: #e8f8ef;
  color: #16845b;
}

.status-suspended {
  background: #fff0f1;
  color: #cf3f55;
}

.status-inactive {
  background: #f1eff5;
  color: #817993;
}

.status-dot {
  width: 6px;
  height: 6px;
  flex-shrink: 0;
  border-radius: 50%;
  background: currentColor;
}

/* ACTION BUTTON */
.table-actions {
  display: flex;
  align-items: center;
  justify-content: center;
  flex-wrap: nowrap;
  gap: 6px;
}

.table-actions :deep(.base-button) {
  flex-shrink: 0;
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

/* EDIT FORM */
.detail-fields {
  display: grid;
  gap: 14px;
  margin-top: 18px;
}

.detail-fields label {
  display: grid;
  gap: 8px;
  color: var(--muted);
  font-size: 13px;
}

.detail-fields input,
.edit-status-select {
  width: 100%;
  min-height: 42px;
  padding: 0 12px;
  border: 1px solid #ddd6f7;
  border-radius: 10px;
  background: #fff;
  color: var(--text);
  font-family: inherit;
  font-size: 13px;
}

.edit-status-select {
  cursor: pointer;
}

.edit-status-select:focus {
  border-color: #8233f4;
  outline: none;
  box-shadow: 0 0 0 3px #8233f41a;
}

.detail-fields input[readonly] {
  background: #f7f5ff;
}

.detail-meta {
  display: grid;
  gap: 8px;
  color: var(--muted);
}

.detail-meta p {
  margin: 0;
}

.actions {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  flex-wrap: wrap;
  gap: 10px;
  margin-top: 20px;
}

.field-error {
  color: var(--danger);
  font-size: 11px;
  font-weight: 700;
}

.empty-state-wrap {
  margin-top: 20px;
}

/* RESPONSIVE */
@media (max-width: 900px) {
  .filters-toolbar {
    grid-template-columns: minmax(0, 1fr) 180px 100px;
  }

  .student-table {
    min-width: 1000px;
  }
}

@media (max-width: 640px) {
  .page-header {
    align-items: flex-start;
  }

  .list-header {
    align-items: flex-start;
    flex-direction: column;
  }

  .filters-toolbar {
    grid-template-columns: minmax(0, 1fr) 100px;
  }

  .search-input-wrapper {
    grid-column: 1 / -1;
  }

  .filter-group {
    grid-column: 1 / 2;
    width: 100%;
  }

  .filters-toolbar :deep(.clear-filters-button) {
    grid-column: 2 / 3;
    width: 75px;
    min-width: 75px;
  }
}

/* ==========================================
   STUDENT BULK IMPORT
========================================== */

.bulk-import-section {
  margin-bottom: 24px;
  padding: 22px;
  border: 1px solid #e5e0fb;
  border-radius: 16px;
  background: #fff;
}

.bulk-import-header {
  margin-bottom: 18px;
}

.bulk-import-header h2 {
  color: var(--text);
  font-size: 19px;
  font-weight: 750;
}

.bulk-import-header p {
  margin: 7px 0 0;
  color: var(--muted);
  font-size: 13px;
  line-height: 1.6;
}

.bulk-import-controls {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  gap: 14px;
}

.bulk-import-file {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: 8px;
  min-width: 220px;
  color: var(--text);
  font-size: 12px;
  font-weight: 700;
}

.bulk-import-file input {
  width: 100%;
  min-height: 42px;
  padding: 8px;
  border: 1px solid #e2ddef;
  border-radius: 10px;
  background: #faf9ff;
  color: var(--text);
  font-size: 12px;
}

.selected-file {
  max-width: 260px;
  overflow: hidden;
  color: #6a43cc;
  font-size: 12px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.bulk-import-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.import-preview {
  margin-top: 24px;
  padding-top: 20px;
  border-top: 1px solid #eee9f8;
}

.import-preview h3 {
  margin: 0 0 14px;
  color: var(--text);
  font-size: 16px;
  font-weight: 750;
}

.import-summary {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 12px;
  margin-bottom: 16px;
}

.import-summary > div {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 15px;
  border: 1px solid #eee9f8;
  border-radius: 12px;
  background: #faf9ff;
}

.import-summary span {
  color: var(--muted);
  font-size: 12px;
}

.import-summary strong {
  color: var(--text);
  font-size: 23px;
}

.valid-count {
  color: #16834b !important;
}

.invalid-count {
  color: #dc3545 !important;
}

.import-warning,
.import-success {
  margin: 0 0 16px;
  padding: 12px 14px;
  border-radius: 10px;
  font-size: 13px;
  line-height: 1.6;
}

.import-warning {
  border: 1px solid #f4d69b;
  background: #fff9eb;
  color: #95600b;
}

.import-success {
  border: 1px solid #b9e5cc;
  background: #f0fbf4;
  color: #16834b;
}

.import-table-wrap {
  overflow-x: auto;
  border: 1px solid #e5e0fb;
  border-radius: 12px;
}

.import-table {
  width: 100%;
  min-width: 900px;
  border-collapse: collapse;
  color: var(--text);
}

.import-table th,
.import-table td {
  padding: 13px 12px;
  border-bottom: 1px solid #f0ebff;
  text-align: left;
  vertical-align: top;
  font-size: 12px;
}

.import-table th {
  background: #faf8ff;
  color: var(--muted);
  font-size: 11px;
  font-weight: 800;
  text-transform: uppercase;
}

.import-valid {
  color: #16834b;
  font-weight: 750;
}

.import-errors {
  margin: 0;
  padding-left: 17px;
  color: #dc3545;
  line-height: 1.6;
}

@media (max-width: 640px) {
  .bulk-import-section {
    padding: 16px;
  }

  .bulk-import-controls {
    align-items: stretch;
    flex-direction: column;
  }

  .bulk-import-actions {
    width: 100%;
  }

  .import-summary {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 640px) {
  .students-page > .page-header {
    flex-direction: column;
    align-items: flex-start;
    gap: 12px;
    min-width: 0;
  }

  .students-page > .page-header > :deep(.base-button) {
    max-width: 100%;
    min-width: 0;
    white-space: normal;
  }
}

</style>