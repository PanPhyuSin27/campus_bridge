<script setup lang="ts">
import BaseButton from "@/components/ui/BaseButton.vue";
import { FileText } from "@lucide/vue";

withDefaults(defineProps<{
  variant?: "outline" | "primary" | "danger" | "green" | "warning" | "ghost";
  view?: boolean;
  details?: boolean;
}>(), { variant: "outline" });
</script>

<template>
  <BaseButton
    :variant="variant === 'warning' ? 'outline' : view ? 'ghost' : variant"
    size="sm"
    class="history-action"
    :class="{ 'history-action--warning': variant === 'warning' }"
  >
    <FileText v-if="details" :size="15" aria-hidden="true" />
    <slot />
  </BaseButton>
</template>

<style scoped>
.history-action {
  flex-shrink: 0;
}

.history-action.base-button--outline {
  border-color: #d7c7ff;
  background: #faf8ff;
}

.history-action.base-button--danger {
  border-color: #ffc0c9;
}

.history-action--warning.base-button--outline {
  border-color: #f5d58b;
  background: #fffbeb;
  color: #854d0e;
}
</style>
