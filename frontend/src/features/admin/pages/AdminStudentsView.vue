<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { Pencil, Search, ShieldX, Trash2, UserCog, Plus } from '@lucide/vue'
import { useForm } from 'vee-validate'
import { toTypedSchema } from '@vee-validate/zod'
import { z } from 'zod'

import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import { useToast } from '@/composables/useToast'
import { ITEMS_PER_PAGE } from '@/constants/pagination'
import BaseClearFiltersButton from '@/components/ui/ClearFiltersButton.vue'

import {
  createStudentWithEnrollment,
  deleteStudent,
  fetchAllStudents,
  updateStudent,
} from '@/features/admin/api/adminStudents.api'

import type {
  AdminStudent,
  CreateStudentPayload,
  CreateStudentWithEnrollmentPayload,
  StudentUpdatePayload,
} from '@/features/admin/api/adminStudents.api'

import { studentEnrollmentApi } from '@/features/academic/api/studentEnrollment.api'

import CreateStudentForm from '../components/CreateStudentForm.vue'
import StudentEnrollmentForm from '@/features/academic/components/student-enrollments/StudentEnrollmentForm.vue'

import type {
  StudentEnrollmentFormData,
} from '@/features/academic/interfaces/studentEnrollment.interface'

// INITIALIZATION
const route = useRoute()
const queryClient = useQueryClient()
const toast = useToast()

// PAGE STATE
const searchQuery = ref('')
const statusFilter = ref('all')
const currentPage = ref(1)

const allowedStatusFilters = [
  'all',
  'active',
  'suspended',
  'inactive',
]

function isAllowedStatus(value: unknown): value is string {
  return (
    typeof value === 'string' &&
    allowedStatusFilters.includes(value)
  )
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

// EDIT FORM VALIDATION
const editStudentSchema = toTypedSchema(
  z.object({
    name: z.string()
      .trim()
      .min(1, 'Enter the student name.')
      .max(120, 'Name is too long.'),

    email: z.string()
      .trim()
      .min(1, 'Enter the student email.')
      .email('Enter a valid university email address.')
      .refine(
        (value) =>
          /^[A-Za-z0-9._%+-]+@ucspyay\.edu\.mm$/i.test(value),
        {
          message: 'Use a valid @ucspyay.edu.mm university email.',
        },
      ),

    status: z.enum(['active', 'suspended', 'inactive']),
  }),
)

const {
  errors,
  resetForm,
  defineField,
  handleSubmit,
} = useForm({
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
const {
  data,
  isLoading,
  isError,
} = useQuery({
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

// ERROR HANDLING
function isSafeErrorMessage(message: unknown): message is string {
  return (
    typeof message === 'string' &&
    message.length <= 240 &&
    !/(?:stack trace|sqlstate|vendor\/|#\d+\s| in \S+\.php:\d+)/i.test(message)
  )
}

function getErrorMessage(error: unknown, fallback: string): string {
  if (typeof error !== 'object' || error === null || !('response' in error)) {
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

  if (typeof validationErrors === 'object' && validationErrors !== null) {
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

function openEditModal(student: AdminStudent) {
  selectedStudentId.value = student.id
  resetEditForm(student)
  showEditModal.value = true
}

function closeEditModal() {
  showEditModal.value = false
}

function handleEditModalClose() {
  selectedStudentId.value = null
  resetEditForm()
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

const editModalTitle = computed(() =>
  selectedStudent.value?.name ?? 'Edit Student',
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
    <header class="page-header">
      <div>
        <p class="eyebrow">ADMINISTRATION</p>
        <h1>Student Management</h1>
      </div>
    </header>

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
          @cancel="handleCreateEnrollment"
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
            :disabled="updateMutation.isPending.value"
            @click="saveStudentChanges"
          >
            {{ updateMutation.isPending.value ? 'Updating...' : 'Update Student' }}
          </BaseButton>
        </div>
      </template>
    </BaseModal>

    <!-- DELETE CONFIRMATION GLOBAL MODAL -->
    <ConfirmDialog
      :open="deleteConfirmOpen"
      title="Delete student"
      :message="selectedStudent
        ? `Are you sure you want to delete ${selectedStudent.email}? This action cannot be undone.`
        : 'Are you sure you want to delete this student?'"
      confirm-label="Delete"
      confirm-variant="danger"
      :busy="deleteMutation.isPending.value"
      @confirm="handleDelete"
      @cancel="cancelDeleteConfirmation"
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
</style>
