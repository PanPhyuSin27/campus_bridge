
<script setup lang="ts">
import { computed } from 'vue'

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
    itemLabel: 'students',
  }
)

const emit = defineEmits<{
  page: [page: number]
}>()

const pages = computed(() =>
  Array.from(
    { length: Math.max(1, props.lastPage) },
    (_, index) => index + 1
  )
)

const firstVisible = computed(() =>
  props.total === 0
    ? 0
    : (props.currentPage - 1) * props.perPage + 1
)

const lastVisible = computed(() =>
  Math.min(props.currentPage * props.perPage, props.total)
)
</script>

<template>
  <div class="pagination">
    <p class="pagination-info">
      Showing {{ firstVisible }} - {{ lastVisible }} 
    </p>

    <div class="pagination-buttons">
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
