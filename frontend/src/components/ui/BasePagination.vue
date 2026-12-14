<script setup lang="ts">
import { computed } from 'vue'
import { ChevronLeft, ChevronRight } from '@lucide/vue'

import BaseButton from './BaseButton.vue'
import { ITEMS_PER_PAGE } from '@/constants/pagination'

const props = withDefaults(defineProps<{
  mode?: 'pages' | 'load-more'
  currentPage?: number
  lastPage?: number
  total?: number
  perPage?: number
  visibleCount?: number
  itemLabel?: string
  showInfo?: boolean
  label?: string
  busy?: boolean
  buttonClass?: string
  buttonSize?: 'default' | 'sm'
}>(), {
  mode: 'pages',
  currentPage: 1,
  lastPage: 1,
  perPage: ITEMS_PER_PAGE,
  itemLabel: 'items',
  showInfo: true,
  label: 'Pagination',
  buttonSize: 'sm',
})

const emit = defineEmits<{ page: [number]; more: [] }>()

const activePage = computed(() => Math.min(
  Math.max(1, props.currentPage),
  Math.max(1, props.lastPage),
))

const range = computed(() => {
  if (props.visibleCount === 0) return '0'
  if (!props.total) return '0–0'
  const offset = (activePage.value - 1) * props.perPage
  const end = Math.min(offset + (props.visibleCount ?? props.perPage), props.total)
  return `${offset + 1}–${end}`
})

const pages = computed(() => {
  const totalPages = Math.max(1, props.lastPage)
  const current = activePage.value
  let start = Math.max(1, current - 2)
  let end = start + 4
  if (end > totalPages) {
    end = totalPages
    start = Math.max(1, end - 4)
  }
  return Array.from({ length: end - start + 1 }, (_, index) => start + index)
})

const goToPage = (page: number) => {
  if (page >= 1 && page <= props.lastPage && page !== props.currentPage && !props.busy) {
    emit('page', page)
  }
}
</script>

<template>
  <nav
    class="base-pagination"
    :class="{
      'base-pagination--pages': mode === 'pages',
      'pagination': mode === 'pages' && total !== undefined,
      'pagination--without-info': mode === 'pages' && total !== undefined && !showInfo,
    }"
    :aria-label="label"
  >
    <template v-if="mode === 'load-more'">
      <slot />
      <BaseButton
        :size="buttonSize"
        variant="outline"
        :class="buttonClass"
        :disabled="busy"
        @click="emit('more')"
      >
        <slot name="more">Load more</slot>
      </BaseButton>
    </template>

    <template v-else-if="total !== undefined">
<<<<<<< HEAD
      <p class="pagination-info">
        Showing {{ range }} of {{ total }} {{ itemLabel }}
=======
      <p v-if="showInfo" class="pagination-info">
        Showing {{ itemRange.start }}–{{ itemRange.end }} of {{ total }} {{ itemLabel }}
>>>>>>> origin/develop
      </p>

      <div class="pagination-buttons">
        <BaseButton
          variant="outline"
          size="sm"
          :disabled="busy || currentPage <= 1"
          aria-label="Previous page"
          @click="goToPage(currentPage - 1)"
        >
          <ChevronLeft :size="15" />
          <span class="sr-only">Previous</span>
        </BaseButton>

        <BaseButton
          v-for="page in pages"
          :key="page"
          variant="outline"
          size="sm"
          :class="{ 'pagination-button-active': currentPage === page }"
          :aria-current="currentPage === page ? 'page' : undefined"
          :disabled="busy"
          @click="goToPage(page)"
        >
          {{ page }}
        </BaseButton>

        <BaseButton
          variant="outline"
          size="sm"
          :disabled="busy || currentPage >= lastPage"
          aria-label="Next page"
          @click="goToPage(currentPage + 1)"
        >
          <ChevronRight :size="15" />
          <span class="sr-only">Next</span>
        </BaseButton>
      </div>
    </template>

    <template v-else>
      <BaseButton
        :size="buttonSize"
        variant="outline"
        :class="buttonClass"
        :disabled="busy || currentPage <= 1"
        aria-label="Previous page"
        @click="goToPage(currentPage - 1)"
      >
        <slot name="previous">Previous</slot>
      </BaseButton>
      <slot />
      <BaseButton
        :size="buttonSize"
        variant="outline"
        :class="buttonClass"
        :disabled="busy || currentPage >= lastPage"
        aria-label="Next page"
        @click="goToPage(currentPage + 1)"
      >
        <slot name="next">Next</slot>
      </BaseButton>
    </template>
  </nav>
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

.pagination--without-info {
  justify-content: flex-end;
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
