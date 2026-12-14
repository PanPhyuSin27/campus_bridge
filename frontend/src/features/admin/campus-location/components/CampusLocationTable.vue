<script setup lang="ts">
import { ref } from 'vue'

import {
  Pencil,
  Trash2,
  Power,
  PowerOff,
  MapPin,
} from '@lucide/vue'

import BaseButton from '@/components/ui/BaseButton.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BaseConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import BasePagination from '@/components/ui/BasePagination.vue'

import { ITEMS_PER_PAGE } from '@/constants/pagination'

import type {
  CampusLocation,
} from '../interfaces/campusLocation.interface'

defineProps<{
  locations: CampusLocation[]
  loading: boolean
  currentPage: number
  lastPage: number
  total: number
}>()

const emit = defineEmits<{
  edit: [location: CampusLocation]
  delete: [location: CampusLocation]
  deactivate: [location: CampusLocation]
  activate: [location: CampusLocation]
  page: [page: number]
}>()

// Delete confirmation dialog
const showDeleteDialog = ref(false)
const selectedLocation = ref<CampusLocation | null>(null)

function openDeleteDialog(location: CampusLocation) {
  selectedLocation.value = location
  showDeleteDialog.value = true
}

function closeDeleteDialog() {
  showDeleteDialog.value = false
  selectedLocation.value = null
}

function confirmDelete() {
  if (!selectedLocation.value) return

  emit('delete', selectedLocation.value)

  closeDeleteDialog()
}
</script>

<template>
  <div class="app-table-wrapper">
    <!-- Loading -->
    <div v-if="loading" class="app-table-loading">
      <div class="app-table-spinner" />
      <p>Loading campus locations...</p>
    </div>

    <template v-else>
      <!-- Table -->
      <div v-if="locations.length > 0" class="app-table-scroll">
        <table class="app-table">
          <thead>
            <tr>
              <th class="number-column">No.</th>
              <th>Location Name</th>
              <th>Building</th>
              <th>Description</th>
              <th>Status</th>
              <th class="actions-column">Actions</th>
            </tr>
          </thead>

          <tbody>
            <tr
              v-for="(location, index) in locations"
              :key="location.id"
            >
              <td class="number-cell">
                {{ (currentPage - 1) * ITEMS_PER_PAGE + index + 1 }}
              </td>

              <td>
                <div class="table-name">
                  <div class="table-icon">
                    <MapPin :size="16" />
                  </div>

                  <span>
                    {{ location.name }}
                  </span>
                </div>
              </td>

              <td>
                <span class="table-text">
                  {{ location.building || '-' }}
                </span>
              </td>

              <td>
                <span class="table-description">
                  {{ location.description || '-' }}
                </span>
              </td>

              <td>
                <span
                  class="status-badge"
                  :class="location.is_active ? 'active' : 'inactive'"
                >
                  <span class="status-dot" />
                  {{ location.is_active ? 'Active' : 'Inactive' }}
                </span>
              </td>

              <td>
                <div class="action-buttons">
                  <!-- Edit -->
                  <BaseButton
                    variant="ghost"
                    size="sm"
                    title="Edit location"
                    @click="emit('edit', location)"
                  >
                    <Pencil :size="14" />
                    Edit
                  </BaseButton>

                  <!-- Active: Deactivate -->
                  <BaseButton
                    v-if="location.is_active"
                    variant="subtle"
                    size="sm"
                    title="Deactivate location"
                    @click="emit('deactivate', location)"
                  >
                    <PowerOff :size="14" />
                    Deactivate
                  </BaseButton>

                  <!-- Inactive: Activate -->
                  <BaseButton
                    v-else
                    variant="green"
                    size="sm"
                    title="Activate location"
                    @click="emit('activate', location)"
                  >
                    <Power :size="14" />
                    Activate
                  </BaseButton>

                  <!-- Delete -->
                  <BaseButton
                    variant="danger"
                    size="sm"
                    title="Delete location"
                    @click="openDeleteDialog(location)"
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

      <!-- Empty State -->
      <BaseEmptyState
        v-else
        title="No campus locations found"
        description="There are no campus locations to display."
      />

      <!-- Global Pagination -->
      <BasePagination
        v-if="total > 0"
        :current-page="currentPage"
        :last-page="lastPage"
        :total="total"
        :show-info="false"
        item-label="locations"
        @page="emit('page', $event)"
      />
    </template>

    <!-- Delete Confirmation Dialog -->
    <BaseConfirmDialog
      :open="showDeleteDialog"
      title="Delete Campus Location"
      :message="
        `Are you sure you want to delete '${selectedLocation?.name ?? 'this location'}'? This action cannot be undone.`
      "
      confirm-label="Delete"
      cancel-label="Cancel"
      confirm-variant="danger"
      @confirm="confirmDelete"
      @cancel="closeDeleteDialog"
    />
  </div>
</template>

<style scoped>
.app-table {
  min-width: 1050px;
}

.app-table th:nth-child(1) {
  width: 55px;
}

.app-table th:nth-child(2) {
  width: 220px;
}

.app-table th:nth-child(3) {
  width: 150px;
}

.app-table th:nth-child(4) {
  width: 220px;
}

.app-table th:nth-child(5) {
  width: 110px;
}

.app-table .actions-column {
  width: 290px;
}

.app-table .table-name {
  min-width: 160px;
}

.app-table .table-description {
  max-width: 210px;
}

.app-table .status-badge {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 5px 9px;
  border-radius: 20px;
  font-size: 10px;
  font-weight: 650;
  white-space: nowrap;
}

.app-table .status-badge.active {
  background: #e8f8ef;
  color: #16845b;
}

.app-table .status-badge.inactive {
  background: #f1eff5;
  color: #817993;
}

.app-table .status-dot {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: currentColor;
}

.app-table .action-buttons {
  flex-wrap: nowrap;
  gap: 6px;
}

.app-table .action-buttons :deep(.base-button) {
  flex-shrink: 0;
}
</style>