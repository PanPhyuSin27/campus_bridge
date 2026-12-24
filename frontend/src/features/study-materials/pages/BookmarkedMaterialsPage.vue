<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { Bookmark, Inbox, Search, X } from '@lucide/vue'
import { RouterLink } from 'vue-router'
import { useToast } from '@/composables/useToast'
import { useInitialLoadingOverlay } from '@/composables/loadingOverlay'
import PageHero from '@/components/layout/PageHero.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import ClearFiltersButton from '@/components/ui/ClearFiltersButton.vue'
import { ITEMS_PER_PAGE } from '@/constants/pagination'
import BookmarkedMaterialCard from '../components/BookmarkedMaterialCard.vue'
import StudyMaterialPreviewDialog from '../components/StudyMaterialPreviewDialog.vue'
import type { BookmarkedStudyMaterial } from '../interfaces/bookmarkedMaterial.interface'
import { useBookmarkedStudyMaterials } from '../queries/useBookmarkedStudyMaterials'
import { useRemoveStudyMaterialBookmark } from '../mutations/useRemoveStudyMaterialBookmark'
import { downloadStudyMaterial } from '../api/studyMaterial.api'
import { useSubjectOfferings } from '../../peer-learning/queries/useSubjectOfferings'
import { useDebouncedSearch } from '../utils/useDebouncedSearch'

const { searchInput, searchTerm, clearSearch } = useDebouncedSearch()
const materialType = ref<'official' | 'custom' | ''>('')
const academicYearId = ref<number | null>(null)
const yearLevelId = ref<number | null>(null)
const currentPage = ref(1)
const notice = ref('')
const downloadingMaterialIds = ref(new Set<number>())
const selectedMaterial = ref<BookmarkedStudyMaterial | null>(null)
const detailsDialog = ref<HTMLDialogElement | null>(null)
const previewDialog = ref<InstanceType<typeof StudyMaterialPreviewDialog> | null>(null)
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
  data: bookmarkPage,
  isPending: isBookmarksPending,
  isLoading: isBookmarksLoading,
} =
  useBookmarkedStudyMaterials(filters)
useInitialLoadingOverlay(isBookmarksLoading)
const { mutate: removeBookmarkMutation } = useRemoveStudyMaterialBookmark()
const toast = useToast()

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

watch(() => bookmarkPage.value?.meta.last_page, (pages) => {
  if (pages && currentPage.value > pages) currentPage.value = pages
})

function clearFilters(): void {
  clearSearch()
  materialType.value = ''
  academicYearId.value = null
  yearLevelId.value = null
}

async function showDetails(material: BookmarkedStudyMaterial): Promise<void> {
  selectedMaterial.value = material
  await nextTick()
  if (detailsDialog.value && !detailsDialog.value.open) detailsDialog.value.showModal()
}

function closeDetails(): void {
  detailsDialog.value?.close()
}

function openPreview(material: BookmarkedStudyMaterial): void {
  if (material.deleted_at) return
  void previewDialog.value?.open(material)
}

function removeBookmark(material: BookmarkedStudyMaterial): void {
  removeBookmarkMutation(material.id, {
    onSuccess: () => {
      toast.success('Material removed from bookmarks.')
    },
    onError: () => toast.error('Material could not be removed from bookmarks.'),
  })
}

async function downloadMaterial(material: BookmarkedStudyMaterial): Promise<void> {
  if (material.deleted_at) return
  if (downloadingMaterialIds.value.has(material.id)) return

  downloadingMaterialIds.value.add(material.id)
  try {
    const blob = await downloadStudyMaterial(material.id)
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    link.download = material.original_filename
    link.click()
    URL.revokeObjectURL(url)
  } catch {
    notice.value = 'Material could not be downloaded. Please try again.'
  } finally {
    downloadingMaterialIds.value.delete(material.id)
  }
}

function formatDate(value: string | null | undefined): string {
  if (!value) return 'Date unavailable'
  return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' }).format(new Date(value));
}

function formatFileSize(size: number): string {
  if (size < 1024 * 1024) return `${Math.max(1, Math.round(size / 1024))} KB`
  return `${(size / (1024 * 1024)).toFixed(1)} MB`
}
</script>

