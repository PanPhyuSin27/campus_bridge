<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { BookOpen, Bookmark, Download, Inbox, Search, Upload, X } from '@lucide/vue'
import PageHero from '@/components/layout/PageHero.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import StudyMaterialUploadForm from '../components/StudyMaterialUploadForm.vue'
import type { CreateStudyMaterialPayload } from '../interfaces/studyMaterial.interface'
import { useStudyMaterials } from '../queries/useStudyMaterials'
import { useUploadStudyMaterial } from '../mutations/useUploadStudyMaterial'
import { useBookmarkStudyMaterial } from '../mutations/useBookmarkStudyMaterial'
import { downloadStudyMaterial } from '../api/studyMaterial.api'

const uploadDialog = ref<HTMLDialogElement | null>(null)
const search = ref('')
const uploadNotice = ref('')
const materialNotice = ref('')
const route = useRoute()
const router = useRouter()
const { data: materialPage, isPending: isMaterialsPending, isError: isMaterialsError } =
  useStudyMaterials(search)
const {
  mutate: uploadMaterial,
  isPending: isUploading,
  error: uploadError,
} = useUploadStudyMaterial()
const { mutate: bookmarkMaterial } = useBookmarkStudyMaterial()

onMounted(() => {
  if (route.query.upload === '1') openUploadDialog()
})

function openUploadDialog(): void {
  uploadNotice.value = ''
  uploadDialog.value?.showModal()
}

function closeUploadDialog(): void {
  uploadDialog.value?.close()

  if (route.query.upload === '1') {
    void router.replace({ name: 'study-materials' })
  }
}

function handleUploadSubmit(payload: CreateStudyMaterialPayload): void {
  uploadMaterial(payload, {
    onSuccess: () => {
      uploadNotice.value = 'Study material uploaded successfully.'
      closeUploadDialog()
    },
  })
}

function formatFileSize(size: number): string {
  if (size < 1024 * 1024) return `${Math.max(1, Math.round(size / 1024))} KB`
  return `${(size / (1024 * 1024)).toFixed(1)} MB`
}

function saveBookmark(id: number): void {
  bookmarkMaterial(id, {
    onSuccess: () => {
      materialNotice.value = 'Material saved to bookmarks.'
    },
  })
}

async function downloadMaterial(id: number, filename: string): Promise<void> {
  try {
    const blob = await downloadStudyMaterial(id)
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    link.download = filename
    link.click()
    URL.revokeObjectURL(url)
  } catch {
    materialNotice.value = 'Material could not be downloaded. Please try again.'
  }
}
</script>

<template>
  <section class="study-materials-page" aria-labelledby="study-materials-title">
    <PageHero
      eyebrow="SHARE WHAT YOU KNOW"
      title="Study Materials"
      title-id="study-materials-title"
      description="Browse course resources shared by your campus community."
      :icon="BookOpen"
    />
    <p v-if="uploadError" class="upload-error" role="alert">
      The study material could not be uploaded. Please check the form and try again.
    </p>

    <BaseCard as="section" padded class="materials-panel" aria-labelledby="browse-heading">
      <div class="panel-heading">
        <div class="heading-icon" aria-hidden="true">
          <BookOpen :size="20" />
        </div>
        <div class="heading-copy">
          <h2 id="browse-heading">Browse Materials</h2>
          <p>Find notes, slides, and documents for your courses.</p>
        </div>
        <BaseButton class="upload-button" @click="openUploadDialog">
          <Upload :size="15" aria-hidden="true" />
          Upload Material
        </BaseButton>
      </div>

      <div class="materials-toolbar" role="search" aria-label="Filter study materials">
        <label class="search-field">
          <Search :size="17" aria-hidden="true" />
          <span class="sr-only">Search materials</span>
          <input
            v-model="search"
            type="search"
            placeholder="Search titles and filenames..."
          />
        </label>
      </div>

      <BaseEmptyState
        v-if="isMaterialsPending || isMaterialsError || !materialPage?.data.length"
        :title="isMaterialsPending
          ? 'Loading study materials...'
          : isMaterialsError
            ? 'Study materials could not be loaded'
            : 'No study materials to show yet'"
        :description="isMaterialsError
          ? 'Please try again later.'
          : 'Course resources shared by learners will appear here. You can be the first to upload one.'"
      >
        <template #icon><Inbox :size="38" /></template>
        <template #action>
          <BaseButton v-if="!isMaterialsPending" size="sm" @click="openUploadDialog">
            <Upload :size="15" aria-hidden="true" />
            Upload Material
          </BaseButton>
        </template>
      </BaseEmptyState>

      <div v-else class="materials-grid">
        <article v-for="material in materialPage.data" :key="material.id" class="material-card">
          <div class="material-card-icon" aria-hidden="true"><BookOpen :size="20" /></div>
          <div class="material-card-copy">
            <h3>{{ material.title }}</h3>
            <p>
              {{ material.subject_offering?.subject.subject_name
                || `Subject offering #${material.subject_offering_id}` }}
            </p>
            <span>{{ material.original_filename }} · {{ formatFileSize(material.file_size) }}</span>
          </div>
          <BaseButton
            variant="outline"
            size="sm"
            @click="saveBookmark(material.id)"
          >
            <Bookmark :size="14" aria-hidden="true" />
            Save
          </BaseButton>
          <BaseButton
            variant="ghost"
            size="sm"
            @click="downloadMaterial(material.id, material.original_filename)"
          >
            <Download :size="14" aria-hidden="true" />
            Download
          </BaseButton>
        </article>
      </div>
      <p v-if="materialNotice" class="upload-notice" role="status">{{ materialNotice }}</p>
    </BaseCard>

    <dialog
      ref="uploadDialog"
      class="upload-dialog"
      aria-labelledby="upload-dialog-title"
      @cancel.prevent
    >
      <section class="dialog-shell">
        <header class="dialog-heading">
          <div>
            <p class="eyebrow">STUDY MATERIALS</p>
            <h2 id="upload-dialog-title">Upload a study material</h2>
          </div>
          <BaseButton variant="ghost" aria-label="Close upload form" @click="closeUploadDialog">
            <X :size="19" aria-hidden="true" />
          </BaseButton>
        </header>

        <div class="dialog-content">
          <p v-if="uploadNotice" class="upload-notice" role="status">
            {{ uploadNotice }}
          </p>
          <StudyMaterialUploadForm
            :submitting="isUploading"
            @submit="handleUploadSubmit"
            @cancel="closeUploadDialog"
          />
        </div>
      </section>
    </dialog>
  </section>
