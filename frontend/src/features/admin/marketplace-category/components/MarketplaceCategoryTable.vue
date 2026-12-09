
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
  <div class="category-table-wrapper">
    <div v-if="loading" class="table-loading">
      <div class="loading-spinner" />
      <p>Loading marketplace categories...</p>
    </div>

    <template v-else>
      <div v-if="categories.length > 0" class="table-scroll">
        <table class="category-table">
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
                <div class="category-name">
                  <div class="category-icon">
                    <Tag :size="16" />
                  </div>

                  <span>
                    {{ category.name }}
                  </span>
                </div>
              </td>

              <td>
                <span class="description-text">
                  {{ category.description || '-' }}
                </span>
              </td>

              <td>
                <span class="listing-count">
                  {{ category.listings_count ?? 0 }}
                </span>
              </td>

              <td>
                <span class="date-text">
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
.category-table-wrapper {
  width: 100%;
  min-width: 0;
}

.table-scroll {
  width: 100%;
  overflow-x: auto;
}

.category-table {
  width: 100%;
  min-width: 1050px;
  border-collapse: collapse;
  text-align: left;
  table-layout: fixed;
}

.category-table thead {
  background: #f8f6fb;
}

.category-table th {
  padding: 13px 14px;
  color: #817991;
  font-size: 11px;
  font-weight: 700;
  white-space: nowrap;
  border-bottom: 1px solid #eeeaf3;
}

.category-table td {
  padding: 14px;
  color: #514963;
  font-size: 12px;
  border-bottom: 1px solid #f0edf4;
  vertical-align: middle;
}

.category-table tbody tr {
  transition: background 0.15s;
}

.category-table tbody tr:hover {
  background: #fcfbfe;
}

.number-column {
  width: 55px;
}

.category-table th:nth-child(2) {
  width: 210px;
}

.category-table th:nth-child(3) {
  width: 250px;
}

.category-table th:nth-child(4) {
  width: 100px;
}

.category-table th:nth-child(5) {
  width: 155px;
}

.category-name {
  display: flex;
  align-items: center;
  gap: 9px;
  min-width: 160px;
  color: #302744;
  font-weight: 650;
}

.category-name span {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.category-icon {
  display: grid;
  width: 32px;
  height: 32px;
  flex-shrink: 0;
  place-items: center;
  border-radius: 8px;
  background: #f2ecff;
  color: #8233f4;
}

.description-text {
  display: block;
  max-width: 230px;
  overflow: hidden;
  color: #8a849b;
  text-overflow: ellipsis;
  white-space: nowrap;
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

.date-text {
  color: #817991;
  white-space: nowrap;
}

.actions-column {
  width: 180px;
  text-align: center;
}

.action-buttons {
  display: flex;
  align-items: center;
  justify-content: center;
  flex-wrap: nowrap;
  gap: 6px;
}

.action-buttons :deep(.base-button) {
  flex-shrink: 0;
}

.table-loading {
  display: flex;
  min-height: 220px;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 12px;
  color: #8a849b;
  font-size: 12px;
}

.loading-spinner {
  width: 30px;
  height: 30px;
  border: 3px solid #eee7fa;
  border-top-color: #8233f4;
  border-radius: 50%;
  animation: spin 0.8s linear infinite;
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}
</style>
