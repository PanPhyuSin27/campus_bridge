<script setup lang="ts">
import type {
  AcademicYear,
  PaginationMeta,
} from '../types/academic'

defineProps<{
  academicYears: AcademicYear[]
  pagination: PaginationMeta | null
  loading?: boolean
  search: string
  activeFilter: string
}>()

const emit = defineEmits<{
  search: [value: string]
  filter: [value: string]
  edit: [academicYear: AcademicYear]
  delete: [id: number]
  page: [page: number]
}>()
</script>

<template>
  <div class="academic-table-card">
    <div class="filter-section">
      <div class="search-box">
        <span>⌕</span>

        <input
          :value="search"
          type="text"
          placeholder="Search academic year..."
          @input="emit('search', ($event.target as HTMLInputElement).value)"
        />
      </div>

      <select
        :value="activeFilter"
        class="form-select filter-select"
        @change="emit('filter', ($event.target as HTMLSelectElement).value)"
      >
        <option value="all">All Status</option>
        <option value="active">Active</option>
        <option value="inactive">Inactive</option>
      </select>
    </div>

    <div v-if="loading" class="text-center py-5">
      <div class="spinner-border text-primary"></div>
      <p class="text-muted mt-2">Loading academic years...</p>
    </div>

    <div v-else-if="academicYears.length === 0" class="empty-state">
      <div class="empty-icon">📚</div>
      <h6>No Academic Years Found</h6>
      <p class="text-muted mb-0">
        Add an academic year to get started.
      </p>
    </div>

    <div v-else class="table-responsive">
      <table class="table align-middle mb-0">
        <thead>
          <tr>
            <th>#</th>
            <th>Academic Year</th>
            <th>Start Date</th>
            <th>End Date</th>
            <th>Status</th>
            <th class="text-end">Actions</th>
          </tr>
        </thead>

        <tbody>
          <tr
            v-for="(year, index) in academicYears"
            :key="year.id"
          >
            <td>
              {{ (pagination?.current_page ?? 1) *
                (pagination?.per_page ?? academicYears.length) -
                (pagination?.per_page ?? academicYears.length) +
                index + 1 }}
            </td>

            <td>
              <strong>{{ year.name }}</strong>
            </td>

            <td>{{ year.start_date }}</td>

            <td>{{ year.end_date }}</td>

            <td>
              <span
                class="status-badge"
                :class="year.is_active ? 'active' : 'inactive'"
              >
                {{ year.is_active ? 'Active' : 'Inactive' }}
              </span>
            </td>

            <td class="text-end">
              <button
                type="button"
                class="btn btn-sm btn-light me-2"
                @click="emit('edit', year)"
              >
                Edit
              </button>

              <button
                type="button"
                class="btn btn-sm btn-outline-danger"
                @click="emit('delete', year.id)"
              >
                Delete
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div
      v-if="pagination && pagination.last_page > 1"
      class="pagination-section"
    >
      <span class="text-muted small">
        Page {{ pagination.current_page }} of {{ pagination.last_page }}
        ({{ pagination.total }} records)
      </span>

      <div class="d-flex gap-2">
        <button
          class="btn btn-sm btn-outline-secondary"
          :disabled="pagination.current_page <= 1"
          @click="emit('page', pagination.current_page - 1)"
        >
          Previous
        </button>

        <button
          class="btn btn-sm btn-outline-secondary"
          :disabled="pagination.current_page >= pagination.last_page"
          @click="emit('page', pagination.current_page + 1)"
        >
          Next
        </button>
      </div>
    </div>
  </div>
</template>

<style scoped>
.academic-table-card {
  background: white;
  border-radius: 16px;
  border: 1px solid #eeeaf5;
  overflow: hidden;
}

.filter-section {
  display: flex;
  justify-content: space-between;
  gap: 12px;
  padding: 20px;
  flex-wrap: wrap;
  border-bottom: 1px solid #eeeaf5;
}

.search-box {
  display: flex;
  align-items: center;
  gap: 10px;
  border: 1px solid #ddd8e9;
  border-radius: 9px;
  padding: 0 12px;
  min-width: 260px;
}

.search-box input {
  border: 0;
  outline: 0;
  padding: 9px 0;
  width: 100%;
}

.filter-select {
  max-width: 160px;
}

.empty-state {
  text-align: center;
  padding: 60px 20px;
}

.empty-icon {
  font-size: 36px;
  margin-bottom: 12px;
}

.status-badge {
  display: inline-block;
  padding: 5px 12px;
  border-radius: 20px;
  font-size: 12px;
  font-weight: 600;
}

.status-badge.active {
  color: #16834a;
  background: #e5f7ed;
}

.status-badge.inactive {
  color: #777;
  background: #f0eff3;
}

.pagination-section {
  padding: 16px 20px;
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
  border-top: 1px solid #eeeaf5;
}
</style>
