<script setup lang="ts">
import {
  Pencil,
  Trash2,
  School,
} from '@lucide/vue'

import BaseButton from '../../../../components/ui/BaseButton.vue'
import BaseEmptyState from '../../../../components/ui/BaseEmptyState.vue'
import BasePagination from '../../../../components/ui/BasePagination.vue'

import type {
  YearLevel,
  PaginationMeta,
} from '../../interfaces/yearLevel.interface'

import { formatYearLevelDate } from '../../utils/yearLevel.utils'

defineProps<{
  yearLevels: YearLevel[]
  loading: boolean
  pagination: PaginationMeta
}>()

const emit = defineEmits<{
  edit: [yearLevel: YearLevel]
  delete: [yearLevel: YearLevel]
  page: [page: number]
}>()
</script>

<template>
  <div class="app-table-wrapper">
    <!-- Loading -->
    <div v-if="loading" class="app-table-loading">
      <div class="app-table-spinner" />
      <p>Loading year levels...</p>
    </div>

    <template v-else>
      <!-- Empty State -->
      <BaseEmptyState
        v-if="yearLevels.length === 0"
        title="No Year Levels Found"
        description="There are currently no year levels to display."
      >
        <template #icon>
          <School :size="36" />
        </template>
      </BaseEmptyState>

      <!-- Table -->
      <template v-else>
        <div class="app-table-scroll">
          <table class="app-table">
            <thead>
              <tr>
                <th class="number-column">No.</th>
                <th>Year Level</th>
                <th>Sort Order</th>
                <th>Created Date</th>
                <th class="actions-column">Actions</th>
              </tr>
            </thead>

            <tbody>
              <tr
                v-for="(yearLevel, index) in yearLevels"
                :key="yearLevel.id"
              >
                <td class="number-cell">
                  {{ (pagination.current_page - 1) * pagination.per_page + index + 1 }}
                </td>
                <td>
                  <div class="table-name">
                    <span>{{ yearLevel.name }}</span>
                  </div>
                </td>

                <td>
                  <span class="sort-order-badge">
                    {{ yearLevel.sort_order }}
                  </span>
                </td>

                <td>
                  <span class="table-text">
                    {{ formatYearLevelDate(yearLevel.created_at) }}
                  </span>
                </td>

                <td>
                  <div class="action-buttons">
                    <BaseButton
                      variant="ghost"
                      size="sm"
                      title="Edit year level"
                      @click="emit('edit', yearLevel)"
                    >
                      <Pencil :size="14" />
                      Edit
                    </BaseButton>

                    <BaseButton
                      variant="danger"
                      size="sm"
                      title="Delete year level"
                      @click="emit('delete', yearLevel)"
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
      </template>

      <!-- Global Pagination -->
      <BasePagination
        v-if="pagination.total > 0"
        :current-page="pagination.current_page"
        :last-page="pagination.last_page"
        :total="pagination.total"
        item-label="year levels"
        @page="emit('page', $event)"
      />
    </template>
  </div>
</template>

<style scoped>
.sort-order-badge {
  display: inline-flex;
  min-width: 30px;
  justify-content: center;
  padding: 5px 10px;
  border-radius: 20px;
  background: #f2ecff;
  color: #7138e5;
  font-size: 12px;
  font-weight: 700;
}

.app-table {
  width: 100%;
  table-layout: fixed;
}

.app-table th:nth-child(2) {
  width: 23.5%;
}

.app-table th:nth-child(3) {
  width: 23.5%;
  text-align: center;
}

.app-table th:nth-child(4) {
  width: 23.5%;
}

.app-table th:nth-child(5) {
  width: 23.5%;
}

.app-table td:nth-child(3) {
  text-align: center;
}

.app-table th,
.app-table td {
  vertical-align: middle;
}

.app-table .actions-column {
  white-space: nowrap;
  text-align: left;
}

.app-table td:last-child {
  white-space: nowrap;
}

.action-buttons {
  display: flex;
  align-items: center;
  gap: 8px;
}
</style>
