<script lang="ts">
export interface HistoryRowAction {
  id: string;
  label: string;
  run: () => void;
  variant?: "outline" | "primary" | "danger" | "green" | "warning";
  view?: boolean;
  details?: boolean;
  disabled?: boolean;
  describedBy?: string;
}
</script>

<script setup lang="ts">
import MarketplaceHistoryAction from "./MarketplaceHistoryAction.vue";

defineProps<{ actions: HistoryRowAction[] }>();
</script>

<template>
  <div v-if="actions.length" class="history-actions">
    <MarketplaceHistoryAction
      v-for="action in actions"
      :key="action.id"
      :variant="action.variant"
      :view="action.view"
      :details="action.details"
      :disabled="action.disabled"
      :aria-describedby="action.describedBy"
      @click="action.run"
    >
      {{ action.label }}
    </MarketplaceHistoryAction>
  </div>
  <slot v-else />
</template>
