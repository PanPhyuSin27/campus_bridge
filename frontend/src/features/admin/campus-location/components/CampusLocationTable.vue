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
  <div class="location-table-wrapper">
    <div v-if="loading" class="table-loading">
      <div class="loading-spinner" />
      <p>Loading campus locations...</p>
    </div>

    <template v-else>
      <div v-if="locations.length > 0" class="table-scroll">
        <table class="location-table">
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
                <div class="location-name">
                  <div class="location-icon">
                    <MapPin :size="16" />
                  </div>

                  <span>
                    {{ location.name }}
                  </span>
                </div>
              </td>

              <td>
                <span class="building-text">
                  {{ location.building || '-' }}
                </span>
              </td>

              <td>
                <span class="description-text">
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
      confirm-label="Delete Location"
      cancel-label="Cancel"
      confirm-variant="primary"
      @confirm="confirmDelete"
      @cancel="closeDeleteDialog"
    />
  </div>
</template>

<style scoped>
.location-table-wrapper {
  width: 100%;
  min-width: 0;
}

.table-scroll {
  width: 100%;
  overflow-x: auto;
}

.location-table {
  width: 100%;
  min-width: 1050px;
  border-collapse: collapse;
  text-align: left;
  table-layout: fixed;
}

.location-table thead {
  background: #f8f6fb;
}

.location-table th {
  padding: 13px 14px;
  color: #817991;
  font-size: 11px;
  font-weight: 700;
  white-space: nowrap;
  border-bottom: 1px solid #eeeaf3;
}

.location-table td {
  padding: 14px;
  color: #514963;
  font-size: 12px;
  border-bottom: 1px solid #f0edf4;
  vertical-align: middle;
}

.location-table tbody tr {
  transition: background 0.15s;
}

.location-table tbody tr:hover {
  background: #fcfbfe;
}

.number-column {
  width: 55px;
}

.location-table th:nth-child(2) {
  width: 220px;
}

.location-table th:nth-child(3) {
  width: 150px;
}

.location-table th:nth-child(4) {
  width: 220px;
}

.location-table th:nth-child(5) {
  width: 110px;
}

.location-name {
  display: flex;
  align-items: center;
  gap: 9px;
  min-width: 160px;
  color: #302744;
  font-weight: 650;
}

.location-name span {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.location-icon {
  display: grid;
  width: 32px;
  height: 32px;
  flex-shrink: 0;
  place-items: center;
  border-radius: 8px;
  background: #f2ecff;
  color: #8233f4;
}

.building-text {
  color: #514963;
  white-space: nowrap;
}

.description-text {
  display: block;
  max-width: 210px;
  overflow: hidden;
  color: #8a849b;
  text-overflow: ellipsis;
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
  width: 290px;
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
