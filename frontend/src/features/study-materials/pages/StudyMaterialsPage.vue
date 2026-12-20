<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { BookOpen, Eye, Inbox, Search, Upload, X } from '@lucide/vue'
import PageHero from '@/components/layout/PageHero.vue'
import { useToast } from '@/composables/useToast'
import { useInitialLoadingOverlay } from '@/composables/loadingOverlay'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import ClearFiltersButton from '@/components/ui/ClearFiltersButton.vue'
import { ITEMS_PER_PAGE } from '@/constants/pagination'
import StudyMaterialCard from '../components/StudyMaterialCard.vue'
import StudyMaterialDownloadButton from '../components/StudyMaterialDownloadButton.vue'
import StudyMaterialBookmarkButton from '../components/StudyMaterialBookmarkButton.vue'
import StudyMaterialUploadForm from '../components/StudyMaterialUploadForm.vue'
import StudyMaterialPreviewDialog from '../components/StudyMaterialPreviewDialog.vue'
import type {
  CreateStudyMaterialPayload,
  StudyMaterial,
} from '../interfaces/studyMaterial.interface'
import { useStudyMaterials } from '../queries/useStudyMaterials'
import { useUploadStudyMaterial } from '../mutations/useUploadStudyMaterial'
import { useBookmarkStudyMaterial } from '../mutations/useBookmarkStudyMaterial'
import { useRemoveStudyMaterialBookmark } from '../mutations/useRemoveStudyMaterialBookmark'
import { downloadStudyMaterial } from '../api/studyMaterial.api'
import { useSubjectOfferings } from '../../peer-learning/queries/useSubjectOfferings'
import { getStudyMaterialApiErrorMessage } from '../utils/apiErrorMessage'
import { useDebouncedSearch } from '../utils/useDebouncedSearch'

const uploadDialog = ref<HTMLDialogElement | null>(null)
const toast = useToast()
const previewDialog = ref<InstanceType<typeof StudyMaterialPreviewDialog> | null>(null)
const { searchInput, searchTerm, clearSearch } = useDebouncedSearch()
const materialType = ref<'official' | 'custom' | ''>('')
const academicYearId = ref<number | null>(null)
const yearLevelId = ref<number | null>(null)
const currentPage = ref(1)
const materialNotice = ref('')
const uploadFormKey = ref(0)
const bookmarkPendingId = ref<number | null>(null)
const downloadingMaterialIds = ref(new Set<number>())
const route = useRoute()
const router = useRouter()
const { data: subjectOfferingPage } = useSubjectOfferings()
const academicYearOptions = computed(() => {
  const options = new Map<number, string>()

  for (const offering of subjectOfferingPage.value?.data ?? []) {
    if (offering.academic_year.id !== null) {
      options.set(offering.academic_year.id, offering.academic_year.name ?? 'Unnamed')
    }
  }

  return [...options].map(([id, name]) => ({ id, name }))
})
const yearLevelOptions = computed(() => {
  const options = new Map<number, string>()

  for (const offering of subjectOfferingPage.value?.data ?? []) {
    if (
      offering.year_level.id !== null
      && (!academicYearId.value || offering.academic_year.id === academicYearId.value)
    ) {
      options.set(offering.year_level.id, offering.year_level.name ?? 'Unnamed')
    }
  }

  return [...options].map(([id, name]) => ({ id, name }))
})
const filters = computed(() => ({
  search: searchTerm.value || undefined,
  material_type: materialType.value || undefined,
  academic_year_id: academicYearId.value ?? undefined,
  year_level_id: yearLevelId.value ?? undefined,
  per_page: ITEMS_PER_PAGE,
  page: currentPage.value,
}))
const hasActiveFilters = computed(() =>
  Boolean(searchInput.value.trim() || materialType.value || academicYearId.value || yearLevelId.value),
)
const {
  data: materialPage,
  isPending: isMaterialsPending,
  isLoading: isMaterialsLoading,
  isError: isMaterialsError,
} =
  useStudyMaterials(filters)
