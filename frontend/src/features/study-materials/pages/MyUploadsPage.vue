<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import { Inbox, Search, Upload, X } from '@lucide/vue'
import { RouterLink } from 'vue-router'
import PageHero from '@/components/layout/PageHero.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import MyUploadCard from '../components/MyUploadCard.vue'
import { myUploadsPreview } from '../data/myUploadsPreview.data'
import type { StudyMaterial } from '../interfaces/studyMaterial.interface'

const search = ref('')
const notice = ref('')
const selectedMaterial = ref<StudyMaterial | null>(null)
const detailsDialog = ref<HTMLDialogElement | null>(null)

// Preview-only until a My Uploads listing endpoint is available.
const uploads = ref<StudyMaterial[]>([...myUploadsPreview])

const filteredUploads = computed(() => {
  const term = search.value.trim().toLocaleLowerCase()
  if (!term) return uploads.value

  return uploads.value.filter((material) =>
    [
      material.title,
      material.description ?? '',
      material.original_filename,
      String(material.subject_offering_id),
    ].some((value) => value.toLocaleLowerCase().includes(term)),
  )
})

async function showDetails(material: StudyMaterial): Promise<void> {
  selectedMaterial.value = material
  await nextTick()
  detailsDialog.value?.showModal()
}

function closeDetails(): void {
  detailsDialog.value?.close()
}

function handleDialogClick(event: MouseEvent): void {
  if (event.target === detailsDialog.value) closeDetails()
}

function explainBackendPending(action: 'edit' | 'delete'): void {
  notice.value = action === 'edit'
    ? 'Editing and file replacement will be connected when the backend endpoints are ready.'
    : 'Delete will be connected when the backend endpoint is ready.'
}

function formatDate(value: string | null): string {
  if (!value) return 'Date unavailable'
  return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' }).format(new Date(value))
}

function formatFileSize(size: number): string {
  if (size < 1024 * 1024) return `${Math.max(1, Math.round(size / 1024))} KB`
  return `${(size / (1024 * 1024)).toFixed(1)} MB`
}
</script>

<template>
  <section class="my-uploads-page" aria-labelledby="my-uploads-title">
    <PageHero
      eyebrow="STUDY MATERIALS"
      title="My Study Uploads"
      title-id="my-uploads-title"
      description="Manage the learning resources you have shared with your campus community."
      :icon="Upload"
    />

    <p class="preview-notice" role="status">
      These cards use preview data. Your real uploads will appear here when the backend listing is connected.
    </p>

    <BaseCard as="section" padded class="uploads-panel" aria-labelledby="uploads-list-title">
      <div class="panel-heading">
        <div class="heading-icon" aria-hidden="true"><Upload :size="20" /></div>
        <div class="heading-copy">
          <h2 id="uploads-list-title">My uploads</h2>
          <p>{{ uploads.length }} sample resources</p>
        </div>
        <RouterLink
          class="upload-link"
          :to="{ name: 'study-materials', query: { upload: '1' } }"
        >
          <Upload :size="16" aria-hidden="true" />
          Upload Material
        </RouterLink>
      </div>

      <div class="uploads-toolbar">
        <label class="search-field">
          <Search :size="17" aria-hidden="true" />
          <span class="sr-only">Search your uploads</span>
          <input v-model="search" type="search" placeholder="Search titles or filenames..." />
        </label>
        <span class="result-count">{{ filteredUploads.length }} shown</span>
      </div>

      <p v-if="notice" class="action-notice" role="status">{{ notice }}</p>

      <BaseEmptyState
        v-if="filteredUploads.length === 0"
        :title="search.trim() ? 'No matching uploads' : 'No uploads yet'"
        :description="search.trim()
          ? 'Try another title, filename, or offering ID.'
          : 'Upload a study resource and it will appear here.'"
      >
        <template #icon><Inbox :size="38" /></template>
      </BaseEmptyState>

      <div v-else class="uploads-grid">
        <MyUploadCard
          v-for="material in filteredUploads"
          :key="material.id"
          :material="material"
          @view="showDetails"
          @edit="explainBackendPending('edit')"
          @delete="explainBackendPending('delete')"
        />
      </div>
    </BaseCard>

    <dialog
      ref="detailsDialog"
      class="details-dialog"
      aria-labelledby="upload-details-title"
      @click="handleDialogClick"
    >
      <section v-if="selectedMaterial" class="details-shell">
        <header class="details-heading">
          <div>
            <p class="eyebrow">UPLOAD DETAILS</p>
            <h2 id="upload-details-title">{{ selectedMaterial.title }}</h2>
          </div>
          <button class="close-button" type="button" aria-label="Close details" @click="closeDetails">
            <X :size="19" aria-hidden="true" />
          </button>
        </header>
        <div class="details-content">
          <p class="details-description">
            {{ selectedMaterial.description || 'No description provided.' }}
          </p>
          <dl class="details-list">
            <div><dt>Subject offering</dt><dd>#{{ selectedMaterial.subject_offering_id }}</dd></div>
            <div><dt>Filename</dt><dd>{{ selectedMaterial.original_filename }}</dd></div>
            <div><dt>File type</dt><dd>{{ selectedMaterial.file_type.toUpperCase() }}</dd></div>
            <div><dt>File size</dt><dd>{{ formatFileSize(selectedMaterial.file_size) }}</dd></div>
            <div><dt>Status</dt><dd class="detail-status">{{ selectedMaterial.status }}</dd></div>
            <div><dt>Uploaded</dt><dd>{{ formatDate(selectedMaterial.created_at) }}</dd></div>
          </dl>
        </div>
      </section>
    </dialog>
  </section>
