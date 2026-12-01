<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

import {
  Plus,
  Search,
  BookOpen,
  CheckCircle,
  Layers,
} from '@lucide/vue'

import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseConfirmDialog from '@/components/ui/ConfirmDialog.vue'

import { useToast } from '@/composables/useToast'

import SubjectForm from '../components/subjects/SubjectForm.vue'
import SubjectTable from '../components/subjects/SubjectTable.vue'
import SubjectOfferingForm from '../components/subject-offerings/SubjectOfferingForm.vue'

import { useSubjects } from '../queries/subject.queries'
import { useAcademicYears } from '../queries/academicYear.queries'

import {
  useUpdateSubject,
  useDeleteSubject,
} from '../mutations/subject.mutations'

import {
  useCreateSubjectOffering,
  useCreateSubjectWithOffering,
} from '../mutations/subjectOffering.mutations'

import { getEmptySubjectForm } from '../utils/subject.utils'
import { getEmptySubjectOfferingForm } from '../utils/subjectOffering.utils'

import type {
  Subject,
  SubjectFormData,
  SubjectFilters,
  PaginationMeta,
} from '../interfaces/subject.interface'

import type {
  SubjectOfferingFormData,
} from '../interfaces/subjectOffering.interface'

// ==========================================
// ROUTER
// ==========================================

const router = useRouter()

function goToSubjectOfferings() {
  router.push({
    name: 'admin-subject-offerings',
  })
}

// ==========================================
// GLOBAL TOAST
// ==========================================

const toast = useToast()

// ==========================================
// FRIENDLY API ERROR MESSAGE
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

  // Laravel validation errors (422)
  if (status === 422 && data?.errors) {
    const messages = Object.values(data.errors).flatMap(
      (value) => Array.isArray(value) ? value : [value],
    )

    const firstError = messages.find(
      (message) => typeof message === 'string',
    )

    if (firstError) return firstError
  }

  // Common HTTP errors
  if (status === 401) {
    return 'Your session has expired. Please log in again.'
  }

  if (status === 403) {
    return 'You do not have permission to perform this action.'
  }

  if (status === 404) {
    return 'The requested subject could not be found.'
  }

  if (status === 409) {
    return data?.message || 'This subject conflicts with existing data.'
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

  // Network error
  if (!response) {
    return 'Unable to connect to the server. Please check your internet connection.'
  }

  return data?.message || fallback
}

// ==========================================
// STATE
// ==========================================

const search = ref('')
const currentPage = ref(1)

// Subject Modal
const showModal = ref(false)
const editingId = ref<number | null>(null)

const formData = ref<SubjectFormData>(
  getEmptySubjectForm(),
)

// Subject Offering Modal
const showOfferingModal = ref(false)

const subjectDraft = ref<SubjectFormData | null>(null)

// null means the Subject has not been created yet.
const existingSubjectId = ref<number | null>(null)

// Year Level will be locked only after the first offering succeeds.
const lockedYearLevelId = ref<number | null>(null)

// Control Year Level Read Only state.
const lockYearLevel = computed(
  () => lockedYearLevelId.value !== null,
)

const offeringFormData = ref<SubjectOfferingFormData>(
  getEmptySubjectOfferingForm(),
)

// Confirmation Dialog
type ConfirmDialogType = 'delete' | 'another' | null

const showConfirmDialog = ref(false)
const confirmDialogType = ref<ConfirmDialogType>(null)
const selectedSubject = ref<Subject | null>(null)

// ==========================================
// SEARCH WATCHER
// ==========================================

watch(search, () => {
  currentPage.value = 1
})

// ==========================================
// TANSTACK QUERY
// ==========================================

const filters = computed<SubjectFilters>(() => ({
  search: search.value.trim() || undefined,
  page: currentPage.value,
  per_page: 10,
}))

const {
  data,
  isPending,
  isFetching,
  error,
} = useSubjects(filters)

const subjects = computed<Subject[]>(
  () => data.value?.data ?? [],
)

