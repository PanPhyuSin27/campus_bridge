
<script setup lang="ts">
import {
  Pencil,
  Trash2,
  ClipboardList,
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
  <div class="student-enrollment-table">
    <!-- LOADING -->
    <div v-if="loading" class="loading-state">
      <div class="loading-spinner"></div>
      <p>Loading student enrollments...</p>
    </div>

    <template v-else>
      <!-- EMPTY STATE -->
      <div
        v-if="enrollments.length === 0"
        class="empty-wrapper"
      >
        <BaseEmptyState
          title="No Student Enrollments Found"
          description="There are currently no student enrollments to display."
        >
          <template #icon>
            <ClipboardList :size="36" />
          </template>
        </BaseEmptyState>
      </div>

      <template v-else>
        <!-- TABLE -->
        <div class="table-wrapper">
          <table>
            <thead>
              <tr>
                <th>Student</th>
                <th>Academic Year</th>
                <th>Year Level</th>
                <th>Major</th>
                <th>Semester</th>
                <th>Status</th>
                <th class="actions-heading">Actions</th>
              </tr>
            </thead>

            <tbody>
              <tr
                v-for="enrollment in enrollments"
                :key="enrollment.id"
              >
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
                <td>
                  <div class="action-buttons">
                    <!-- VIEW DETAIL -->
                    <BaseButton
                      variant="ghost"
                      size="sm"
                      @click="emit('viewDetail', enrollment)"
                    >
                      <ClipboardList :size="15" />
                      View
                    </BaseButton>

                    <!-- EDIT -->
                    <BaseButton
                      variant="ghost"
                      size="sm"
                      @click="emit('edit', enrollment)"
                    >
                      <Pencil :size="15" />
                      Edit
                    </BaseButton>

                    <!-- DELETE -->
                    <BaseButton
                      variant="danger"
                      size="sm"
                      @click="emit('delete', enrollment)"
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

        <!-- GLOBAL PAGINATION -->
        <BasePagination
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
  width: 100%;
  min-width: 0;
}

.table-wrapper {
  width: 100%;
  overflow-x: auto;
  scrollbar-width: none;
  -ms-overflow-style: none;
}

.table-wrapper::-webkit-scrollbar {
  display: none;
}

table {
  width: 100%;
  min-width: 850px;
  border-collapse: collapse;
  text-align: left;
}

thead {
  background: #f8f6fb;
}

th {
  padding: 13px 14px;
  color: #817991;
  font-size: 11px;
  font-weight: 700;
  white-space: nowrap;
  border-bottom: 1px solid #eeeaf3;
}

td {
  padding: 14px;
  color: #514963;
  font-size: 12px;
  border-bottom: 1px solid #f0edf4;
  vertical-align: middle;
  white-space: nowrap;
}

tbody tr {
  transition: background 0.15s;
}

tbody tr:hover {
  background: #fcfbfe;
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
.actions-heading {
  width: 170px;
  text-align: center;
}

.action-buttons {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
}

/* LOADING */
.loading-state {
  display: flex;
  min-height: 220px;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 12px;
  color: #8a849b;
  font-size: 12px;
}

.loading-state p {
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

/* EMPTY STATE */
.empty-wrapper {
  padding: 15px 0;
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}
</style>
