<script setup lang="ts">
import {
  Pencil,
  Trash2,
  FileText,
} from '@lucide/vue'

import BaseButton from '../../../../components/ui/BaseButton.vue'
import BaseEmptyState from '../../../../components/ui/BaseEmptyState.vue'
import BasePagination from '../../../../components/ui/BasePagination.vue'

import type {
  StudentEnrollment,
  PaginationMeta,
} from '../../interfaces/studentEnrollment.interface'

defineProps<{
  enrollments: StudentEnrollment[]
  loading: boolean
  pagination: PaginationMeta
}>()

const emit = defineEmits<{
  edit: [enrollment: StudentEnrollment]
  delete: [enrollment: StudentEnrollment]
  viewDetail: [enrollment: StudentEnrollment]
  page: [page: number]
}>()

function getStatusClass(status: string) {
  return `status-${status}`
}
</script>

<template>
  <div class="app-table-wrapper">
    <!-- LOADING -->
    <div v-if="loading" class="app-table-loading">
      <div class="app-table-spinner" />
      <p>Loading student enrollments...</p>
    </div>

    <template v-else>
      <!-- EMPTY STATE -->
      <BaseEmptyState
        v-if="enrollments.length === 0"
        title="No Student Enrollments Found"
        description="There are currently no student enrollments to display."
      >
        <template #icon>
          <ClipboardList :size="36" />
        </template>
      </BaseEmptyState>

      <template v-else>
        <!-- TABLE -->
        <div class="app-table-scroll">
        <table class="app-table student-enrollment-table">
            <thead>
              <tr>
                <th class="number-column">No.</th>
                <th>Student</th>
                <th>Academic Year</th>
                <th>Year Level</th>
                <th>Major</th>
                <th>Semester</th>
                <th>Status</th>
                <th class="actions-column">Actions</th>
              </tr>
            </thead>

            <tbody>
              <tr
                v-for="(enrollment, index) in enrollments"
                :key="enrollment.id"
              >
                <td class="number-cell">
                  {{ (pagination.current_page - 1) * pagination.per_page + index + 1 }}
                </td>
                <!-- STUDENT -->
                <td>
                  <div class="student-info">
                    <span class="student-name">
                      {{ enrollment.user?.name ?? '-' }}
                    </span>

                    <span class="student-email">
                      {{ enrollment.user?.email ?? '-' }}
                    </span>
                  </div>
                </td>

                <!-- ACADEMIC YEAR -->
                <td>
                  <span class="academic-year">
                    {{ enrollment.academic_year?.name ?? '-' }}
                  </span>
                </td>

                <!-- YEAR LEVEL -->
                <td>
                  <span class="year-level-badge">
                    {{ enrollment.year_level?.name ?? '-' }}
                  </span>
                </td>

                <!-- MAJOR -->
                <td>
                  <span class="major-name">
                    {{ enrollment.major?.name ?? '-' }}
                  </span>
                </td>

                <!-- SEMESTER -->
                <td>
                  <span class="semester-badge">
                    {{ enrollment.semester?.name ?? '-' }}
                  </span>
                </td>

                <!-- STATUS -->
                <td>
                  <span
                    class="status-badge"
                    :class="getStatusClass(enrollment.status)"
                  >
                    {{ enrollment.status }}
                  </span>
                </td>

                <!-- ACTIONS -->
                <td class="actions-column">
                  <div class="action-buttons">
                    <!-- VIEW DETAIL -->
                    <BaseButton
                      variant="ghost"
                      size="sm"
                      @click="emit('viewDetail', enrollment)"
                    >
                      <FileText :size="14" />
                      View
                    </BaseButton>

                    <!-- EDIT -->
                    <BaseButton
                      variant="ghost"
                      size="sm"
                      @click="emit('edit', enrollment)"
                    >
                      <Pencil :size="14" />
                      Edit
                    </BaseButton>

                    <!-- DELETE -->
                    <BaseButton
                      variant="danger"
                      size="sm"
                      @click="emit('delete', enrollment)"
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

        <!-- GLOBAL PAGINATION -->
        <BasePagination
          v-if="pagination.total > 0"
          :current-page="pagination.current_page"
          :last-page="pagination.last_page"
          :total="pagination.total"
          :per-page="pagination.per_page"
          item-label="students"
          @page="emit('page', $event)"
        />
      </template>
    </template>
  </div>
</template>

<style scoped>
.student-enrollment-table {
  min-width: 1200px;
}

.app-table th:nth-child(2) {
  width: 190px;
}

.app-table th:nth-child(3) {
  width: 150px;
}

.app-table th:nth-child(4) {
  width: 130px;
}

.app-table th:nth-child(5) {
  width: 150px;
}

.app-table th:nth-child(6) {
  width: 130px;
}

.app-table th:nth-child(7) {
  width: 120px;
}

.student-enrollment-table .actions-column {
  width: 270px;
  min-width: 270px;
  text-align: left;
  white-space: nowrap;
}

/* STUDENT */
.student-info {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 150px;
}

.student-name {
  color: #302744;
  font-size: 12px;
  font-weight: 650;
}

.student-email {
  color: #8a849b;
  font-size: 11px;
}

/* ACADEMIC YEAR */
.academic-year {
  color: #302744;
  font-size: 12px;
  font-weight: 650;
}

/* YEAR LEVEL */
.year-level-badge {
  display: inline-flex;
  padding: 5px 9px;
  border-radius: 20px;
  background: #eaf2ff;
  color: #3972c6;
  font-size: 10px;
  font-weight: 650;
}

/* MAJOR */
.major-name {
  color: #514963;
  font-size: 12px;
  font-weight: 600;
}

/* SEMESTER */
.semester-badge {
  display: inline-flex;
  padding: 5px 9px;
  border-radius: 20px;
  background: #f2ecff;
  color: #7138e5;
  font-size: 10px;
  font-weight: 650;
}

/* STATUS */
.status-badge {
  display: inline-flex;
  padding: 5px 9px;
  border-radius: 20px;
  font-size: 10px;
  font-weight: 650;
  text-transform: capitalize;
}

.status-active {
  background: #e5f8ef;
  color: #16845b;
}

.status-completed {
  background: #eaf2ff;
  color: #3972c6;
}

.status-withdrawn {
  background: #fff3e5;
  color: #c17a26;
}

.status-suspended {
  background: #fff0f1;
  color: #cf3f55;
}

/* ACTIONS */
.app-table .action-buttons {
  display: flex;
  align-items: center;
  justify-content: flex-start;
  flex-wrap: nowrap;
  min-width: 250px;
  gap: 6px;
}
</style>