<template>
  <section class="bookmarked-page" aria-labelledby="bookmarked-title">
    <PageHero
      title="Favorite Materials"
      title-id="bookmarked-title"
      description="Keep useful class notes and resources close at hand."
      :icon="Bookmark"
    />


    <BaseCard as="section" padded class="bookmarks-panel" aria-label="Browse bookmarked study materials">
      <div class="bookmarks-toolbar">
        <label class="search-field">
          <Search :size="17" aria-hidden="true" />
          <span class="sr-only">Search bookmarked materials</span>
          <input v-model="searchInput" type="search" placeholder="Search titles or filenames..." />
        </label>
        <div class="bookmarks-toolbar-actions">
          <div class="material-filters" aria-label="Filter bookmarked materials">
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
          <RouterLink :to="{ name: 'study-materials' }" custom v-slot="{ navigate }">
            <BaseButton @click="navigate">Browse Materials</BaseButton>
          </RouterLink>
        </div>
      </div>

      <div v-if="bookmarkPage" class="bookmarks-summary" aria-live="polite">
        {{ bookmarkPage.meta.total }}
        {{ bookmarkPage.meta.total === 1 ? 'bookmark' : 'bookmarks' }}
      </div>

      <p v-if="notice" class="action-notice" role="status">{{ notice }}</p>

      <BaseEmptyState
        v-if="!isBookmarksLoading && !bookmarkPage?.data.length"
        :title="hasActiveFilters ? 'No matching bookmarks' : 'No bookmarked materials yet'"
        :description="hasActiveFilters
          ? 'Try different filters or clear them to see all your bookmarks.'
          : 'Bookmark an active resource from Browse Materials to save it here.'"
      >
        <template #icon><Inbox :size="38" /></template>
        <template #action>
          <RouterLink :to="{ name: 'study-materials' }" custom v-slot="{ navigate }">
            <BaseButton @click="navigate">Browse Materials</BaseButton>
          </RouterLink>
        </template>
      </BaseEmptyState>

      <div v-else-if="!isBookmarksLoading" class="bookmarks-grid">
        <BookmarkedMaterialCard
          v-for="material in bookmarkPage?.data ?? []"
          :key="material.id"
          :material="material"
          :downloading="downloadingMaterialIds.has(material.id)"
          @view="showDetails"
          @preview="openPreview"
          @remove-bookmark="removeBookmark"
          @download="downloadMaterial"
        />
      </div>
      <BasePagination
        v-if="!isBookmarksLoading && (bookmarkPage?.meta.total ?? 0) > ITEMS_PER_PAGE"
        label="Bookmarked materials pagination"
        :current-page="currentPage"
        :last-page="bookmarkPage?.meta.last_page ?? 1"
        :total="bookmarkPage?.meta.total ?? 0"
        :per-page="ITEMS_PER_PAGE"
        item-label="bookmarks"
        :busy="isBookmarksPending"
        @page="currentPage = $event"
      />
    </BaseCard>

    <dialog
      ref="detailsDialog"
      class="details-dialog"
      aria-labelledby="bookmark-details-title"
      @cancel.prevent
    >
      <section v-if="selectedMaterial" class="details-shell">
        <header class="details-heading">
          <div>
            <p class="eyebrow">BOOKMARKED RESOURCE</p>
            <h2 id="bookmark-details-title">{{ selectedMaterial.title }}</h2>
          </div>
          <BaseButton
            type="button"
            size="sm"
            variant="ghost"
            aria-label="Close details"
            @click="closeDetails"
          >
            <X :size="19" aria-hidden="true" />
          </BaseButton>
        </header>
        <div class="details-content">
          <p class="details-description">
            {{ selectedMaterial.description || 'No description provided.' }}
          </p>
          <dl class="details-list">
            <div>
              <dt>Subject</dt>
              <dd>
                {{ selectedMaterial.subject_offering?.subject.subject_name
                  || (selectedMaterial.subject_offering_id ? `Offering #${selectedMaterial.subject_offering_id}` : 'Custom Material') }}
              </dd>
            </div>
            <div><dt>Shared by &nbsp;</dt><dd>{{ selectedMaterial.uploader?.name || 'Campus learner' }}</dd></div>
            <div><dt>Filename</dt><dd>{{ selectedMaterial.original_filename }}</dd></div>
            <div><dt>File type</dt><dd>{{ selectedMaterial.file_type.toUpperCase() }}</dd></div>
            <div><dt>File size</dt><dd>{{ formatFileSize(selectedMaterial.file_size) }}</dd></div>
            <div><dt>Bookmarked</dt><dd>{{ formatDate(selectedMaterial.bookmarked_at ?? null) }}</dd></div>
          </dl>
        </div>
      </section>
    </dialog>
    <StudyMaterialPreviewDialog ref="previewDialog" />
  </section>
</template>

<style scoped>
.bookmarked-page {
  display: grid;
  gap: 17px;
  color: var(--text);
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

.bookmarks-panel {
  display: grid;
  gap: 20px;
}

.bookmarks-toolbar {
  display: flex;
  width: 100%;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.bookmarks-summary {
  display: flex;
  width: 100%;
  justify-content: flex-end;
  margin: 0 0 6px;
  color: var(--muted);
  font-size: 12px;
  font-weight: 650;
  text-align: right;
}


.bookmarks-toolbar-actions {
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

.bookmarks-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  align-items: start;
  gap: 20px;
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

@media (max-width: 1000px) {
  .bookmarks-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .search-field {
    max-width: none;
  }

  .bookmarks-toolbar-actions {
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
  .bookmarks-grid {
    grid-template-columns: minmax(0, 1fr);
  }

  .bookmarks-toolbar-actions {
    display: grid;
    grid-template-columns: 1fr;
  }

  .material-filters {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .bookmarks-toolbar-actions > :deep(button) {
    width: 100%;
    grid-column: 1 / -1;
  }
}
</style>
