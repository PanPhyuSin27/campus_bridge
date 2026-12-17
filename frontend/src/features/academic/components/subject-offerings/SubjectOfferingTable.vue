<script setup lang="ts">
import {
  Pencil,
  Trash2,
  Sparkles,
} from '@lucide/vue'

import BaseButton from '../../../../components/ui/BaseButton.vue'
import BaseEmptyState from '../../../../components/ui/BaseEmptyState.vue'
import BasePagination from '../../../../components/ui/BasePagination.vue'

import type {
  SubjectOffering,
  PaginationMeta,
} from '../../interfaces/subjectOffering.interface'

defineProps<{
  subjectOfferings: SubjectOffering[]
  loading: boolean
  pagination: PaginationMeta
}>()

const emit = defineEmits<{
  edit: [subjectOffering: SubjectOffering]
  delete: [subjectOffering: SubjectOffering]
  page: [page: number]
}>()
</script>

<template>
  <div class="app-table-wrapper">
    <div v-if="loading" class="app-table-loading">
      <div class="app-table-spinner" />
      <p>Loading subject offerings...</p>
    </div>

    <template v-else>
      <div
        v-if="subjectOfferings.length > 0"
        class="app-table-scroll"
      >
        <table class="app-table">
          <thead>
            <tr>
              <th class="number-column">No.</th>
              <th class="academic-year-column">Academic Year</th>
              <th class="year-level-column">Year Level</th>
              <th class="major-column">Major</th>
              <th class="semester-column">Semester</th>
              <th class="subject-code-column">Subject Code</th>
              <th class="subject-name-column">Subject Name</th>
              <th class="actions-column">Actions</th>
            </tr>
          </thead>

          <tbody>
            <tr
              v-for="(offering, index) in subjectOfferings"
              :key="offering.id"
            >
              <td class="number-cell">
                {{ (pagination.current_page - 1) * pagination.per_page + index + 1 }}
              </td>
              <td>
                <span class="academic-year">
                  {{ offering.academic_year?.name ?? '-' }}
                </span>
              </td>

              <td>
                <span class="year-level-badge">
                  {{ offering.year_level?.name ?? '-' }}
                </span>
              </td>

              <td>
                <span class="major-name">
                  {{ offering.major?.name ?? '-' }}
                </span>
              </td>

              <td>
                <span class="semester-badge">
                  {{ offering.semester?.name ?? '-' }}
                </span>
              </td>

              <td>
                <span class="subject-code">
                  {{ offering.subject?.subject_code ?? '-' }}
                </span>
              </td>

              <td>
                <span class="subject-name">
                  {{ offering.subject?.subject_name ?? '-' }}
                </span>
              </td>

              <td>
                <div class="action-buttons">
                  <BaseButton
                    variant="ghost"
                    size="sm"
                    @click="emit('edit', offering)"
                  >
                    <Pencil :size="15" />
                    Edit
                  </BaseButton>

                  <BaseButton
                    variant="danger"
                    size="sm"
                    @click="emit('delete', offering)"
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
        title="No Subject Offerings Found"
        description="There are currently no subject offerings to display."
      >
        <template #icon>
          <Sparkles :size="36" />
        </template>
      </BaseEmptyState>

      <BasePagination
        v-if="pagination.total > 0"
        :current-page="pagination.current_page"
        :last-page="pagination.last_page"
        :total="pagination.total"
        item-label="subject offerings"
        @page="emit('page', $event)"
      />
    </template>
  </div>
</template>

<style scoped>
/* TABLE COLUMN WIDTHS */
.app-table {
  width: 100%;
  table-layout: fixed;
}

.app-table th.number-column {
  width: 5%;
}

.app-table th.academic-year-column {
  width: 10%;
}

.app-table th.year-level-column {
  width: 9%;
}

.app-table th.major-column {
  width: 17%;
}

.app-table th.semester-column {
  width: 12%;
}

.app-table th.subject-code-column {
  width: 10%;
}

.app-table th.subject-name-column {
  width: 21%;
}

.app-table th.actions-column {
  width: 16%;
  text-align: left;
  white-space: nowrap;
}

.academic-year {
  color: #302744;
  font-weight: 700;
  white-space: nowrap;
}

.year-level-badge {
  display: inline-flex;
  padding: 5px 11px;
  border-radius: 20px;
  background: #eaf2ff;
  color: #3972c6;
  font-size: 11px;
  font-weight: 700;
  white-space: nowrap;
}

.major-name {
  display: block;
  color: #5e566f;
  font-weight: 600;
  white-space: normal;
  overflow-wrap: break-word;
  line-height: 1.5;
  min-width: 150px;
}

.semester-badge {
  display: inline-flex;
  padding: 5px 11px;
  border-radius: 20px;
  background: #f2ecff;
  color: #8233f4;
  font-size: 11px;
  font-weight: 700;
  white-space: nowrap;
}

.subject-code {
  color: #6d4aff;
  font-family: monospace;
  font-size: 13px;
  font-weight: 700;
  white-space: nowrap;
}

.subject-name {
  display: block;
  color: #302744;
  font-weight: 600;
  white-space: normal;
  overflow-wrap: break-word;
  line-height: 1.5;
  min-width: 180px;
}

.actions-column {
  text-align: left;
}

.app-table .action-buttons {
  display: flex;
  align-items: center;
  gap: 4px;
  flex-wrap: nowrap;
  min-width: 0;
}

.app-table-loading p {
  margin: 0;
}
</style>
