<script setup lang="ts">
import { Pencil, CalendarRange } from '@lucide/vue'

import BaseButton from '../../../../components/ui/BaseButton.vue'
import BaseEmptyState from '../../../../components/ui/BaseEmptyState.vue'
import BasePagination from '../../../../components/ui/BasePagination.vue'

import type {
  AcademicYear,
  PaginationMeta,
} from '../../interfaces/academicYear.interface'

import { formatAcademicYearDate } from '../../utils/academicYear.utils'

defineProps<{
  academicYears: AcademicYear[]
  loading: boolean
  pagination: PaginationMeta
}>()

const emit = defineEmits<{
  edit: [academicYear: AcademicYear]
  delete: [academicYear: AcademicYear]
  page: [page: number]
}>()
</script>

<template>
  <div class="app-table-wrapper">
    <div v-if="loading" class="app-table-loading">
      <div class="app-table-spinner" />
      <p>Loading academic years...</p>
    </div>

    <template v-else>
      <div v-if="academicYears.length > 0" class="app-table-scroll">
        <table class="app-table">
          <thead>
            <tr>
              <th class="number-column">No.</th>
              <th>Academic Year</th>
              <th>Start Date</th>
              <th>End Date</th>
              <th>Status</th>
              <th class="actions-column">Actions</th>
            </tr>
          </thead>

          <tbody>
            <tr
              v-for="(year, index) in academicYears"
              :key="year.id"
            >
              <td class="number-cell">
                {{ (pagination.current_page - 1) * pagination.per_page + index + 1 }}
              </td>

              <td>
                <div class="table-name">
                  <div class="table-icon">
                    <CalendarRange :size="16" />
                  </div>

                  <span>
                    {{ year.name }}
                  </span>
                </div>
              </td>

              <td>
                <span class="date-text">
                  {{ formatAcademicYearDate(year.start_date) }}
                </span>
              </td>

              <td>
                <span class="date-text">
                  {{ formatAcademicYearDate(year.end_date) }}
                </span>
              </td>

              <td>
                <span
                  class="status-badge"
                  :class="year.is_active ? 'active' : 'inactive'"
                >
                  <span class="status-dot" />
                  {{ year.is_active ? 'Active' : 'Inactive' }}
                </span>
              </td>

              <td>
                <div class="action-buttons">
                  <BaseButton
                    v-if="year.is_active"
                    variant="ghost"
                    size="sm"
                    title="Edit academic year"
                    @click="emit('edit', year)"
                  >
                    <Pencil :size="14" />
                    Edit
                  </BaseButton>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <BaseEmptyState
        v-else
        title="No Academic Years Found"
        description="There are currently no academic years to display."
      >
        <template #icon>
          <CalendarRange :size="36" />
        </template>
      </BaseEmptyState>

      <BasePagination
        v-if="pagination.total > 0"
        :current-page="pagination.current_page"
        :last-page="pagination.last_page"
        :total="pagination.total"
        :show-info="false"
        item-label="academic years"
        @page="emit('page', $event)"
      />
    </template>
  </div>
</template>

<style scoped>
.app-table th:nth-child(2) {
  width: 220px;
}

.app-table th:nth-child(3) {
  width: 160px;
}

.app-table th:nth-child(4) {
  width: 160px;
}

.app-table th:nth-child(5) {
  width: 110px;
}

.date-text {
  color: #514963;
  white-space: nowrap;
}

.actions-column {
  width: 150px;
  text-align: center;
}

.app-table-loading p {
  margin: 0;
}
</style>