useInitialLoadingOverlay(isMaterialsLoading)
const {
  mutate: uploadMaterial,
  isPending: isUploading,
  error: uploadError,
  reset: resetUpload,
} = useUploadStudyMaterial()
const { mutate: bookmarkMaterial } = useBookmarkStudyMaterial()
const { mutate: removeBookmark } = useRemoveStudyMaterialBookmark()
const uploadErrorMessage = computed(() =>
  uploadError.value
    ? getStudyMaterialApiErrorMessage(uploadError.value, 'upload the study material')
    : '',
)

watch(materialType, (type) => {
  if (type !== 'official') {
    academicYearId.value = null
    yearLevelId.value = null
  }
})

watch(academicYearId, () => {
  yearLevelId.value = null
})

watch([searchTerm, materialType, academicYearId, yearLevelId], () => {
  currentPage.value = 1
}, { flush: 'sync' })

watch(() => materialPage.value?.meta.last_page, (pages) => {
  if (pages && currentPage.value > pages) currentPage.value = pages
})

function clearFilters(): void {
  clearSearch()
  materialType.value = ''
  academicYearId.value = null
  yearLevelId.value = null
}

onMounted(() => {
  if (route.query.upload === '1') openUploadDialog()
})

function openUploadDialog(): void {
  resetUpload()
  materialNotice.value = ''
  uploadFormKey.value += 1
  uploadDialog.value?.showModal()
}

function closeUploadDialog(): void {
  uploadDialog.value?.close()

  if (route.query.upload === '1') {
    void router.replace({ name: 'study-materials' })
  }
}

function handleUploadSubmit(payload: CreateStudyMaterialPayload): void {
  resetUpload()
  materialNotice.value = ''
  uploadMaterial(payload, {
    onSuccess: () => {
      toast.success('Study material uploaded successfully.')
      uploadFormKey.value += 1
      closeUploadDialog()
    },
  })
}

function toggleBookmark(material: StudyMaterial): void {
  const wasBookmarked = material.is_bookmarked === true

  bookmarkPendingId.value = material.id
  const options = {
    onSuccess: () => {
      material.is_bookmarked = !wasBookmarked
      toast.success(wasBookmarked ? 'Material removed from bookmarks.' : 'Material saved to bookmarks.')
    },
    onError: () => {
      toast.error('Bookmark could not be updated. Please try again.')
    },
    onSettled: () => {
      bookmarkPendingId.value = null
    },
  }

  if (wasBookmarked) {
    removeBookmark(material.id, options)
    return
  }

  bookmarkMaterial(material.id, options)
}

async function downloadMaterial(id: number, filename: string): Promise<void> {
  if (downloadingMaterialIds.value.has(id)) return

  downloadingMaterialIds.value.add(id)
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
  } finally {
    downloadingMaterialIds.value.delete(id)
  }
}

function openPreview(material: StudyMaterial): void {
  void previewDialog.value?.open(material)
}

watch(
  () => [route.query.preview, materialPage.value?.data] as const,
  async ([previewId, materials]) => {
    if (typeof previewId !== 'string' || !materials) return

    const selectedMaterial = materials.find(
      (material) => String(material.id) === previewId,
    )
    if (!selectedMaterial) return

    await nextTick()
    openPreview(selectedMaterial)

    const query = { ...route.query }
    delete query.preview
    void router.replace({ query })
  },
  { immediate: true, flush: 'post' },
)
</script>

