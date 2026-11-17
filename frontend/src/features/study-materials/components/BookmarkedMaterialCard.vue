<script setup lang="ts">
import { BookmarkCheck, Download, Eye, FileText } from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import type { BookmarkedStudyMaterial } from '../interfaces/bookmarkedMaterial.interface'

defineProps<{
  material: BookmarkedStudyMaterial
}>()

const emit = defineEmits<{
  view: [material: BookmarkedStudyMaterial]
  removeBookmark: [material: BookmarkedStudyMaterial]
  download: [material: BookmarkedStudyMaterial]
}>()

function formatFileSize(size: number): string {
  if (size < 1024 * 1024) return `${Math.max(1, Math.round(size / 1024))} KB`
  return `${(size / (1024 * 1024)).toFixed(1)} MB`
}
</script>

<template>
  <article class="bookmark-card">
    <div class="card-topline">
      <span class="file-icon" aria-hidden="true"><FileText :size="21" /></span>
      <span class="active-badge">Active</span>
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

    <div class="uploader-line">
      Shared by <strong>{{ material.uploader?.name || 'Campus learner' }}</strong>
    </div>

    <div class="card-actions">
      <BaseButton size="sm" variant="outline" @click="emit('view', material)">
        <Eye :size="15" aria-hidden="true" />
        Details
      </BaseButton>
      <BaseButton
        size="sm"
        variant="ghost"
        :aria-label="`Remove ${material.title} from bookmarks`"
        @click="emit('removeBookmark', material)"
      >
        <BookmarkCheck :size="16" aria-hidden="true" />
        Saved
      </BaseButton>
      <BaseButton
        size="sm"
        variant="ghost"
        :aria-label="`Download ${material.title}`"
        @click="emit('download', material)"
      >
        <Download :size="15" aria-hidden="true" />
        Download
      </BaseButton>
    </div>
  </article>
</template>

<style scoped>
.bookmark-card {
  display: flex;
  min-width: 0;
  min-height: 300px;
  flex-direction: column;
  gap: 14px;
  padding: 18px;
  border: 1px solid #e6e1f2;
  border-radius: 16px;
  background: #fff;
  box-shadow: 0 8px 22px #2413440a;
}

.card-topline,
.file-meta,
.card-actions {
  display: flex;
  align-items: center;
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

.active-badge {
  padding: 5px 10px;
  border-radius: 999px;
  background: #e9f8f1;
  color: #16734f;
  font-size: 11px;
  font-weight: 750;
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

.uploader-line {
  color: #77718b;
  font-size: 11px;
}

.uploader-line strong {
  color: #37304f;
}

.card-actions {
  flex-wrap: wrap;
}

@media (max-width: 420px) {
  .bookmark-card {
    padding: 15px;
  }
}
</style>