</template>

<style scoped>
.my-uploads-page {
  display: grid;
  gap: 17px;
  color: var(--text);
}

.eyebrow {
  margin: 0 0 7px;
  color: #6a43cc;
  font-size: 11px;
  font-weight: 850;
  letter-spacing: 0.13em;
}

.preview-notice,
.action-notice {
  margin: 0;
  padding: 11px 14px;
  border: 1px solid #ded4ff;
  border-radius: 11px;
  background: #f8f5ff;
  color: #5936a8;
  font-size: 12px;
  line-height: 1.5;
}

.uploads-panel {
  display: grid;
  gap: 20px;
}

.panel-heading {
  display: flex;
  align-items: center;
  gap: 13px;
  min-width: 0;
}

.heading-icon {
  display: grid;
  width: 45px;
  height: 45px;
  flex: none;
  place-items: center;
  border-radius: 13px;
  background: #f1eaff;
  color: #7039dd;
}

.heading-copy {
  min-width: 0;
}

.heading-copy h2 {
  margin: 0;
  color: var(--text);
  font-size: 18px;
}

.heading-copy p {
  margin: 5px 0 0;
  color: var(--muted);
  font-size: 12px;
}

.upload-link {
  display: inline-flex;
  min-height: 42px;
  align-items: center;
  justify-content: center;
  gap: 7px;
  margin-left: auto;
  padding: 0 14px;
  border-radius: 10px;
  background: linear-gradient(115deg, #8233f4, #5727ce);
  color: #fff;
  font-size: 13px;
  font-weight: 750;
  text-decoration: none;
  white-space: nowrap;
}

.upload-link:hover {
  filter: brightness(1.07);
}

.upload-link:focus-visible,
.close-button:focus-visible {
  outline: 2px solid #6c2dea;
  outline-offset: 2px;
}

.uploads-toolbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.search-field {
  display: flex;
  width: min(440px, 100%);
  min-width: 0;
  min-height: 43px;
  align-items: center;
  gap: 9px;
  padding: 0 12px;
  border: 1px solid #ded7f2;
  border-radius: 11px;
  background: #fff;
  color: #817998;
}

.search-field:focus-within {
  border-color: #966cf0;
  box-shadow: 0 0 0 3px #966cf01a;
}

.search-field input {
  width: 100%;
  min-width: 0;
  border: 0;
  outline: 0;
  background: transparent;
  color: var(--text);
  font: inherit;
  font-size: 13px;
}

.result-count {
  flex: none;
  color: var(--muted);
  font-size: 12px;
}

.uploads-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 290px), 1fr));
  align-items: stretch;
  gap: 15px;
}

.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  margin: -1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  border: 0;
}

.details-dialog {
  position: fixed;
  inset: 0;
  width: min(560px, calc(100vw - 28px));
  max-width: none;
  max-height: calc(100dvh - 28px);
  margin: auto;
  padding: 0;
  overflow: auto;
  border: 1px solid #e7e0f5;
  border-radius: 18px;
  background: #fff;
  box-shadow: 0 24px 80px #21134230;
}

.details-dialog::backdrop {
  background: #17112b75;
  backdrop-filter: blur(6px);
}

.details-shell {
  overflow: hidden;
}

.details-heading {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 14px;
  padding: 20px 22px;
  background: linear-gradient(105deg, #f3edff, #e6ddff);
}

.details-heading h2 {
  margin: 0;
  color: #172244;
  font-size: 21px;
  overflow-wrap: anywhere;
}

.close-button {
  display: grid;
  width: 36px;
  height: 36px;
  flex: none;
  place-items: center;
  border: 0;
  border-radius: 10px;
  background: #fff;
  color: #6335c5;
  cursor: pointer;
}

.details-content {
  padding: 22px;
}

.details-description {
  margin: 0 0 18px;
  color: #6f6981;
  line-height: 1.6;
}

.details-list {
  display: grid;
  gap: 0;
  margin: 0;
}

.details-list > div {
  display: flex;
  justify-content: space-between;
  gap: 16px;
  padding: 11px 0;
  border-top: 1px solid #f0edf6;
}

.details-list dt {
  color: #77718b;
  font-size: 12px;
}

.details-list dd {
  margin: 0;
  color: #292345;
  font-size: 12px;
  font-weight: 700;
  text-align: right;
  overflow-wrap: anywhere;
}

.detail-status {
  color: #16734f !important;
  text-transform: capitalize;
}

@media (max-width: 560px) {
  .panel-heading {
    flex-wrap: wrap;
  }

  .heading-copy {
    flex: 1;
  }

  .upload-link {
    width: 100%;
    margin: 4px 0 0;
  }

  .uploads-toolbar {
    align-items: flex-start;
    flex-direction: column;
  }

  .search-field {
    width: 100%;
  }
}
</style>