<template>
  <section class="study-materials-page" aria-labelledby="study-materials-title">
    <PageHero
      title="Study Materials"
      title-id="study-materials-title"
      description="Browse course resources shared by your campus community."
      :icon="BookOpen"
    />

    <BaseCard as="section" padded class="materials-panel" aria-label="Browse study materials">
      <div class="materials-toolbar" role="search" aria-label="Filter study materials">
        <label class="search-field">
          <Search :size="17" aria-hidden="true" />
          <span class="sr-only">Search materials</span>
          <input
            v-model="searchInput"
            type="search"
            placeholder="Search titles and filenames..."
          />
        </label>
        <div class="materials-toolbar-actions">
          <div class="material-filters" aria-label="Filter study materials">
            <label class="filter-field">
              <span class="sr-only">Material type</span>
              <select v-model="materialType">
                <option value="">All materials</option>
                <option value="official">Official subjects</option>
                <option value="custom">Custom materials</option>
              </select>
            </label>
            <label class="filter-field">
              <span class="sr-only">Academic year</span>
              <select
                v-model="academicYearId"
                :disabled="materialType === 'custom' || !academicYearOptions.length"
              >
                <option :value="null">All years</option>
                <option v-for="option in academicYearOptions" :key="option.id" :value="option.id">
                  {{ option.name }}
                </option>
              </select>
            </label>
            <label class="filter-field">
              <span class="sr-only">Year level</span>
              <select
                v-model="yearLevelId"
                :disabled="materialType === 'custom' || !academicYearId || !yearLevelOptions.length"
              >
                <option :value="null">All levels</option>
                <option v-for="option in yearLevelOptions" :key="option.id" :value="option.id">
                  {{ option.name }}
                </option>
              </select>
            </label>
            <ClearFiltersButton v-if="hasActiveFilters" @clear="clearFilters" />
          </div>
          <BaseButton class="upload-button" @click="openUploadDialog">
            <Upload :size="15" aria-hidden="true" />
            Upload Material
          </BaseButton>
        </div>
      </div>

      <div v-if="materialPage" class="materials-summary" aria-live="polite">
        {{ materialPage.meta.total }}
        {{ materialPage.meta.total === 1 ? 'material' : 'materials' }}
      </div>

      <p v-if="materialNotice" class="upload-notice" role="status">{{ materialNotice }}</p>

      <BaseEmptyState
        v-if="isMaterialsError || (!isMaterialsLoading && !materialPage?.data.length)"
        :title="isMaterialsError ? 'Study materials could not be loaded' : 'No study materials to show yet'"
        :description="isMaterialsError
          ? 'Please try again later.'
          : 'Course resources shared by learners will appear here. You can be the first to upload one.'"
      >
        <template #icon><Inbox :size="38" /></template>
        <template #action>
          <BaseButton size="sm" @click="openUploadDialog">
            <Upload :size="15" aria-hidden="true" />
            Upload Material
          </BaseButton>
        </template>
      </BaseEmptyState>

      <div
        v-else-if="!isMaterialsLoading && !isMaterialsError && materialPage"
        class="materials-grid"
      >
        <StudyMaterialCard
          v-for="material in materialPage.data"
          :key="material.id"
          :material="material"
        >
          <template #bookmark>
            <StudyMaterialBookmarkButton
              :saved="material.is_bookmarked === true"
              :material-title="material.title"
              :disabled="bookmarkPendingId === material.id"
              @toggle="toggleBookmark(material)"
            />
          </template>
          <template #primary-action>
            <BaseButton
              variant="ghost"
              size="sm"
              :aria-label="`Preview ${material.title}`"
              @click="openPreview(material)"
            >
              <Eye :size="15" aria-hidden="true" /> Preview
            </BaseButton>
          </template>
          <template #actions>
            <StudyMaterialDownloadButton
              :material-title="material.title"
              :downloading="downloadingMaterialIds.has(material.id)"
              @click="downloadMaterial(material.id, material.original_filename)"
            />
          </template>
        </StudyMaterialCard>
      </div>
      <BasePagination
        v-if="!isMaterialsLoading && !isMaterialsError && (materialPage?.meta.total ?? 0) > ITEMS_PER_PAGE"
        label="Study materials pagination"
        :current-page="currentPage"
        :last-page="materialPage?.meta.last_page ?? 1"
        :total="materialPage?.meta.total ?? 0"
        :per-page="ITEMS_PER_PAGE"
        item-label="materials"
        :busy="isMaterialsPending"
        @page="currentPage = $event"
      />
    </BaseCard>

    <StudyMaterialPreviewDialog ref="previewDialog" />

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
          <StudyMaterialUploadForm
            :key="uploadFormKey"
            :submitting="isUploading"
            :upload-error-message="uploadErrorMessage"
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

