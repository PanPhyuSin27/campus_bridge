<script setup lang="ts">
import { ref } from 'vue'

import AcademicYearForm from '../../../features/academic/components/AcademicYearForm.vue'
import AcademicYearTable from '../../../features/academic/components/AcademicYearTable.vue'

import { useAcademicYears } from '../../../features/academic/composables/useAcademicYears'

import type { AcademicYearFormData } from '../../../features/academic/types/academic'

const {
  search,
  activeFilter,
  academicYears,
  pagination,
  showModal,
  editingAcademicYear,
  isLoading,
  isSaving,
  error,
  createError,
  updateError,
  openCreateModal,
  openEditModal,
  closeModal,
  saveAcademicYear,
  removeAcademicYear,
  updateSearch,
  updateActiveFilter,
  changePage,
} = useAcademicYears()

const successMessage = ref('')

function handleSave(data: AcademicYearFormData) {
  successMessage.value = ''
  saveAcademicYear(data)
}

async function handleDelete(id: number) {
  const confirmed = window.confirm(
    'Are you sure you want to delete this academic year?',
  )

  if (!confirmed) return

  try {
    await removeAcademicYear(id)
    successMessage.value = 'Academic year deleted successfully.'
  } catch {
    successMessage.value = ''
  }
}
</script>

<template>
  <div class="academic-page">
    <div class="page-header">
      <div>
        <div class="breadcrumb-text">
          Dashboard / Academic Management / Academic Years
        </div>

        <h2>Academic Year Management</h2>

        <p class="text-muted mb-0">
          Manage academic years and their active status.
        </p>
      </div>

      <button
        class="btn btn-primary add-button"
        @click="openCreateModal"
      >
        <span class="me-2">+</span>
        Add Academic Year
      </button>
    </div>

    <div v-if="successMessage" class="alert alert-success">
      {{ successMessage }}
    </div>

    <div v-if="error" class="alert alert-danger">
      Unable to load academic years. Please try again.
    </div>

    <div
      v-if="createError || updateError"
      class="alert alert-danger"
    >
      Unable to save academic year. Please check the form and try again.
    </div>

    <AcademicYearTable
      :academic-years="academicYears"
      :pagination="pagination"
      :loading="isLoading"
      :search="search"
      :active-filter="activeFilter"
      @search="updateSearch"
      @filter="updateActiveFilter"
      @edit="openEditModal"
      @delete="handleDelete"
      @page="changePage"
    />

    <AcademicYearForm
      :visible="showModal"
      :academic-year="editingAcademicYear"
      :loading="isSaving"
      @close="closeModal"
      @submit="handleSave"
    />
  </div>
</template>

<style scoped>
.academic-page {
  padding: 24px;
}

.page-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 16px;
  margin-bottom: 24px;
  flex-wrap: wrap;
}

.breadcrumb-text {
  color: #8b8499;
  font-size: 13px;
  margin-bottom: 10px;
}

.page-header h2 {
  font-size: 25px;
  font-weight: 700;
  color: #302744;
}

.add-button {
  background: #7138e5;
  border-color: #7138e5;
  border-radius: 9px;
  padding: 10px 18px;
}

.add-button:hover {
  background: #5c2bc4;
  border-color: #5c2bc4;
}

@media (max-width: 576px) {
  .academic-page {
    padding: 14px;
  }

  .page-header h2 {
    font-size: 21px;
  }
}
</style>
