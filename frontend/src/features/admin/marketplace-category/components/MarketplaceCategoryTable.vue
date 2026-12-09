<script setup lang="ts">
import { ref } from 'vue'

import {
  Pencil,
  Trash2,
  Tag,
} from '@lucide/vue'

import BaseButton from '@/components/ui/BaseButton.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BaseConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import BasePagination from '@/components/ui/BasePagination.vue'

import { ITEMS_PER_PAGE } from '@/constants/pagination'

import type {
  MarketplaceCategory,
} from '../interfaces/marketplaceCategory.interface'

import {
  formatMarketplaceCategoryDate,
} from '../utils/marketplaceCategory.helpers'

defineProps<{
  categories: MarketplaceCategory[]
  loading: boolean
  currentPage: number
  lastPage: number
  total: number
}>()

const emit = defineEmits<{
  edit: [category: MarketplaceCategory]
  delete: [category: MarketplaceCategory]
  page: [page: number]
}>()

// Delete confirmation dialog
const showDeleteDialog = ref(false)
const selectedCategory = ref<MarketplaceCategory | null>(null)

function openDeleteDialog(category: MarketplaceCategory) {
  selectedCategory.value = category
  showDeleteDialog.value = true
}

function closeDeleteDialog() {
  showDeleteDialog.value = false
  selectedCategory.value = null
}

function confirmDelete() {
  if (!selectedCategory.value) return

  emit('delete', selectedCategory.value)

  closeDeleteDialog()
}
</script>

<template>
  <div class="app-table-wrapper">
    <!-- Loading -->
    <div v-if="loading" class="app-table-loading">
      <div class="app-table-spinner" />
      <p>Loading marketplace categories...</p>
    </div>

    <template v-else>
      <!-- Table -->
      <div v-if="categories.length > 0" class="app-table-scroll">
        <table class="app-table">
          <thead>
            <tr>
              <th class="number-column">No.</th>
              <th>Category Name</th>
              <th>Description</th>
              <th>Listings</th>
              <th>Created Date</th>
              <th class="actions-column">Actions</th>
            </tr>
          </thead>

          <tbody>
            <tr
              v-for="(category, index) in categories"
              :key="category.id"
            >
              <td class="number-cell">
                {{ (currentPage - 1) * ITEMS_PER_PAGE + index + 1 }}
              </td>

              <td>
                <div class="table-name">
                  <div class="table-icon">
                    <Tag :size="16" />
                  </div>

                  <span>
                    {{ category.name }}
                  </span>
                </div>
              </td>

              <td>
                <span class="table-description">
                  {{ category.description || '-' }}
                </span>
              </td>

              <td>
                <span class="listing-count">
                  {{ category.listings_count ?? 0 }}
                </span>
              </td>

              <td>
                <span class="table-text">
                  {{ formatMarketplaceCategoryDate(category.created_at) }}
                </span>
              </td>

              <td>
                <div class="action-buttons">
                  <!-- Edit -->
                  <BaseButton
                    variant="ghost"
                    size="sm"
                    title="Edit category"
                    @click="emit('edit', category)"
                  >
                    <Pencil :size="14" />
                    Edit
                  </BaseButton>

                  <!-- Delete -->
                  <BaseButton
                    variant="danger"
                    size="sm"
                    title="Delete category"
                    @click="openDeleteDialog(category)"
                  >
                    <Trash2 :size="14" />
                    Delete
                  </BaseButton>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Empty State -->
      <BaseEmptyState
        v-else
        title="No marketplace categories found"
        description="There are no marketplace categories to display."
      />

      <!-- Global Pagination -->
      <BasePagination
        v-if="total > 0"
        :current-page="currentPage"
        :last-page="lastPage"
        :total="total"
        item-label="categories"
        @page="emit('page', $event)"
      />
    </template>

    <!-- Delete Confirmation Dialog -->
    <BaseConfirmDialog
      :open="showDeleteDialog"
      title="Delete Marketplace Category"
      :message="
        `Are you sure you want to delete '${selectedCategory?.name ?? 'this category'}'? This action cannot be undone.`
      "
      confirm-label="Delete Category"
      cancel-label="Cancel"
      confirm-variant="primary"
      @confirm="confirmDelete"
      @cancel="closeDeleteDialog"
    />
  </div>
</template>

<style scoped>
.app-table {
  min-width: 1050px;
}

.app-table th:nth-child(1) {
  width: 55px;
}

.app-table th:nth-child(2) {
  width: 210px;
}

.app-table th:nth-child(3) {
  width: 250px;
}

.app-table th:nth-child(4) {
  width: 100px;
}

.app-table th:nth-child(5) {
  width: 155px;
}

.app-table .actions-column {
  width: 180px;
}

.app-table .table-name {
  min-width: 160px;
}

.app-table .table-description {
  max-width: 230px;
}

.listing-count {
  display: inline-flex;
  min-width: 28px;
  align-items: center;
  justify-content: center;
  padding: 5px 9px;
  border-radius: 20px;
  background: #f2ecff;
  color: #8233f4;
  font-size: 11px;
  font-weight: 650;
}

.app-table .action-buttons {
  flex-wrap: nowrap;
  gap: 6px;
}

.app-table .action-buttons :deep(.base-button) {
  flex-shrink: 0;
}
</style>