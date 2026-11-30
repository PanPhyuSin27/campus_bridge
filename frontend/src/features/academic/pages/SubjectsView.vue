<script setup lang="ts">
import { computed, ref, watch } from 'vue'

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
// GLOBAL TOAST
// ==========================================

const toast = useToast()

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
      queryError instanceof Error
        ? queryError.message
        : 'Unable to load subjects.',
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
      error instanceof Error
        ? error.message
        : 'Unable to save subject. Please try again.',
    )
  }
}

// ==========================================
// OPEN OFFERING FOR EXISTING SUBJECT
// ==========================================

function handleAddOffering(subject: Subject) {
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
  offeringFormData.value = {
    ...getEmptySubjectOfferingForm(),

    // Preserve the selected Academic Year.
    academic_year_id:
      offeringFormData.value.academic_year_id,

    // Reuse the same Subject.
    subject_id: existingSubjectId.value ?? 0,
  }
}

// ==========================================
// FINISH OFFERING WORKFLOW
// ==========================================

function finishOfferingWorkflow() {
  showOfferingModal.value = false
  showModal.value = false

  subjectDraft.value = null
  existingSubjectId.value = null

  formData.value = getEmptySubjectForm()
  offeringFormData.value = getEmptySubjectOfferingForm()

  editingId.value = null
  currentPage.value = 1
}

// ==========================================
// CONFIRMATION DIALOG
// ==========================================

function openAnotherOfferingDialog() {
  confirmDialogType.value = 'another'
  selectedSubject.value = null
  showConfirmDialog.value = true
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

  // If the user chooses No after creating an offering,
  // finish the offering workflow.
  if (currentType === 'another') {
    finishOfferingWorkflow()
  }
}

async function confirmDialogAction() {
  if (confirmDialogType.value === 'another') {
    showConfirmDialog.value = false
    confirmDialogType.value = null

    // Keep the same Subject and reset offering fields.
    prepareAnotherOffering()

    showOfferingModal.value = true

    return
  }

  if (
    confirmDialogType.value === 'delete' &&
    selectedSubject.value
  ) {
    await confirmDeleteSubject()
  }
}

// ==========================================
// SUBMIT SUBJECT + OFFERING
// ==========================================

async function submitOfferingForm() {
  if (
    existingSubjectId.value === null &&
    !subjectDraft.value
  ) {
    toast.error('Subject information is missing.')
    return
  }

  const {
    academic_year_id,
    year_level_id,
    major_id,
    semester_id,
  } = offeringFormData.value

  if (
    !academic_year_id ||
    !year_level_id ||
    !major_id ||
    !semester_id
  ) {
    toast.warning('Please complete all required offering fields.')
    return
  }

  const offeringData = {
    academic_year_id,
    year_level_id,
    major_id,
    semester_id,
  }

  try {
    // CASE 1: CREATE NEW SUBJECT + FIRST OFFERING
    if (existingSubjectId.value === null) {
      if (!subjectDraft.value) return

      const createdOffering =
        await createSubjectWithOffering.mutateAsync({
          subject: {
            subject_code: subjectDraft.value.subject_code,
            subject_name: subjectDraft.value.subject_name,
            description: subjectDraft.value.description,
          },
          offering: offeringData,
        })

      // Save the created Subject ID.
      // All additional offerings will reuse this ID.
      existingSubjectId.value = createdOffering.subject.id

      toast.success(
        'Subject and first offering created successfully.',
      )
    }

    // CASE 2: CREATE ANOTHER OFFERING FOR THE SAME SUBJECT
    else {
      await createSubjectOffering.mutateAsync({
        ...offeringData,
        subject_id: existingSubjectId.value,
      })

      toast.success('Subject offering created successfully.')
    }

    // Show custom confirmation dialog instead of window.confirm().
    openAnotherOfferingDialog()

  } catch (error: unknown) {
    console.error('Failed to create subject offering:', error)

    toast.error(
      error instanceof Error
        ? error.message
        : 'Unable to create subject and offering. Please try again.',
    )
  }
}

// ==========================================
// CANCEL OFFERING MODAL
// ==========================================

function cancelOffering() {
  if (saving.value) return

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

    showModal.value = true

    return
  }

  // Existing Subject or already-created Subject.
  subjectDraft.value = null
  existingSubjectId.value = null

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
      error instanceof Error
        ? error.message
        : 'Unable to delete subject.',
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
        <p class="eyebrow">ACADEMIC OPERATIONS</p>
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

        <BaseButton
          type="button"
          class="add-academic-button"
          @click="openCreateModal"
        >
          <Plus :size="18" />
          Add Subject
        </BaseButton>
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

  .add-academic-button {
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
</style>
