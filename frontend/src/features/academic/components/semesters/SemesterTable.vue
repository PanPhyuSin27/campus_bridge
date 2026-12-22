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
.app-table {
  width: 100%;
  min-width: 650px;
  table-layout: fixed;
}

.app-table th:nth-child(1),
.app-table td:nth-child(1) {
  width: 15%;
}

.app-table th:nth-child(2),
.app-table td:nth-child(2) {
  width: 30%;
}

.app-table th:nth-child(3),
.app-table td:nth-child(3) {
  width: 30%;
}

.app-table th:nth-child(4),
.app-table td:nth-child(4) {
  width: 25%;
}

.app-table th,
.app-table td {
  vertical-align: middle;
}

.app-table .actions-column {
  text-align: left;
  white-space: nowrap;
}

.app-table td:last-child {
  white-space: nowrap;
}

.action-buttons {
  display: flex;
  align-items: center;
  gap: 8px;
}

.app-table-loading p {
  margin: 0;
}
</style>