</template>

<style scoped>
.study-materials-page {
  display: grid;
  gap: 18px;
  color: var(--text);
}

.eyebrow {
  margin: 0 0 7px;
  color: #6a43cc;
  font-size: 11px;
  font-weight: 850;
  letter-spacing: 0.13em;
}

.materials-panel {
  display: grid;
  gap: 20px;
}

.upload-error {
  margin: 0;
  color: #b4233a;
  font-size: 13px;
  font-weight: 650;
}

.panel-heading {
  display: flex;
  align-items: center;
  gap: 13px;
  min-width: 0;
}

.heading-icon {
  display: grid;
  width: 46px;
  height: 46px;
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
  font-size: 19px;
}

.heading-copy p {
  margin: 5px 0 0;
  color: var(--muted);
  font-size: 13px;
}

.upload-button {
  margin-left: auto;
  flex: none;
}

.materials-toolbar {
  display: flex;
}

.materials-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px;
}

.material-card {
  display: flex;
  min-width: 0;
  align-items: center;
  gap: 12px;
  padding: 15px;
  border: 1px solid #e6e1f2;
  border-radius: 14px;
  background: #fff;
}

.material-card-icon {
  display: grid;
  width: 40px;
  height: 40px;
  flex: none;
  place-items: center;
  border-radius: 11px;
  background: #f2ebff;
  color: #7138df;
}

.material-card-copy {
  min-width: 0;
  margin-right: auto;
}

.material-card-copy h3 {
  margin: 0;
  overflow: hidden;
  color: var(--text);
  font-size: 14px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.material-card-copy p,
.material-card-copy span {
  display: block;
  margin: 4px 0 0;
  overflow: hidden;
  color: var(--muted);
  font-size: 11px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.material-card-copy span {
  color: #77718b;
}

.search-field {
  display: flex;
  width: min(460px, 100%);
  min-width: 0;
  min-height: 44px;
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

.upload-dialog {
  position: fixed;
  inset: 0;
  width: min(850px, calc(100vw - 28px));
  max-width: none;
  max-height: calc(100dvh - 28px);
  margin: auto;
  padding: 0;
  overflow: hidden;
  border: 0;
  border-radius: 20px;
  background: transparent;
}

.upload-dialog::backdrop {
  background: #17112b75;
  backdrop-filter: blur(7px);
}

.dialog-shell {
  display: grid;
  grid-template-rows: auto minmax(0, 1fr);
  max-height: calc(100dvh - 28px);
  overflow: hidden;
  border: 1px solid #e7e0f5;
  border-radius: 20px;
  background: #fff;
  box-shadow: 0 24px 80px #21134230;
}

.dialog-heading {
  display: flex;
  min-height: 88px;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  padding: 18px 24px;
  background: linear-gradient(105deg, #f3edff, #e6ddff);
}

.dialog-heading .eyebrow {
  margin-bottom: 4px;
}

.dialog-heading h2 {
  margin: 0;
  color: #172244;
  font-size: 22px;
}

.dialog-content {
  min-height: 0;
  overflow-y: auto;
  overscroll-behavior: contain;
  padding: 24px;
}

.upload-notice {
  margin: 0 0 18px;
  padding: 11px 13px;
  border: 1px solid #ded4ff;
  border-radius: 10px;
  background: #f8f5ff;
  color: #5936a8;
  font-size: 13px;
}

@media (max-width: 560px) {
  .materials-grid {
    grid-template-columns: 1fr;
  }

  .panel-heading {
    flex-wrap: wrap;
  }

  .heading-copy {
    flex: 1;
  }

  .upload-button {
    width: 100%;
    margin: 4px 0 0;
  }

  .dialog-heading {
    min-height: 78px;
    padding: 14px 16px;
  }

  .dialog-heading h2 {
    font-size: 19px;
  }

  .dialog-content {
    padding: 16px;
  }
}
</style>
