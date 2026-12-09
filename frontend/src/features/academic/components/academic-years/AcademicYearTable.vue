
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
  <div class="academic-table-wrapper">
    <div v-if="loading" class="table-loading">
      <div class="loading-spinner" />
      <p>Loading academic years...</p>
    </div>

    <template v-else>
      <div v-if="academicYears.length > 0" class="table-scroll">
        <table class="academic-table">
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
                <div class="year-name">
                  <div class="year-icon">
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
        item-label="academic years"
        @page="emit('page', $event)"
      />
    </template>
  </div>
</template>

<style scoped>
.academic-table-wrapper {
  width: 100%;
  min-width: 0;
}

.table-scroll {
  width: 100%;
  overflow-x: auto;
}

.academic-table {
  width: 100%;
  min-width: 950px;
  border-collapse: collapse;
  text-align: left;
  table-layout: fixed;
}

.academic-table thead {
  background: #f8f6fb;
}

.academic-table th {
  padding: 13px 14px;
  color: #817991;
  font-size: 11px;
  font-weight: 700;
  white-space: nowrap;
  border-bottom: 1px solid #eeeaf3;
}

.academic-table td {
  padding: 14px;
  color: #514963;
  font-size: 12px;
  border-bottom: 1px solid #f0edf4;
  vertical-align: middle;
}

.academic-table tbody tr {
  transition: background 0.15s;
}

.academic-table tbody tr:hover {
  background: #fcfbfe;
}

.number-column {
  width: 55px;
}

.number-cell {
  color: #8a849b !important;
  font-weight: 600;
}

.academic-table th:nth-child(2) {
  width: 220px;
}

.academic-table th:nth-child(3) {
  width: 160px;
}

.academic-table th:nth-child(4) {
  width: 160px;
}

.academic-table th:nth-child(5) {
  width: 110px;
}

.year-name {
  display: flex;
  align-items: center;
  gap: 9px;
  min-width: 160px;
  color: #302744;
  font-weight: 650;
}

.year-name span {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.year-icon {
  display: grid;
  width: 32px;
  height: 32px;
  flex-shrink: 0;
  place-items: center;
  border-radius: 8px;
  background: #f2ecff;
  color: #8233f4;
}

.date-text {
  color: #514963;
  white-space: nowrap;
}

.status-badge {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 5px 9px;
  border-radius: 20px;
  font-size: 10px;
  font-weight: 650;
  white-space: nowrap;
}

.status-badge.active {
  background: #e8f8ef;
  color: #16845b;
}

.status-badge.inactive {
  background: #f1eff5;
  color: #817993;
}

.status-dot {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: currentColor;
}

.actions-column {
  width: 150px;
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

.table-loading p {
  margin: 0;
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
