<script setup lang="ts">
import {
  Pencil,
  Trash2,
  NotebookText,
} from '@lucide/vue'

import BaseButton from '../../../../components/ui/BaseButton.vue'
import BaseEmptyState from '../../../../components/ui/BaseEmptyState.vue'
import BasePagination from '../../../../components/ui/BasePagination.vue'

import type {
  Semester,
  PaginationMeta,
} from '../../interfaces/semester.interface'

import { formatSemesterDate } from '../../utils/semester.utils'

defineProps<{
  semesters: Semester[]
  loading: boolean
  pagination: PaginationMeta
}>()

const emit = defineEmits<{
  edit: [semester: Semester]
  delete: [semester: Semester]
  page: [page: number]
}>()
</script>

<template>
  <div class="app-table-wrapper">
    <div v-if="loading" class="app-table-loading">
      <div class="app-table-spinner" />
      <p>Loading semesters...</p>
    </div>

    <template v-else>
      <div v-if="semesters.length > 0" class="app-table-scroll">
        <table class="app-table">
          <thead>
            <tr>
              <th class="number-column">No.</th>
              <th>Semester</th>
              <th>Sort Order</th>
              <th>Created Date</th>
              <th class="actions-column">Actions</th>
            </tr>
          </thead>

          <tbody>
            <tr
              v-for="(semester, index) in semesters"
              :key="semester.id"
            >
              <td class="number-cell">
                {{ (pagination.current_page - 1) * pagination.per_page + index + 1 }}
              </td>
              <td>
                <div class="table-name">
                  <span>{{ semester.name }}</span>
                </div>
              </td>

              <td>
                <span class="sort-order-badge">
                  {{ semester.sort_order }}
                </span>
              </td>

              <td>
                <span class="table-text">
                  {{ formatSemesterDate(semester.created_at) }}
                </span>
              </td>

              <td>
                <div class="action-buttons">
                  <BaseButton
                    variant="ghost"
                    size="sm"
                    @click="emit('edit', semester)"
                  >
                    <Pencil :size="15" />
                    Edit
                  </BaseButton>

                  <BaseButton
                    variant="danger"
                    size="sm"
                    @click="emit('delete', semester)"
                  >
                    <Trash2 :size="15" />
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
        title="No Semesters Found"
        description="There are currently no semesters to display."
      >
        <template #icon>
          <NotebookText :size="36" />
        </template>
      </BaseEmptyState>

      <BasePagination
        v-if="pagination.total > 0"
        :current-page="pagination.current_page"
        :last-page="pagination.last_page"
        :total="pagination.total"
        item-label="semesters"
        @page="emit('page', $event)"
      />
    </template>
  </div>
</template>

<style scoped>
.app-table th:nth-child(2) {
  width: 33%;
}

.app-table th:nth-child(3) {
  width: 19%;
}

.app-table th:nth-child(4) {
  width: 24%;
}

.app-table th:nth-child(5) {
  width: 18%;
}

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

.actions-column {
  text-align: left;
}

.app-table-loading p {
  margin: 0;
}
</style>
