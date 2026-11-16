<script setup lang="ts">
import { Eye, FileText, Pencil, Trash2 } from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import type { StudyMaterial } from '../interfaces/studyMaterial.interface'

defineProps<{
  material: StudyMaterial
}>()

const emit = defineEmits<{
  view: [material: StudyMaterial]
  edit: [material: StudyMaterial]
  delete: [material: StudyMaterial]
}>()

function formatFileSize(size: number): string {
  if (size < 1024 * 1024) return `${Math.max(1, Math.round(size / 1024))} KB`
  return `${(size / (1024 * 1024)).toFixed(1)} MB`
}
</script>

<template>
  <article class="upload-card">
    <div class="card-topline">
      <span class="file-icon" aria-hidden="true"><FileText :size="21" /></span>
      <span class="status-badge" :class="`status-badge--${material.status}`">
        {{ material.status }}
      </span>
    </div>

    <div class="card-copy">
      <h3>{{ material.title }}</h3>
      <p class="offering-label">Subject offering #{{ material.subject_offering_id }}</p>
      <p class="description">{{ material.description || 'No description provided.' }}</p>
    </div>

    <div class="file-meta">
      <span class="file-name" :title="material.original_filename">
        {{ material.original_filename }}
      </span>
      <span class="file-size">{{ formatFileSize(material.file_size) }}</span>
    </div>

    <div class="card-actions">
      <BaseButton size="sm" variant="outline" @click="emit('view', material)">
        <Eye :size="15" aria-hidden="true" />
        Details
      </BaseButton>
      <div class="manage-actions">
        <BaseButton
          size="sm"
          variant="ghost"
          :aria-label="`Edit or replace ${material.title}`"
          title="Editing will be enabled when the backend endpoint is ready."
          @click="emit('edit', material)"
        >
          <Pencil :size="15" aria-hidden="true" />
        </BaseButton>
        <BaseButton
          size="sm"
          variant="danger"
          :aria-label="`Delete ${material.title}`"
          title="Deletion will be enabled when the backend endpoint is ready."
          @click="emit('delete', material)"
        >
          <Trash2 :size="15" aria-hidden="true" />
        </BaseButton>
      </div>
    </div>
  </article>
</template>

<style scoped>
.upload-card {
  display: flex;
  min-width: 0;
  min-height: 290px;
  flex-direction: column;
  gap: 15px;
  padding: 18px;
  border: 1px solid #e6e1f2;
  border-radius: 16px;
  background: #fff;
  box-shadow: 0 8px 22px #2413440a;
}

.card-topline,
.file-meta,
.card-actions,
.manage-actions {
  display: flex;
  align-items: center;
}

.card-topline,
.file-meta,
.card-actions {
  justify-content: space-between;
  gap: 10px;
}

.file-icon {
  display: grid;
  width: 43px;
  height: 43px;
  flex: none;
  place-items: center;
  border-radius: 13px;
  background: #f2ebff;
  color: #7138df;
}

.status-badge {
  padding: 5px 10px;
  border-radius: 999px;
  background: #e9f8f1;
  color: #16734f;
  font-size: 11px;
  font-weight: 750;
  text-transform: capitalize;
}

.status-badge--pending {
  background: #fff6df;
  color: #8b6410;
}

.status-badge--rejected,
.status-badge--archived {
  background: #fff0f2;
  color: #a43c4c;
}

.card-copy {
  min-width: 0;
}

.card-copy h3 {
  display: -webkit-box;
  overflow: hidden;
  margin: 0;
  color: #1b2342;
  font-size: 16px;
  line-height: 1.4;
  overflow-wrap: anywhere;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}

.offering-label {
  margin: 7px 0 0;
  color: #6b44c5;
  font-size: 12px;
  font-weight: 700;
}

.description {
  display: -webkit-box;
  overflow: hidden;
  margin: 9px 0 0;
  color: #716b82;
  font-size: 13px;
  line-height: 1.55;
  overflow-wrap: anywhere;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}

.file-meta {
  min-width: 0;
  margin-top: auto;
  padding: 10px 0;
  border-top: 1px solid #f0edf6;
  color: #77718b;
  font-size: 11px;
}

.file-name {
  overflow: hidden;
  min-width: 0;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.file-size {
  flex: none;
}

.card-actions {
  flex-wrap: wrap;
}

.manage-actions {
  gap: 5px;
}

@media (max-width: 420px) {
  .upload-card {
    padding: 15px;
  }

  .card-actions > :first-child {
    flex: 1;
  }
}
</style>