const pagination = computed<PaginationMeta>(() =>
  data.value?.meta ?? {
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
// ACADEMIC YEARS
// ==========================================

const {
  data: academicYearsData,
  isPending: academicYearsLoading,
} = useAcademicYears({ per_page: 100 })

const academicYears = computed(
  () => academicYearsData.value?.data ?? [],
)

function isActiveYear(value: unknown): boolean {
  return (
    value === true ||
    value === 1 ||
    value === '1' ||
    value === 'true'
  )
}

const activeAcademicYear = computed(
  () =>
    academicYears.value.find(
      (year) => isActiveYear(year.is_active),
    ) ?? null,
)

// Automatically select active academic year.
watch(
  activeAcademicYear,
  (year) => {
    if (
      year &&
      showOfferingModal.value &&
      !offeringFormData.value.academic_year_id
    ) {
      offeringFormData.value.academic_year_id = year.id
    }
  },
  { immediate: true },
)

// ==========================================
// QUERY ERROR
// ==========================================

watch(error, (queryError) => {
  if (queryError) {
    toast.error(
      getApiErrorMessage(
        queryError,
        'Unable to load subjects. Please try again.',
      ),
    )
  }
})

// ==========================================
// TANSTACK MUTATIONS
// ==========================================

const updateSubject = useUpdateSubject()
const deleteSubject = useDeleteSubject()

const createSubjectOffering = useCreateSubjectOffering()
const createSubjectWithOffering = useCreateSubjectWithOffering()

const saving = computed(
  () =>
    updateSubject.isPending.value ||
    createSubjectOffering.isPending.value ||
    createSubjectWithOffering.isPending.value,
)

const deleting = computed(
  () => deleteSubject.isPending.value,
)

// ==========================================
// COMPUTED
// ==========================================

const modalTitle = computed(() =>
  editingId.value === null
    ? 'Create Subject'
    : 'Edit Subject',
)

const submitLabel = computed(() =>
  editingId.value === null
    ? 'Continue to Offering'
    : 'Update Subject',
)

const lockedSubject = computed(() => {
  if (!subjectDraft.value) return null

  return {
    subject_code: subjectDraft.value.subject_code,
    subject_name: subjectDraft.value.subject_name,
  }
})

// Confirmation dialog content
const confirmDialogTitle = computed(() => {
  if (confirmDialogType.value === 'delete') {
    return 'Delete Subject'
  }

  return 'Create Another Offering'
})

const confirmDialogMessage = computed(() => {
  if (confirmDialogType.value === 'delete') {
    return `Are you sure you want to delete "${selectedSubject.value?.subject_name ?? 'this subject'}"? This action cannot be undone.`
  }

  return (
    'Subject Offering Created Successfully!\n\n' +
    'The subject has been successfully added. ' +
    'Would you like to offer this subject to another major?'
  )
})

const confirmDialogLabel = computed(() => {
  if (confirmDialogType.value === 'delete') {
    return 'Delete Subject'
  }

  return 'Yes, Add Another'
})

// ==========================================
// CREATE SUBJECT MODAL
// ==========================================

function openCreateModal() {
  editingId.value = null

  formData.value = getEmptySubjectForm()

  subjectDraft.value = null
  existingSubjectId.value = null
  lockedYearLevelId.value = null

  showModal.value = true
}

// ==========================================
// EDIT SUBJECT MODAL
// ==========================================

function openEditModal(subject: Subject) {
  editingId.value = subject.id

  formData.value = {
    subject_code: subject.subject_code,
    subject_name: subject.subject_name,
    description: subject.description ?? '',
  }

  showModal.value = true
}

// ==========================================
// CLOSE SUBJECT MODAL
// ==========================================

function closeModal() {
  if (saving.value) return

  showModal.value = false

  editingId.value = null
  formData.value = getEmptySubjectForm()
}

// ==========================================
// OPEN OFFERING MODAL FOR NEW SUBJECT
// ==========================================

function openOfferingForNewSubject(
  subject: SubjectFormData,
) {
  subjectDraft.value = {
    subject_code: subject.subject_code,
    subject_name: subject.subject_name,
    description: subject.description,
  }

  existingSubjectId.value = null
  lockedYearLevelId.value = null

  offeringFormData.value = {
    ...getEmptySubjectOfferingForm(),
    academic_year_id: activeAcademicYear.value?.id ?? 0,
  }

  showModal.value = false
  showOfferingModal.value = true
}

// ==========================================
// CREATE / UPDATE SUBJECT
// ==========================================

async function submitForm() {
  if (
    !formData.value.subject_code.trim() ||
    !formData.value.subject_name.trim()
  ) {
    toast.warning('Please complete all required fields.')
    return
  }

  const payload: SubjectFormData = {
    subject_code: formData.value.subject_code.trim(),
    subject_name: formData.value.subject_name.trim(),
    description: formData.value.description.trim(),
  }

  try {
    if (editingId.value !== null) {
      await updateSubject.mutateAsync({
        id: editingId.value,
        data: payload,
      })

      toast.success('Subject updated successfully.')

      showModal.value = false
      editingId.value = null
      formData.value = getEmptySubjectForm()

      currentPage.value = 1

      return
    }

    // Keep the new Subject temporarily.
    // The backend creates it together with the first offering.
    openOfferingForNewSubject(payload)

  } catch (error: unknown) {
    console.error('Failed to submit subject:', error)

    toast.error(
      getApiErrorMessage(
        error,
        'Unable to save subject. Please try again.',
      ),
    )
  }
}

// ==========================================
// OPEN OFFERING FOR EXISTING SUBJECT
// ==========================================

function handleAddOffering(subject: Subject) {
  // Reset lock for the first offering of this workflow.
  lockedYearLevelId.value = null

  subjectDraft.value = {
    subject_code: subject.subject_code,
    subject_name: subject.subject_name,
    description: subject.description ?? '',
  }

  existingSubjectId.value = subject.id

  offeringFormData.value = {
    ...getEmptySubjectOfferingForm(),
    academic_year_id: activeAcademicYear.value?.id ?? 0,
    subject_id: subject.id,
  }

  showOfferingModal.value = true
}

// ==========================================
// RESET OFFERING FIELDS FOR ANOTHER OFFERING
// ==========================================

function prepareAnotherOffering() {
  console.log(
    'SUBJECT ID BEFORE ADD ANOTHER:',
    existingSubjectId.value,
  )

  console.log(
    'LOCKED YEAR LEVEL BEFORE ADD ANOTHER:',
    lockedYearLevelId.value,
  )

  if (
    typeof existingSubjectId.value !== 'number' ||
    existingSubjectId.value <= 0
  ) {
    console.error(
      'Subject ID missing:',
      existingSubjectId.value,
    )

    toast.error('Subject ID is missing.')
    return
  }

  if (
    typeof lockedYearLevelId.value !== 'number' ||
    lockedYearLevelId.value <= 0
  ) {
    console.error(
      'Year Level ID missing:',
      lockedYearLevelId.value,
    )

    toast.error('Year Level is missing.')
    return
  }

  const savedSubjectId = existingSubjectId.value
  const savedYearLevelId = lockedYearLevelId.value
  const savedAcademicYearId =
    offeringFormData.value.academic_year_id

  offeringFormData.value = {
    ...getEmptySubjectOfferingForm(),
    academic_year_id: savedAcademicYearId,
    year_level_id: savedYearLevelId,
    subject_id: savedSubjectId,
  }

  showConfirmDialog.value = false
  showOfferingModal.value = true

  console.log(
    'SUBJECT ID AFTER PREPARING:',
    existingSubjectId.value,
  )

  console.log(
    'YEAR LEVEL AFTER PREPARING:',
    offeringFormData.value.year_level_id,
  )
}

// ==========================================
// FINISH OFFERING WORKFLOW
// ==========================================

function finishOfferingWorkflow() {
  showOfferingModal.value = false
  showConfirmDialog.value = false

  subjectDraft.value = null
  existingSubjectId.value = null
  lockedYearLevelId.value = null
  selectedSubject.value = null

  offeringFormData.value = getEmptySubjectOfferingForm()
}

// ==========================================
// CONFIRMATION DIALOG
// ==========================================

function openAnotherOfferingDialog() {
  confirmDialogType.value = 'another'
  selectedSubject.value = null

  // Open the confirmation dialog first.
  showConfirmDialog.value = true

  // Hide the offering modal without triggering cancelOffering().
  showOfferingModal.value = false
}

function openDeleteDialog(subject: Subject) {
  selectedSubject.value = subject
  confirmDialogType.value = 'delete'
  showConfirmDialog.value = true
}

function closeConfirmDialog() {
  if (deleting.value) return

  const currentType = confirmDialogType.value

  showConfirmDialog.value = false
  confirmDialogType.value = null
  selectedSubject.value = null

  // No, Finish
  if (currentType === 'another') {
    finishOfferingWorkflow()
  }
}

function confirmDialogAction() {
  if (confirmDialogType.value === 'another') {
    console.log(
      'SUBJECT ID WHEN CONFIRM CLICKED:',
      existingSubjectId.value,
    )

    console.log(
      'YEAR LEVEL WHEN CONFIRM CLICKED:',
      lockedYearLevelId.value,
    )

    if (
      typeof existingSubjectId.value !== 'number' ||
      existingSubjectId.value <= 0
    ) {
      console.error(
        'Subject ID missing:',
        existingSubjectId.value,
      )

      toast.error('Subject ID is missing.')
      return
    }

    if (
      typeof lockedYearLevelId.value !== 'number' ||
      lockedYearLevelId.value <= 0
    ) {
      console.error(
        'Year Level missing:',
        lockedYearLevelId.value,
      )

      toast.error('Year Level is missing.')
      return
    }

    showConfirmDialog.value = false

    prepareAnotherOffering()
    return
  }

  if (confirmDialogType.value === 'delete') {
    confirmDeleteSubject()
  }
}

// ==========================================
// SUBMIT SUBJECT + OFFERING
// ==========================================

async function submitOfferingForm() {
  const {
    academic_year_id,
    year_level_id,
    major_id,
    semester_id,
  } = offeringFormData.value

  // Validate offering fields.
  if (
    !academic_year_id ||
    !year_level_id ||
    !major_id ||
    !semester_id
  ) {
    toast.warning('Please complete all required offering fields.')
    return
  }

  // Validate Subject draft when creating a new Subject.
  if (
    existingSubjectId.value === null &&
    !subjectDraft.value
  ) {
    toast.error('Subject information is missing.')
    return
  }

  // When Year Level is locked, use the saved Year Level ID.
  const finalYearLevelId =
    lockedYearLevelId.value !== null
      ? lockedYearLevelId.value
      : year_level_id

  const offeringData = {
    academic_year_id,
    year_level_id: finalYearLevelId,
    major_id,
    semester_id,
  }

  try {
    // CASE 1: CREATE NEW SUBJECT + FIRST OFFERING
    if (existingSubjectId.value === null) {
      const draft = subjectDraft.value

      if (!draft) return

      const response =
        await createSubjectWithOffering.mutateAsync({
          subject: {
            subject_code: draft.subject_code,
            subject_name: draft.subject_name,
            description: draft.description,
          },
          offering: offeringData,
        })

      console.log(
        'CREATE SUBJECT WITH OFFERING RESPONSE:',
        response,
      )

      const subjectId = response?.subject?.id

      console.log('SUBJECT ID FROM RESPONSE:', subjectId)

      if (
        typeof subjectId !== 'number' ||
        subjectId <= 0
      ) {
        console.error(
          'Invalid Subject ID:',
          response,
        )

        toast.error(
          'Subject ID was not returned. Please try again or contact the administrator.',
        )

        return
      }

      // Save Subject ID after successful creation.
      existingSubjectId.value = subjectId

      // Save Year Level only after first offering succeeds.
      lockedYearLevelId.value = offeringData.year_level_id

      console.log(
        'SAVED EXISTING SUBJECT ID:',
        existingSubjectId.value,
      )

      console.log(
        'SAVED YEAR LEVEL ID:',
        lockedYearLevelId.value,
      )

      toast.success(
        'Subject and first offering created successfully.',
      )
    }

    // CASE 2: CREATE ANOTHER OFFERING
    else {
      const subjectId = existingSubjectId.value

      if (
        typeof subjectId !== 'number' ||
        subjectId <= 0
      ) {
        console.error(
          'Missing Subject ID:',
          subjectId,
        )

        toast.error('Subject ID is missing.')
        return
      }

      console.log(
        'SUBJECT ID FOR ADDITIONAL OFFERING:',
        subjectId,
      )

      await createSubjectOffering.mutateAsync({
        ...offeringData,
        subject_id: subjectId,
      })

      // If this is the first offering for an existing subject,
      // save its Year Level for the next offering.
      if (lockedYearLevelId.value === null) {
        lockedYearLevelId.value =
          offeringData.year_level_id
      }

      console.log(
        'SAVED YEAR LEVEL FOR NEXT OFFERING:',
        lockedYearLevelId.value,
      )

      toast.success(
        'Subject offering created successfully.',
      )
    }

    // Ask whether to add another offering.
    openAnotherOfferingDialog()

  } catch (error: unknown) {
    console.error(
      'Failed to create subject offering:',
      error,
    )

    toast.error(
      getApiErrorMessage(
        error,
        'Unable to create subject and offering. Please try again.',
      ),
    )
  }
}

// ==========================================
// CANCEL OFFERING MODAL
// ==========================================

function cancelOffering() {
  if (saving.value) return

  // Prevent accidental reset while the confirmation
  // dialog is asking whether to add another offering.
  if (showConfirmDialog.value) return

  showOfferingModal.value = false

  // If this is a new Subject that has not been saved,
  // return to Subject Form with previous data.
  if (
    existingSubjectId.value === null &&
    subjectDraft.value
  ) {
    formData.value = {
      subject_code: subjectDraft.value.subject_code,
      subject_name: subjectDraft.value.subject_name,
      description: subjectDraft.value.description,
    }

    lockedYearLevelId.value = null
    showModal.value = true

    return
  }

  // Existing Subject or already-created Subject.
  subjectDraft.value = null
  existingSubjectId.value = null
  lockedYearLevelId.value = null

  offeringFormData.value = getEmptySubjectOfferingForm()
}

// ==========================================
// DELETE SUBJECT
// ==========================================

async function confirmDeleteSubject() {
  if (!selectedSubject.value || deleting.value) return

  const subject = selectedSubject.value

  const wasLastItem =
    subjects.value.length === 1 &&
    currentPage.value > 1

  try {
    await deleteSubject.mutateAsync(subject.id)

    toast.success('Subject deleted successfully.')

    showConfirmDialog.value = false
    confirmDialogType.value = null
    selectedSubject.value = null

    if (wasLastItem) {
      currentPage.value -= 1
    }
  } catch (error: unknown) {
    console.error('Failed to delete subject:', error)

    toast.error(
      getApiErrorMessage(
        error,
        'Unable to delete subject. Please try again.',
      ),
    )
  }
}

// ==========================================
// PAGINATION
// ==========================================

function handlePageChange(page: number) {
  currentPage.value = page
}
</script>

<template>
  <section class="academic-years-page space-y-6">

    <!-- PAGE HEADING -->
    <header class="page-header">
      <div>
        <RouterLink
          :to="{ name: 'admin-academics' }"
          class="eyebrow academic-management-link"
        >
          ACADEMIC MANAGEMENT
        </RouterLink>
        <h1>Subjects</h1>
      </div>
    </header>

    <!-- STATISTICS -->
    <section class="stats-grid">

      <BaseCard padded class="stat-card">
        <div class="stat-content">
          <div>
            <p>Total Subjects</p>
            <h2>{{ pagination.total }}</h2>
          </div>

          <div class="stat-icon total-icon">
            <BookOpen :size="23" />
          </div>
        </div>
      </BaseCard>

      <BaseCard padded class="stat-card">
        <div class="stat-content">
          <div>
            <p>Displayed (Current Page)</p>
            <h2 class="active-number">
              {{ subjects.length }}
            </h2>
          </div>

          <div class="stat-icon active-icon">
            <CheckCircle :size="23" />
          </div>
        </div>
      </BaseCard>

      <BaseCard padded class="stat-card">
        <div class="stat-content">
          <div>
            <p>Subjects Per Page</p>
            <h2 class="inactive-number">
              {{ pagination.per_page }}
            </h2>
          </div>

          <div class="stat-icon inactive-icon">
            <Layers :size="23" />
          </div>
        </div>
      </BaseCard>

    </section>

    <!-- SUBJECT LIST -->
    <BaseCard padded class="academic-list-card">

      <!-- SECTION HEADER -->
      <div class="list-header">
        <div class="list-heading">
          <h2>Subject List</h2>
          <p>View and manage all subjects.</p>
        </div>

        <!-- ACTION BUTTONS -->
        <div class="list-header-actions">

          <!-- SUBJECT OFFERINGS NAVIGATION -->
          <BaseButton
            type="button"
            variant="outline"
            class="offering-navigation-button"
            @click="goToSubjectOfferings"
          >
            <Layers :size="18" />
            Subject Offerings
          </BaseButton>

          <!-- ADD SUBJECT -->
          <BaseButton
            type="button"
            class="add-academic-button"
            @click="openCreateModal"
          >
            <Plus :size="18" />
            Add Subject
          </BaseButton>

        </div>
      </div>

      <!-- SEARCH -->
      <div class="search-form">
        <div class="search-input-wrapper">
          <Search :size="17" />

          <input
            v-model="search"
            type="search"
            placeholder="Search subject..."
          />
        </div>
      </div>

      <SubjectTable
        :subjects="subjects"
        :loading="loading"
        :pagination="pagination"
        @edit="openEditModal"
        @delete="openDeleteDialog"
        @page="handlePageChange"
        @add-offering="handleAddOffering"
      />

    </BaseCard>

    <!-- CREATE / EDIT SUBJECT MODAL -->
    <BaseModal
      v-model="showModal"
      :title="modalTitle"
      @close="closeModal"
    >
      <SubjectForm
        v-model="formData"
        :loading="saving"
        :submit-label="submitLabel"
        @submit="submitForm"
        @cancel="closeModal"
      />
    </BaseModal>

    <!-- SUBJECT OFFERING MODAL -->
    <BaseModal
      v-model="showOfferingModal"
      title="Create Subject Offering"
      @close="cancelOffering"
    >
      <SubjectOfferingForm
        v-model="offeringFormData"
        :loading="saving || academicYearsLoading"
        :locked-subject="lockedSubject"
        :lock-year-level="lockYearLevel"
        :submit-label="
          existingSubjectId === null
            ? 'Create Subject and Offering'
            : 'Create Subject Offering'
        "
        @submit="submitOfferingForm"
        @cancel="cancelOffering"
      />
    </BaseModal>

    <!-- GLOBAL CONFIRMATION DIALOG -->
    <BaseConfirmDialog
      :open="showConfirmDialog"
      :title="confirmDialogTitle"
      :message="confirmDialogMessage"
      :confirm-label="confirmDialogLabel"
      :cancel-label="
        confirmDialogType === 'another'
          ? 'No, Finish'
          : 'Cancel'
      "
      confirm-variant="primary"
      :busy="deleting"
      @confirm="confirmDialogAction"
      @cancel="closeConfirmDialog"
    />

  </section>
</template>

<style scoped>
.academic-years-page {
  width: 100%;
  min-width: 0;
  color: #302744;
}

/* PAGE HEADER */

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
  font-size: 13px;
}

.stat-content h2 {
  margin: 9px 0 0;
  color: #302744;
  font-size: 26px;
  font-weight: 750;
}

.stat-content .active-number {
  color: #16845b;
}

.stat-content .inactive-number {
  color: #817993;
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

.inactive-icon {
  background: #f1eff5;
  color: #817993;
}

/* ACADEMIC LIST CARD */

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

/* LIST HEADER ACTIONS */

.list-header-actions {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-shrink: 0;
}

.add-academic-button {
  flex-shrink: 0;
  white-space: nowrap;
}

.offering-navigation-button {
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

.offering-navigation-button:hover {
  background-color: #6c2dea !important;
  color: #ffffff !important;
  border-color: #6c2dea !important;
}

.offering-navigation-button:focus {
  outline: none;
  box-shadow: 0 0 0 3px rgba(108, 45, 234, 0.15);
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
  width: 260px;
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

.search-button {
  flex-shrink: 0;
}

/* RESPONSIVE */

@media (max-width: 900px) {
  .stats-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 640px) {
  .page-header {
    flex-wrap: wrap;
  }

  .stats-grid {
    grid-template-columns: 1fr;
  }

  .list-header {
    align-items: flex-start;
    flex-wrap: wrap;
  }

  .list-header-actions {
    width: 100%;
    flex-direction: column;
    align-items: stretch;
  }

  .add-academic-button {
    width: 100%;
  }

  .offering-navigation-button {
    width: 100%;
  }

  .search-form {
    width: 100%;
  }

  .search-input-wrapper {
    width: auto;
    flex: 1;
  }
}

.academic-management-link {
  display: inline-block;
  text-decoration: none;
  cursor: pointer;
}

.academic-management-link:hover {
  color: #8f50f8;
  text-decoration: none;
}
</style>