<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import {
  Plus,
  Tags,
  Package,
  Layers,
} from '@lucide/vue'

import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseConfirmDialog from '@/components/ui/ConfirmDialog.vue'

import { useToast } from '@/composables/useToast'

import MarketplaceCategoryFilters from '../components/MarketplaceCategoryFilters.vue'
import MarketplaceCategoryTable from '../components/MarketplaceCategoryTable.vue'
import MarketplaceCategoryForm from '../components/MarketplaceCategoryForm.vue'

import { useMarketplaceCategories } from '../composables/useMarketplaceCategories'

import { useCreateMarketplaceCategory } from '../mutations/useCreateMarketplaceCategory'
import { useUpdateMarketplaceCategory } from '../mutations/useUpdateMarketplaceCategory'
import { useDeleteMarketplaceCategory } from '../mutations/useDeleteMarketplaceCategory'

import type {
  MarketplaceCategory,
  MarketplaceCategoryFormData,
} from '../interfaces/marketplaceCategory.interface'

import {
  getEmptyMarketplaceCategoryForm,
} from '../utils/marketplaceCategory.helpers'

import {
  MARKETPLACE_CATEGORY_PAGE_SIZE,
} from '../utils/marketplaceCategory.constants'

// --------------------------------------------------
// Friendly API Error Handler
// --------------------------------------------------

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
    const messages = Object.values(data.errors).flatMap(
      (value) => Array.isArray(value) ? value : [value],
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
    return 'The requested marketplace category could not be found.'
  }

  if (status === 409) {
    return data?.message ||
      'This category cannot be deleted because it is being used by marketplace listings.'
  }

  if (status === 422) {
    return data?.message ||
      'Please check your category information and try again.'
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

// --------------------------------------------------
// State
// --------------------------------------------------

const toast = useToast()

const search = ref('')
const currentPage = ref(1)
const pageSize = MARKETPLACE_CATEGORY_PAGE_SIZE

const showModal = ref(false)
const showDeleteModal = ref(false)

const editingCategory = ref<MarketplaceCategory | null>(null)
const deletingCategory = ref<MarketplaceCategory | null>(null)

const formData = ref<MarketplaceCategoryFormData>(
  getEmptyMarketplaceCategoryForm(),
)

// --------------------------------------------------
// Queries
// --------------------------------------------------

const {
  data: categoriesResponse,
  isLoading,
  error: queryError,
  refetch,
} = useMarketplaceCategories()

const categories = computed<MarketplaceCategory[]>(() => {
  return categoriesResponse.value?.data ?? []
})

// --------------------------------------------------
// Mutations
// --------------------------------------------------

const createCategory = useCreateMarketplaceCategory()
const updateCategory = useUpdateMarketplaceCategory()
const deleteCategory = useDeleteMarketplaceCategory()

const isSubmitting = computed(() => {
  return createCategory.isPending.value ||
    updateCategory.isPending.value
})

const isDeleting = computed(() => {
  return deleteCategory.isPending.value
})

// --------------------------------------------------
// Search and pagination
// --------------------------------------------------

const filteredCategories = computed(() => {
  const keyword = search.value.trim().toLowerCase()

  if (!keyword) {
    return categories.value
  }

  return categories.value.filter((category) => {
    return (
      category.name.toLowerCase().includes(keyword) ||
      (category.description ?? '').toLowerCase().includes(keyword)
    )
  })
})

const totalCategories = computed(() => categories.value.length)

const totalListings = computed(() => {
  return categories.value.reduce(
    (total, category) => total + (category.listings_count ?? 0),
    0,
  )
})

const lastPage = computed(() => {
  return Math.max(1, Math.ceil(filteredCategories.value.length / pageSize))
})

const paginatedCategories = computed(() => {
  const start = (currentPage.value - 1) * pageSize

  return filteredCategories.value.slice(
    start,
    start + pageSize,
  )
})

watch(search, () => {
  currentPage.value = 1
})

watch(lastPage, (newLastPage) => {
  if (currentPage.value > newLastPage) {
    currentPage.value = newLastPage
  }
})

// --------------------------------------------------
// Create category
// --------------------------------------------------

function openCreateModal() {
  editingCategory.value = null
  formData.value = getEmptyMarketplaceCategoryForm()
  showModal.value = true
}

// --------------------------------------------------
// Edit category
// --------------------------------------------------

function openEditModal(category: MarketplaceCategory) {
  editingCategory.value = category

  formData.value = {
    name: category.name,
    description: category.description ?? '',
  }

  showModal.value = true
}

// --------------------------------------------------
// Submit form
// --------------------------------------------------

async function handleSubmit(data: MarketplaceCategoryFormData) {
  try {
    if (editingCategory.value) {
      await updateCategory.mutateAsync({
        id: editingCategory.value.id,
        data,
      })

      toast.success('Marketplace category updated successfully.')
    } else {
      await createCategory.mutateAsync(data)

      toast.success('Marketplace category created successfully.')
    }

    showModal.value = false
    editingCategory.value = null
    formData.value = getEmptyMarketplaceCategoryForm()

    await refetch()
  } catch (error: unknown) {
    console.error('Failed to save marketplace category:', error)

    toast.error(
      getApiErrorMessage(
        error,
        'Unable to save marketplace category. Please try again.',
      ),
    )
  }
}

// --------------------------------------------------
// Delete category
// --------------------------------------------------

function openDeleteModal(category: MarketplaceCategory) {
  deletingCategory.value = category
  showDeleteModal.value = true
}

function cancelDelete() {
  if (isDeleting.value) return

  showDeleteModal.value = false
  deletingCategory.value = null
}

async function handleDelete() {
  if (!deletingCategory.value || isDeleting.value) return

  try {
    await deleteCategory.mutateAsync(deletingCategory.value.id)

    showDeleteModal.value = false
    deletingCategory.value = null

    toast.success('Marketplace category deleted successfully.')

    await refetch()
  } catch (error: unknown) {
    console.error('Failed to delete marketplace category:', error)

    showDeleteModal.value = false
    deletingCategory.value = null

    toast.error(
      getApiErrorMessage(
        error,
        'Unable to delete marketplace category. Please try again.',
      ),
    )
  }
}

// --------------------------------------------------
// Pagination
// --------------------------------------------------

function handlePageChange(page: number) {
  currentPage.value = page
}

// --------------------------------------------------
// Query error
// --------------------------------------------------

watch(
  queryError,
  (error) => {
    if (error) {
      toast.error(
        getApiErrorMessage(
          error,
          'Unable to load marketplace categories. Please try again.',
        ),
      )
    }
  },
)
</script>

<template>
  <div class="marketplace-category-page">

    <!-- Page Heading -->
    <header class="page-header">
      <div class="page-heading-content">
        <div>
          <p class="eyebrow">ADMINISTRATION</p>
          <h1 id="marketplace-categories-title">
            Marketplace Categories
          </h1>
        </div>
      </div>

      <BaseButton
        variant="primary"
        :disabled="isSubmitting || isDeleting"
        @click="openCreateModal"
      >
        <Plus :size="18" />
        Add Category
      </BaseButton>
    </header>

    <!-- Statistics -->
    <div class="stats-grid">

      <BaseCard class="stat-card">
        <div class="stat-content">
          <div>
            <p class="stat-label">Total Categories</p>
            <h2 class="stat-value">
              {{ totalCategories }}
            </h2>
          </div>

          <div class="stat-icon purple">
            <Tags :size="22" />
          </div>
        </div>
      </BaseCard>

      <BaseCard class="stat-card">
        <div class="stat-content">
          <div>
            <p class="stat-label">Total Listings</p>
            <h2 class="stat-value">
              {{ totalListings }}
            </h2>
          </div>

          <div class="stat-icon blue">
            <Package :size="22" />
          </div>
        </div>
      </BaseCard>

      <BaseCard class="stat-card">
        <div class="stat-content">
          <div>
            <p class="stat-label">Categories With Listings</p>
            <h2 class="stat-value">
              {{
                categories.filter(
                  (category) => (category.listings_count ?? 0) > 0,
                ).length
              }}
            </h2>
          </div>

          <div class="stat-icon lavender">
            <Layers :size="22" />
          </div>
        </div>
      </BaseCard>

    </div>

    <!-- Category List -->
    <BaseCard class="category-list-card">

      <div class="list-header">
        <div>
          <h2 class="section-title">
            Category List
          </h2>

          <p class="section-description">
            View, create, edit, and manage marketplace categories.
          </p>
        </div>

        <span class="total-badge">
          {{ filteredCategories.length }} Categories
        </span>
      </div>

      <!-- Filters -->
      <div class="filters-wrapper">
        <MarketplaceCategoryFilters
          v-model="search"
        />
      </div>

      <!-- Table -->
      <MarketplaceCategoryTable
        :categories="paginatedCategories"
        :loading="isLoading"
        :current-page="currentPage"
        :last-page="lastPage"
        :total="filteredCategories.length"
        @edit="openEditModal"
        @delete="openDeleteModal"
        @page="handlePageChange"
      />

    </BaseCard>

    <!-- Create / Edit Modal -->
    <BaseModal
      v-model="showModal"
      :title="
        editingCategory
          ? 'Edit Marketplace Category'
          : 'Add Marketplace Category'
      "
    >
      <MarketplaceCategoryForm
        :initial-data="formData"
        :is-submitting="isSubmitting"
        @submit="handleSubmit"
        @cancel="showModal = false"
      />
    </BaseModal>

    <!-- Delete Confirmation Dialog -->
    <BaseConfirmDialog
      :open="showDeleteModal"
      title="Delete Marketplace Category"
      :message="
        `Are you sure you want to delete '${deletingCategory?.name ?? 'this category'}'? Categories that are being used by marketplace listings cannot be deleted.`
      "
      confirm-label="Delete Category"
      cancel-label="Cancel"
      confirm-variant="danger"
      :busy="isDeleting"
      @confirm="handleDelete"
      @cancel="cancelDelete"
    />

  </div>
</template>

<style scoped>
.marketplace-category-page {
  display: flex;
  flex-direction: column;
  gap: 24px;
  width: 100%;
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

.page-header h1 {
  margin: 0;
  font-size: clamp(28px, 2.7vw, 36px);
}

/* Statistics */

.stats-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 18px;
}

.stat-card {
  padding: 20px;
}

.stat-content {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.stat-label {
  margin: 0 0 10px;
  color: #858092;
  font-size: 13px;
  font-weight: 500;
}

.stat-value {
  margin: 0;
  color: #302744;
  font-size: 27px;
  font-weight: 700;
}

.stat-icon {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 46px;
  height: 46px;
  border-radius: 13px;
}

.stat-icon.purple {
  background: #f0eaff;
  color: #7138e5;
}

.stat-icon.blue {
  background: #eaf3ff;
  color: #397bd8;
}

.stat-icon.lavender {
  background: #f5edff;
  color: #9252d8;
}

/* Category List */

.category-list-card {
  padding: 22px;
}

.list-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  margin-bottom: 20px;
}

.section-title {
  margin: 0;
  color: #302744;
  font-size: 18px;
  font-weight: 700;
}

.section-description {
  margin: 6px 0 0;
  color: #858092;
  font-size: 13px;
}

.total-badge {
  padding: 7px 12px;
  border-radius: 20px;
  background: #f0eaff;
  color: #7138e5;
  font-size: 12px;
  font-weight: 600;
  white-space: nowrap;
}

.filters-wrapper {
  margin-bottom: 18px;
}

/* Responsive */

@media (max-width: 900px) {
  .stats-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 640px) {
  .page-header {
    align-items: flex-start;
  }

  .page-title {
    font-size: 20px;
  }

  .stats-grid {
    grid-template-columns: 1fr;
  }

  .list-header {
    align-items: flex-start;
    flex-direction: column;
  }

  .category-list-card {
    padding: 16px;
  }
}
</style>
