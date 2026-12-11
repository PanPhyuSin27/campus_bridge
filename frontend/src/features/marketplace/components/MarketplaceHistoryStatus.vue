<script setup lang="ts">
import { historyStatusLabels, type HistoryStatus } from "../utils/marketplaceTransactionMessages";

defineProps<{ status: HistoryStatus }>();
</script>

<template>
  <span class="history-status status-badge" :data-status="status">
    {{ historyStatusLabels[status] }}
  </span>
</template>

<style scoped>
.history-status {
  display: inline-flex;
  padding: 6px 10px;
  border: 1px solid #dfe1e7;
  border-radius: 20px;
  background: #f9fafb;
  color: #4b5563;
  font-size: 12px;
  font-weight: 750;
}

.history-status[data-status="pending"],
.history-status[data-status="waiting"] {
  border-color: #fde2a3;
  background: #fff8e8;
  color: #854d0e;
}

.history-status[data-status="accepted"],
.history-status[data-status="completed"] {
  border-color: #bbf7d0;
  background: #f0fdf4;
  color: #166534;
}

.history-status[data-status="rejected"] {
  border-color: #fecaca;
  background: #fef2f2;
  color: #b91c1c;
}
</style>
