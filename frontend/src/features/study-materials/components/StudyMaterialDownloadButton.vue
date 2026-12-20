<script setup lang="ts">
import { Download, LoaderCircle } from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'

defineProps<{
  materialTitle: string
  downloading?: boolean
  disabled?: boolean
  disabledReason?: string
}>()

const emit = defineEmits<{
  click: [event: MouseEvent]
}>()
</script>

<template>
  <BaseButton
    size="sm"
    variant="ghost"
    :title="disabled ? (disabledReason ?? 'Download unavailable') : downloading ? 'Downloading material' : 'Download material'"
    :aria-label="disabled ? `${materialTitle} download unavailable` : downloading ? `Downloading ${materialTitle}` : `Download ${materialTitle}`"
    :aria-busy="downloading"
    :disabled="disabled || downloading"
    @click="emit('click', $event)"
  >
    <LoaderCircle v-if="downloading" class="download-spinner" :size="15" aria-hidden="true" />
    <Download v-else :size="15" aria-hidden="true" />
    {{ downloading ? 'Downloading...' : 'Download' }}
  </BaseButton>
</template>

<style scoped>
.download-spinner {
  animation: download-spin 0.9s linear infinite;
}

@keyframes download-spin {
  to {
    transform: rotate(360deg);
  }
}
</style>
