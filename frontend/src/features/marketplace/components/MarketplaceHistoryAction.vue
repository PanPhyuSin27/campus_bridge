<script setup lang="ts">
import BaseButton from "@/components/ui/BaseButton.vue";

withDefaults(defineProps<{
  variant?: "outline" | "primary" | "danger" | "green" | "warning";
  view?: boolean;
}>(), { variant: "outline" });
</script>

<template>
  <BaseButton
    :variant="variant === 'warning' ? 'outline' : variant"
    size="sm"
    class="history-action"
    :class="{ 'history-action--warning': variant === 'warning', 'history-action--view': view }"
  >
    <slot />
  </BaseButton>
</template>

<style scoped>
.history-action {
  min-height: 34px;
  padding: 7px 11px;
  border: 1px solid transparent;
  border-radius: 9px;
  font-size: 12px;
  font-weight: 750;
}

.history-action.base-button--outline {
  border-color: #d7c7ff;
  background: #faf8ff;
}

.history-action--view {
  inline-size: 118px;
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
