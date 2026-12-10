<script setup lang="ts">
import { computed } from 'vue'

import {
  ChevronLeft,
  ChevronRight,
} from '@lucide/vue'

import BaseButton from '@/components/ui/BaseButton.vue'
import { ITEMS_PER_PAGE } from '@/constants/pagination'

const props = withDefaults(
  defineProps<{
    currentPage: number
    lastPage: number
    total: number
    perPage?: number
    itemLabel?: string
  }>(),
  {
    perPage: ITEMS_PER_PAGE,
    itemLabel: 'items',
  }
)

const emit = defineEmits<{
  page: [page: number]
}>()

const visiblePageCount = 5

const pages = computed(() => {
  const totalPages = Math.max(1, props.lastPage)
  const current = Math.min(Math.max(1, props.currentPage), totalPages)

  let startPage = Math.max(
    1,
    current - Math.floor(visiblePageCount / 2)
  )

  let endPage = startPage + visiblePageCount - 1

  if (endPage > totalPages) {
    endPage = totalPages
    startPage = Math.max(1, endPage - visiblePageCount + 1)
  }

  return Array.from(
    { length: endPage - startPage + 1 },
    (_, index) => startPage + index
  )
})

const firstVisible = computed(() =>
  props.total === 0
    ? 0
    : (props.currentPage - 1) * props.perPage + 1
)

const lastVisible = computed(() =>
  Math.min(props.currentPage * props.perPage, props.total)
)

const goToPrevious = () => {
  if (props.currentPage > 1) {
    emit('page', props.currentPage - 1)
  }
}

const goToNext = () => {
  if (props.currentPage < props.lastPage) {
    emit('page', props.currentPage + 1)
  }
}
</script>

<template>
  <div class="pagination">
    <p class="pagination-info">
      Showing {{ currentPage }}–{{ lastPage }} of {{ total }} {{ itemLabel }}
    </p>

    <div class="pagination-buttons">
      <BaseButton
        variant="outline"
        size="sm"
        :disabled="currentPage <= 1"
        @click="goToPrevious"
      >
        <ChevronLeft :size="15" />
      </BaseButton>

      <BaseButton
        v-for="page in pages"
        :key="page"
        variant="outline"
        size="sm"
        :class="{ 'pagination-button-active': currentPage === page }"
        :aria-current="currentPage === page ? 'page' : undefined"
        @click="emit('page', page)"
      >
        {{ page }}
      </BaseButton>

      <BaseButton
        variant="outline"
        size="sm"
        :disabled="currentPage >= lastPage"
        @click="goToNext"
      >
        <ChevronRight :size="15" />
      </BaseButton>
    </div>
  </div>
</template>

<style scoped>
.pagination {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-top: 20px;
  padding-top: 16px;
  border-top: 1px solid #f0edf6;
}

.pagination-info {
  margin: 0;
  color: #8a849b;
  font-size: 12px;
}

.pagination-buttons {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 7px;
}

.pagination-buttons :deep(.base-button) {
  min-width: 34px;
  height: 34px;
  padding: 0 10px;
  border-radius: 8px;
  font-size: 12px;
  font-weight: 600;
}

.pagination-buttons :deep(.pagination-button-active) {
  border-color: #8233f4;
  background: #8233f4;
  color: #ffffff;
}

.pagination-buttons :deep(.pagination-button-active:hover) {
  border-color: #7138e5;
  background: #7138e5;
  color: #ffffff;
}

@media (max-width: 640px) {
  .pagination {
    align-items: flex-start;
    flex-direction: column;
  }
}
</style>
