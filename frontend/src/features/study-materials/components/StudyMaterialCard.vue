<script setup lang="ts">
import { computed } from 'vue'
import { FileText, UserRound } from '@lucide/vue'
import type { StudyMaterial } from '../interfaces/studyMaterial.interface'

const props = withDefaults(
  defineProps<{
    material: StudyMaterial
    uploaderLabel?: string
  }>(),
  { uploaderLabel: 'Shared by ' },
)

const uploaderName = computed(() => props.material.uploader?.name || 'Campus learner')

const officialDetails = computed(() => [
  props.material.subject_offering?.year_level.name,
  props.material.subject_offering?.semester.name,
  props.material.subject_offering?.major.code,
].filter((detail): detail is string => Boolean(detail)).join(' · '))

function formatFileSize(size: number): string {
  if (size < 1024 * 1024) return `${Math.max(1, Math.round(size / 1024))} KB`
  return `${(size / (1024 * 1024)).toFixed(1)} MB`
}
</script>

<template>
  <article class="material-card">
    <div v-if="$slots.bookmark" class="card-top-actions">
      <slot name="bookmark" />
    </div>

    <div class="card-copy">
      <h3>{{ material.title }}</h3>
      <p
        class="official-details"
        :class="{ 'official-details--empty': !officialDetails }"
        :aria-hidden="!officialDetails ? 'true' : undefined"
      >
        {{ officialDetails }}
      </p>
      <p class="offering-label">
        {{ material.subject_offering?.subject.subject_name
          || (material.subject_offering_id !== null ? `Subject offering #${material.subject_offering_id}` : 'Personal resource') }}
      </p>
      <p class="description">{{ material.description || 'No description provided.' }}</p>
      <p v-if="material.deleted_at" class="deleted-material-notice" role="status">
        The owner removed this material.
      </p>
    </div>

    <div class="file-meta">
      <span class="file-name" :title="material.original_filename">
        <FileText class="file-icon" :size="14" aria-hidden="true" />
        <span class="file-name-text">{{ material.original_filename }}</span>
      </span>
      <span class="file-size">{{ formatFileSize(material.file_size) }}</span>
    </div>

    <p class="uploader-line">
      <UserRound :size="14" aria-hidden="true" />
      <span>
        <template v-if="uploaderLabel">{{ uploaderLabel }} </template>
        <strong>{{ uploaderName }}</strong>
      </span>
    </p>

    <footer class="card-footer">
      <div class="card-actions">
        <div class="action-group">
          <slot name="primary-action" />
        </div>
        <div class="action-group action-group--end">
          <slot name="actions" />
        </div>
      </div>
    </footer>
  </article>
</template>

<style scoped>
.material-card {
  display: flex;
  height: auto;
  min-width: 0;
  flex-direction: column;
  gap: 12px;
  padding: 18px;
  border: 1px solid #e6e1f2;
  border-radius: 16px;
  background: #fff;
  box-shadow: 0 8px 22px #2413440a;
}
.card-top-actions {
  display: flex;
  min-height: 30px;
  justify-content: flex-end;
  align-items: flex-start;
}
.material-card:hover {
  transform: translateY(-2px);
  border-color: #cfc4e7;
  box-shadow: 0 5px 14px rgb(25 20 45 / 8%);
}

.material-card.selected {
  border-color: var(--purple);
  box-shadow: 0 0 0 2px rgb(114 70 219 / 12%);
}

.card-copy {
  min-width: 0;
}

.card-copy h3 {
  display: -webkit-box;
  overflow: hidden;
  margin: 0;
  color: #1b2342;
  font-size: 18px;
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

.official-details {
  min-height: 17px;
  margin: 7px 0 0;
  color: #817991;
  font-size: 12px;
  font-weight: 700;
}

.official-details--empty {
  visibility: hidden;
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

.deleted-material-notice {
  margin: 9px 0 0;
  color: #9b3544;
  font-size: 11px;
  font-weight: 650;
  line-height: 1.45;
}

.file-meta {
  display: flex;
  min-width: 0;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 10px 0;
  border-bottom: 1px solid #f0edf6;
  color: #77718b;
  font-size: 11px;
}

.file-name {
  display: flex;
  align-items: center;
  gap: 6px;
  overflow: hidden;
  min-width: 0;
}

.file-icon {
  flex: none;
  color: #8a5be0;
}

.file-name-text {
  overflow: hidden;
  min-width: 0;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.file-size {
  flex: none;
}

.uploader-line {
  display: flex;
  min-width: 0;
  align-items: center;
  gap: 6px;
  margin: 0;
  color: #77718b;
  font-size: 11px;
}

.uploader-line svg {
  flex: none;
  color: #8a5be0;
}

.uploader-line span {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.uploader-line strong {
  color: #37304f;
}

.card-actions,
.action-group {
  display: flex;
  align-items: center;
}

.card-footer {
  display: flex;
  justify-content: flex-end;
}

.card-actions {
  width: 100%;
  justify-content: flex-end;
  flex-wrap: wrap;
  gap: 7px;
}

.action-group {
  gap: 7px;
}

.action-group--end {
  justify-content: flex-end;
}

@media (max-width: 420px) {
  .material-card {
    padding: 15px;
  }
}
</style>