.materials-toolbar {
  display: flex;
  width: 100%;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.upload-button {
  flex: none;
}

.materials-summary {
  display: flex;
  width: 100%;
  justify-content: flex-end;
  margin: 0 0 6px;
  color: var(--muted);
  font-size: 12px;
  font-weight: 650;
  text-align: right;
}


.materials-toolbar-actions {
  display: flex;
  min-width: 0;
  flex: 0 1 auto;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  margin-left: auto;
}

.material-filters {
  display: flex;
  flex: 0 1 auto;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
}

.filter-field {
  display: grid;
  min-width: 125px;
  gap: 4px;
}

.filter-field select {
  min-height: 36px;
  padding: 6px 9px;
  border: 1px solid #dcd8ef;
  border-radius: 8px;
  background: #fff;
  color: var(--text);
  font: inherit;
  font-size: 12px;
}

.filter-field select:focus-visible {
  outline: 2px solid #6c2dea;
  outline-offset: 2px;
}

.filter-field select:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

.materials-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  align-items: start;
  gap: 20px;
}

.search-field {
  display: flex;
  flex: 1 1 240px;
  width: 100%;
  min-width: 180px;
  max-width: 330px;
  min-height: 38px;
  align-items: center;
  gap: 8px;
  padding: 0 11px;
  border: 1px solid #e2dcf2;
  border-radius: 9px;
  background: #fff;
  color: #85809a;
}

.search-field:focus-within {
  border-color: #9b79ed;
  box-shadow: 0 0 0 3px #7435ec14;
}

.search-field input {
  width: 100%;
  min-width: 0;
  border: 0;
  outline: 0;
  background: transparent;
  color: var(--text);
  font: inherit;
  font-size: 12px;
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
  width: min(1120px, calc(100vw - 28px));
  max-width: none;
  height: min(860px, calc(100dvh - 24px));
  max-height: calc(100dvh - 24px);
  margin: auto;
  padding: 0;
  overflow: hidden;
  border: 0;
  border-radius: 22px;
  background: transparent;
}

.upload-dialog::backdrop {
  background: #17112b75;
  backdrop-filter: blur(7px);
}

.dialog-shell {
  display: grid;
  grid-template-rows: auto minmax(0, 1fr);
  height: min(860px, calc(100dvh - 24px));
  max-height: calc(100dvh - 24px);
  overflow: hidden;
  border: 1px solid #e7e0f5;
  border-radius: 22px;
  background: #fff;
  box-shadow: 0 24px 80px #21134230;
}

.dialog-heading {
  display: flex;
  min-height: 100px;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  padding: 20px 26px;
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
  padding: 18px 26px 20px;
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

@media (max-width: 1000px) {
  .materials-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .search-field {
    max-width: none;
  }

  .materials-toolbar-actions {
    width: 100%;
    flex-wrap: wrap;
    justify-content: flex-end;
    margin-left: 0;
  }

  .material-filters {
    flex-wrap: wrap;
    justify-content: flex-end;
  }
}

@media (max-width: 480px) {
  .materials-grid {
    grid-template-columns: minmax(0, 1fr);
  }

  .materials-toolbar-actions {
    display: grid;
    grid-template-columns: 1fr;
  }

  .material-filters {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .materials-toolbar-actions > :deep(button) {
    width: 100%;
    grid-column: 1 / -1;
  }
}

@media (max-width: 560px) {
  .dialog-heading {
    min-height: 84px;
    padding: 16px;
  }

  .dialog-heading h2 {
    font-size: 20px;
  }

  .dialog-content {
    padding: 18px 16px 16px;
  }
}
</style>
