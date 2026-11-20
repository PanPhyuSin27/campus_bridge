<script setup lang="ts">
import { computed, ref, watch, onMounted } from 'vue'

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
import BasePageMessage from '@/components/ui/BasePageMessage.vue'

import { usePageMessage } from '@/composables/usePageMessage'

import SubjectForm from '../components/subjects/SubjectForm.vue'
import SubjectTable from '../components/subjects/SubjectTable.vue'

import { useSubjects } from '../queries/subject.queries'

import {
  useUpdateSubject,
  useDeleteSubject,
} from '../mutations/subject.mutations'

import { getEmptySubjectForm } from '../utils/subject.utils'
import { useRouter } from 'vue-router'

import type {
  Subject,
  SubjectFormData,
  SubjectFilters,
  PaginationMeta,
} from '../interfaces/subject.interface'

// ==========================================
// GLOBAL PAGE MESSAGE
// ==========================================

const router = useRouter()

const SUBJECT_DRAFT_KEY = 'campus-bridge-subject-draft'

const {
  showSuccess,
  showError,
  clearError,
  clearMessages,
} = usePageMessage()

// ==========================================
// STATE
// ==========================================

const search = ref('')
const currentPage = ref(1)

const showModal = ref(false)
const editingId = ref<number | null>(null)

const formData = ref<SubjectFormData>(
  getEmptySubjectForm(),
)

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
// QUERY ERROR
// ==========================================

watch(error, (queryError) => {
  if (queryError) {
    showError(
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

const saving = computed(
  () =>
    updateSubject.isPending.value,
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
    ? 'Create Subject'
    : 'Update Subject',
)

// ==========================================
// CREATE MODAL
// ==========================================

function openCreateModal() {
  sessionStorage.removeItem(SUBJECT_DRAFT_KEY)

  editingId.value = null
  formData.value = getEmptySubjectForm()

  clearMessages()
  showModal.value = true
}

// ==========================================
// EDIT MODAL
// ==========================================

function openEditModal(subject: Subject) {
  editingId.value = subject.id

  formData.value = {
    subject_code: subject.subject_code,
    subject_name: subject.subject_name,
    description: subject.description ?? '',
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

  if (editingId.value === null) {
    sessionStorage.removeItem(SUBJECT_DRAFT_KEY)
  }

  editingId.value = null
  formData.value = getEmptySubjectForm()
}

// ==========================================
// CREATE / UPDATE
// ==========================================

async function submitForm() {
  clearError()

  if (
    !formData.value.subject_code.trim() ||
    !formData.value.subject_name.trim()
  ) {
    showError('Please complete all required fields.')
    return
  }

  const payload: SubjectFormData = {
    subject_code: formData.value.subject_code.trim(),
    subject_name: formData.value.subject_name.trim(),
    description: formData.value.description.trim(),
  }

  try {
    // UPDATE EXISTING SUBJECT
    if (editingId.value !== null) {
      await updateSubject.mutateAsync({
        id: editingId.value,
        data: payload,
      })

      showSuccess('Subject updated successfully.')

      showModal.value = false
      editingId.value = null
      formData.value = getEmptySubjectForm()
      currentPage.value = 1

      return
    }

    // CREATE MODE: SAVE ONLY AS TEMPORARY DRAFT
    sessionStorage.setItem(
      SUBJECT_DRAFT_KEY,
      JSON.stringify(payload),
    )

    // Close Subject Modal
    showModal.value = false

    // Go to Subject Offerings Page
    await router.push({
      name: 'admin-subject-offerings',
      query: {
        open: 'create',
        draft: '1',
      },
    })

  } catch (error: unknown) {
    console.error('Failed to continue:', error)

    showError(
      error instanceof Error
        ? error.message
        : 'Unable to continue. Please try again.',
    )
  }
}

// ==========================================
// DELETE
// ==========================================

async function handleDelete(subject: Subject) {
  const confirmed = window.confirm(
    `Are you sure you want to delete "${subject.subject_name}"?`,
  )

  if (!confirmed) return

  clearMessages()

  const wasLastItem =
    subjects.value.length === 1 &&
    currentPage.value > 1

  try {
    await deleteSubject.mutateAsync(subject.id)

    showSuccess('Subject deleted successfully.')

    if (wasLastItem) {
      currentPage.value -= 1
    }
  } catch (error: unknown) {
    console.error('Failed to delete subject:', error)

    showError(
      error instanceof Error
        ? error.message
        : 'Unable to delete subject.',
    )
  }
}

// ==========================================
// SEARCH
// ==========================================

function handleSearch() {
  clearError()
  currentPage.value = 1
}

// to open the subject Draft
onMounted(() => {
  const savedDraft = sessionStorage.getItem(SUBJECT_DRAFT_KEY)

  if (!savedDraft) return

  try {
    const draft = JSON.parse(savedDraft) as SubjectFormData

    editingId.value = null

    formData.value = {
      subject_code: draft.subject_code ?? '',
      subject_name: draft.subject_name ?? '',
      description: draft.description ?? '',
    }

    clearMessages()
    showModal.value = true
  } catch (error) {
    console.error('Unable to restore subject draft:', error)
    sessionStorage.removeItem(SUBJECT_DRAFT_KEY)
  }
})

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
    <header class="page-heading">
      <div class="heading-content">
        <div class="heading-icon">
          <BookOpen :size="22" />
        </div>

        <div>
          <h1>Subjects</h1>
          <p>
            Manage and organize your institution's subjects.
          </p>
        </div>
      </div>
    </header>

    <!-- GLOBAL PAGE MESSAGE -->
    <BasePageMessage />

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
      <form
        class="search-form"
        @submit.prevent="handleSearch"
      >
        <div class="search-input-wrapper">
          <Search :size="17" />

          <input
            v-model="search"
            type="search"
            placeholder="Search subject..."
          />
        </div>

        <BaseButton
          type="submit"
          variant="outline"
          class="search-button"
        >
          Search
        </BaseButton>
      </form>

      <!-- TABLE -->
      <SubjectTable
        :subjects="subjects"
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
      <SubjectForm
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
.academic-years-page {
  width: 100%;
  min-width: 0;
  color: #302744;
}

/* PAGE HEADING */

.page-heading {
  margin-bottom: 16px;
}

.breadcrumb-text {
  display: flex;
  align-items: center;
  gap: 9px;
  margin: 0 0 17px;
  color: #8a849b;
  font-size: 13px;
  font-weight: 500;
}

.breadcrumb-text span {
  color: #c2bbd0;
}

.breadcrumb-text a {
  color: #8a849b;
  text-decoration: none;
  transition: color 0.2s ease;
}

.breadcrumb-text a:hover {
  color: #7138e5;
}

.breadcrumb-text .breadcrumb-current {
  color: #7138e5;
  font-weight: 700;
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
    width: 100%;
  }

  .search-input-wrapper {
    width: auto;
    flex: 1;
  }
}
</style>