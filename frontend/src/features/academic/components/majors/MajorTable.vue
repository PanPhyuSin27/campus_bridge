<script setup lang="ts">
import {
  Pencil,
  Trash2,
  GraduationCap,
} from '@lucide/vue'

import { computed } from 'vue'

import BaseButton from '../../../../components/ui/BaseButton.vue'
import BaseEmptyState from '../../../../components/ui/BaseEmptyState.vue'
import BasePagination from '../../../../components/ui/BasePagination.vue'

import type {
  Major,
  PaginationMeta,
} from '../../interfaces/major.interface'

import { formatMajorDate } from '../../utils/major.utils'

const props = defineProps<{
  majors: Major[]
  loading: boolean
  pagination: PaginationMeta
}>()

const sortedMajors = computed(() => {
  return [...props.majors].sort((a, b) => {
    const dateA = a.created_at
      ? new Date(a.created_at).getTime()
      : 0

    const dateB = b.created_at
      ? new Date(b.created_at).getTime()
      : 0

    return dateB - dateA
  })
})

const emit = defineEmits<{
  edit: [major: Major]
  delete: [major: Major]
  page: [page: number]
}>()
</script>

<template>
  <div class="app-table-wrapper">
    <!-- Loading -->
    <div v-if="loading" class="app-table-loading">
      <div class="app-table-spinner"></div>
      <p>Loading majors...</p>
    </div>

    <template v-else>
      <!-- Empty State -->
      <BaseEmptyState
        v-if="majors.length === 0"
        title="No Majors Found"
        description="There are currently no majors to display."
      >
        <template #icon>
          <GraduationCap :size="36" />
        </template>
      </BaseEmptyState>

      <template v-else>
        <!-- Table -->
        <div class="app-table-scroll">
          <table class="app-table">
            <thead>
              <tr>
                <th class="number-column">No.</th>
                <th>Major</th>
                <th>Major Code</th>
                <th>Created Date</th>
                <th class="actions-column">Actions</th>
              </tr>
            </thead>

            <tbody>
              <tr
                v-for="(major, index) in sortedMajors"
                :key="major.id"
              >
                <td class="number-cell">
                  {{ (pagination.current_page - 1) * pagination.per_page + index + 1 }}
                </td>
                <td>
                  <div class="table-name">
                    <span>{{ major.name }}</span>
                  </div>
                </td>

                <td>
                  <span class="code-badge">
                    {{ major.code }}
                  </span>
                </td>

                <td>
                  <span class="table-text">
                    {{ formatMajorDate(major.created_at) }}
                  </span>
                </td>

                <td>
                  <div class="action-buttons">
                    <BaseButton
                      variant="ghost"
                      size="sm"
                      @click="emit('edit', major)"
                    >
                      <Pencil :size="14" />
                      Edit
                    </BaseButton>

                    <BaseButton
                      variant="danger"
                      size="sm"
                      @click="emit('delete', major)"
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
        item-label="majors"
        @page="emit('page', $event)"
      />
    </template>
  </div>
</template>

<style scoped>
.app-table th:nth-child(2) {
  width: 260px;
}

.app-table th:nth-child(3) {
  width: 170px;
}

.app-table th:nth-child(4) {
  width: 190px;
}

.app-table .actions-column {
  width: 190px;
  text-align: left;
}

.code-badge {
  display: inline-flex;
  align-items: center;
  padding: 5px 11px;
  border-radius: 20px;
  background: #f2ecff;
  color: #7138e5;
  font-size: 11px;
  font-weight: 700;
}
</style>
