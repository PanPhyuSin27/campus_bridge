<script setup lang="ts">
import { RotateCcw } from '@lucide/vue'
import BaseButton from './BaseButton.vue'

defineProps<{
  disabled?: boolean
}>()

const emit = defineEmits<{
  clear: []
}>()
</script>

<template>
  <BaseButton
    variant="outline"
    size="sm"
    class="clear-filters-button"
    :disabled="disabled"
    @click="emit('clear')"
  >
    <RotateCcw :size="13" aria-hidden="true" />
    Clear
  </BaseButton>
</template>

<style scoped>
.clear-filters-button {
  width: 85px;
  min-width: 85px;
  height: 39px;
  min-height: 39px;
  align-self: center;
  padding: 0 8px;
  border-color: #dcd8ef;
  color: #6a43cc;
  font-size: 12px;
  justify-content: center;
  gap: 5px;
}

.clear-filters-button:hover:not(:disabled) {
  border-color: #966cf0;
  background: #faf8ff;
  filter: none;
}
</style>
