<script setup lang="ts">
import {
  Pencil,
  Trash2,
  BookOpen,
  Plus,
} from '@lucide/vue'

import { computed } from 'vue'

import BaseButton from '../../../../components/ui/BaseButton.vue'
import BaseEmptyState from '../../../../components/ui/BaseEmptyState.vue'
import BasePagination from '../../../../components/ui/BasePagination.vue'

import type {
  Subject,
  PaginationMeta,
} from '../../interfaces/subject.interface'

import { formatSubjectDate } from '../../utils/subject.utils'

const props = defineProps<{
  subjects: Subject[]
  loading: boolean
  pagination: PaginationMeta
}>()

const sortedSubjects = computed(() => {
  return [...props.subjects].sort((a, b) => {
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
  edit: [subject: Subject]
  delete: [subject: Subject]
  page: [page: number]
  addOffering: [subject: Subject]
}>()
</script>

<template>
  <div class="app-table-wrapper">
    <div v-if="loading" class="app-table-loading">
      <div class="app-table-spinner" />
      <p>Loading subjects...</p>
    </div>

    <template v-else>
      <div v-if="subjects.length > 0" class="app-table-scroll">
        <table class="app-table">
          <thead>
            <tr>
              <th class="number-column">No.</th>
              <th class="subject-column">Subject</th>
              <th class="code-column">Subject Code</th>
              <th class="description-column">Description</th>
              <th class="date-column">Created Date</th>
              <th class="actions-column">Actions</th>
            </tr>
          </thead>

          <tbody>
            <tr
              v-for="(subject, index) in sortedSubjects"
              :key="subject.id"
            >
              <td class="number-cell">
                {{ (pagination.current_page - 1) * pagination.per_page + index + 1 }}
              </td>
              <td>
                <div class="table-name">
                  <span>{{ subject.subject_name }}</span>
                </div>
              </td>

              <td>
                <span class="subject-code">
                  {{ subject.subject_code }}
                </span>
              </td>

              <td>
                <span class="table-description">
                  {{ subject.description || '—' }}
                </span>
              </td>

              <td>
                <span class="table-text">
                  {{ formatSubjectDate(subject.created_at) }}
                </span>
              </td>

              <td>
                <div class="action-buttons">
                  <BaseButton
                    type="button"
                    variant="ghost"
                    size="sm"
                    title="Add subject offering"
                    @click="emit('addOffering', subject)"
                  >
                    <Plus :size="14" aria-hidden="true" />
                    Add Offering
                  </BaseButton>

                  <BaseButton
                    variant="ghost"
                    size="sm"
                    @click="emit('edit', subject)"
                  >
                    <Pencil :size="15" />
                    Edit
                  </BaseButton>

                  <BaseButton
                    variant="danger"
                    size="sm"
                    @click="emit('delete', subject)"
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
        title="No Subjects Found"
        description="There are currently no subjects to display."
      >
        <template #icon>
          <BookOpen :size="36" />
        </template>
      </BaseEmptyState>

      <BasePagination
        v-if="pagination.total > 0"
        :current-page="pagination.current_page"
        :last-page="pagination.last_page"
        :total="pagination.total"
        item-label="subjects"
        @page="emit('page', $event)"
      />
    </template>
  </div>
</template>

<style scoped>
.app-table th.subject-column {
  width: 21%;
}

.app-table th.code-column {
  width: 12%;
}

.app-table th.description-column {
  width: 20%;
}

.app-table th.date-column {
  width: 13%;
}

.app-table th.actions-column {
  width: 28%;
  text-align: left;
  white-space: nowrap;
}

.app-table .table-name {
  min-width: 0;
}

.app-table .table-name > span {
  overflow: hidden;
  text-overflow: ellipsis;
}

.subject-code {
  display: inline-flex;
  padding: 5px 11px;
  border-radius: 20px;
  background: #f2ecff;
  color: #8233f4;
  font-size: 11px;
  font-weight: 700;
}

.app-table .table-description {
  max-width: 100%;
}

.app-table .action-buttons {
  gap: 4px;
}

.app-table-loading p {
  margin: 0;
}
</style>
