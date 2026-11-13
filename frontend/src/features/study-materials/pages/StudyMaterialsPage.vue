<script setup lang="ts">
import { ref } from 'vue'
import { BookOpen, Inbox, Search, Upload, X } from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import StudyMaterialUploadForm from '../components/StudyMaterialUploadForm.vue'
import type { CreateStudyMaterialPayload } from '../interfaces/studyMaterial.interface'

const uploadDialog = ref<HTMLDialogElement | null>(null)
const search = ref('')
const uploadNotice = ref('')

function openUploadDialog(): void {
  uploadNotice.value = ''
  uploadDialog.value?.showModal()
}

function closeUploadDialog(): void {
  uploadDialog.value?.close()
}

function handleDialogClick(event: MouseEvent): void {
  if (event.target === uploadDialog.value) {
    closeUploadDialog()
  }
}

function handleUploadSubmit(_payload: CreateStudyMaterialPayload): void {
  uploadNotice.value = 'The upload form is ready. File upload will be connected next.'
}
</script>

<template>
  <section class="study-materials-page" aria-labelledby="study-materials-title">
    <header class="materials-hero">
      <div class="hero-copy">
        <p class="eyebrow">SHARE WHAT YOU KNOW</p>
        <h1 id="study-materials-title">Study Materials</h1>
        <p>Browse course resources shared by your campus community.</p>
      </div>
      <span class="hero-icon" aria-hidden="true">
        <BookOpen :size="54" stroke-width="1.6" />
      </span>
    </header>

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
          <Upload :size="17" aria-hidden="true" />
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
        title="No study materials to show yet"
        description="Course resources shared by learners will appear here. You can be the first to upload one."
      >
        <template #icon><Inbox :size="38" /></template>
        <template #action>
          <BaseButton size="sm" @click="openUploadDialog">
            <Upload :size="15" aria-hidden="true" />
            Upload Material
          </BaseButton>
        </template>
      </BaseEmptyState>
    </BaseCard>

    <dialog
      ref="uploadDialog"
      class="upload-dialog"
      aria-labelledby="upload-dialog-title"
      @click="handleDialogClick"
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
          <StudyMaterialUploadForm @submit="handleUploadSubmit" @cancel="closeUploadDialog" />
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

.materials-hero {
  position: relative;
  display: flex;
  min-height: 150px;
  align-items: center;
  justify-content: space-between;
  gap: 20px;
  overflow: hidden;
  padding: 25px 30px;
  border: 1px solid #e2d9fc;
  border-radius: 19px;
  background: linear-gradient(106deg, #f2ecff, #ece1ff 57%, #d1cdfc);
}

.materials-hero::after {
  position: absolute;
  right: -60px;
  bottom: -180px;
  width: 280px;
  height: 245px;
  border-radius: 50%;
  background: #fff6;
  content: '';
}

.hero-copy {
  position: relative;
  z-index: 1;
}

.eyebrow {
  margin: 0 0 7px;
  color: #6a43cc;
  font-size: 11px;
  font-weight: 850;
  letter-spacing: 0.13em;
}

.materials-hero h1 {
  margin: 0;
  color: #172244;
  font-size: 30px;
}

.materials-hero .hero-copy > p:last-child {
  margin: 8px 0 0;
  color: #625b7c;
}

.hero-icon {
  position: relative;
  z-index: 1;
  display: grid;
  width: 86px;
  height: 86px;
  flex: none;
  place-items: center;
  border-radius: 24px;
  background: #ffffff8c;
  color: #7246db;
}

.materials-panel {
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
  .materials-hero {
    min-height: 125px;
    padding: 20px;
  }

  .materials-hero h1 {
    font-size: 25px;
  }

  .hero-icon {
    width: 62px;
    height: 62px;
    border-radius: 18px;
  }

  .hero-icon svg {
    width: 38px;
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
