<script setup lang="ts">
import { Eye } from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import StudyMaterialCard from './StudyMaterialCard.vue'
import StudyMaterialDownloadButton from './StudyMaterialDownloadButton.vue'
import StudyMaterialBookmarkButton from './StudyMaterialBookmarkButton.vue'
import type { BookmarkedStudyMaterial } from '../interfaces/bookmarkedMaterial.interface'

defineProps<{
  material: BookmarkedStudyMaterial
  downloading?: boolean
}>()

const emit = defineEmits<{
  view: [material: BookmarkedStudyMaterial]
  preview: [material: BookmarkedStudyMaterial]
  removeBookmark: [material: BookmarkedStudyMaterial]
  download: [material: BookmarkedStudyMaterial]
}>()
</script>

<template>
  <StudyMaterialCard :material="material">
    <template #bookmark>
      <StudyMaterialBookmarkButton
        saved
        :material-title="material.title"
        @toggle="emit('removeBookmark', material)"
      />
    </template>
    <template #primary-action>
      <BaseButton
        size="sm"
        variant="ghost"
        :aria-label="`Preview ${material.title}`"
        :title="material.deleted_at ? 'This material was deleted by its owner' : 'Preview material'"
        :disabled="Boolean(material.deleted_at)"
        @click="emit('preview', material)"
      >
        <Eye :size="15" aria-hidden="true" />Preview
      </BaseButton>
    </template>
    <template #actions>
      <StudyMaterialDownloadButton
        :material-title="material.title"
        :downloading="downloading"
        :disabled="Boolean(material.deleted_at)"
        disabled-reason="This material was deleted by its owner"
        @click="emit('download', material)"
      />
    </template>
  </StudyMaterialCard>
</template>
