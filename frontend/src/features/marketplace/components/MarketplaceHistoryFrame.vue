<script setup lang="ts">
import { ClipboardList, LucideInbox, Search } from "@lucide/vue";
import PageHero from "@/components/layout/PageHero.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import BaseEmptyState from "@/components/ui/BaseEmptyState.vue";
import BasePagination from "@/components/ui/BasePagination.vue";
import { historyStatusFilterLabels, type HistoryStatusFilter } from "../utils/marketplaceTransactionMessages";

const props = defineProps<{
  title: string;
  description: string;
  compact?: boolean;
  entry: "request" | "offer";
  count: number;
  visibleCount: number;
  scoped?: boolean;
  currentPage: number;
  lastPage: number;
  perPage: number;
  loading: boolean;
  busy: boolean;
  failed: boolean;
  emptyDescription: string;
}>();

const search = defineModel<string>("search", { required: true });
const status = defineModel<HistoryStatusFilter | "">("status", { required: true });
const emit = defineEmits<{ retry: []; page: [number]; clearScope: [] }>();

function clearFilters() {
  search.value = "";
  status.value = "";
  emit("clearScope");
}
</script>

<template>
  <section class="marketplace-history" :class="{ 'marketplace-history--compact': compact }" aria-labelledby="marketplace-history-title">
    <header v-if="compact" class="history-heading">
      <div>
        <h2 id="marketplace-history-title">{{ title }}</h2>
        <p v-if="description">{{ description }}</p>
      </div>
      <slot name="navigation" />
    </header>
    <template v-else>
      <PageHero :title="title" title-id="marketplace-history-title" :description="description" :icon="LucideInbox" />
      <slot name="navigation" />
    </template>

    <BaseCard as="section" padded class="history-panel" aria-label="Filter and browse transactions">
      <div class="history-toolbar-row">
        <label class="history-search">
          <Search :size="17" aria-hidden="true" />
          <input
            v-model="search"
            type="search"
            maxlength="255"
            :aria-label="'Search ' + entry + 's'"
            :placeholder="'Search ' + entry + 's…'"
          />
        </label>
        <div class="history-toolbar-actions">
          <div v-if="$slots.filters" class="history-item-filter"><slot name="filters" /></div>
          <select v-model="status" aria-label="Status">
            <option value="">All statuses</option>
            <option v-for="(label, value) in historyStatusFilterLabels" :key="value" :value="value">{{ label }}</option>
          </select>
          <BaseButton v-if="status || search.trim() || scoped" variant="outline" size="sm" @click="clearFilters">
            Clear filters
          </BaseButton>
        </div>
      </div>
      <div class="history-summary" aria-live="polite">
        {{ count }} {{ entry }}{{ count === 1 ? "" : "s" }}
      </div>
      <BaseEmptyState v-if="loading" role="status" :title="'Loading ' + entry + 's…'" description="">
        <template #icon><ClipboardList :size="30" /></template>
      </BaseEmptyState>
      <BaseEmptyState v-else-if="failed" role="alert" :title="'Could not load ' + entry + 's'" description="Check your connection or try again.">
        <template #icon><ClipboardList :size="30" /></template>
        <template #action><BaseButton size="sm" @click="emit('retry')">Try again</BaseButton></template>
      </BaseEmptyState>
      <BaseEmptyState
        v-else-if="!count"
        :title="status || search.trim() ? 'No matching ' + entry + 's' : 'No ' + entry + 's yet'"
        :description="status || search.trim() ? 'Try a different search or status.' : props.emptyDescription"
      >
        <template #icon><ClipboardList :size="30" /></template>
        <template v-if="!status && !search.trim() && $slots.emptyAction" #action><slot name="emptyAction" /></template>
      </BaseEmptyState>
      <div v-else class="history-scroll" tabindex="0" role="region" :aria-label="title + ' table'">
        <slot />
      </div>

      <BasePagination
        v-if="!loading && !failed && count > 0"
        class="history-pagination"
        :label="title + ' pagination'"
        :current-page="currentPage"
        :last-page="lastPage"
        :per-page="perPage"
        :visible-count="visibleCount"
        :total="count"
        :item-label="entry + 's'"
        :busy="busy"
        @page="emit('page', $event)"
      />
    </BaseCard>
  </section>
</template>

<style>
.marketplace-history {
  display: grid;
  gap: 20px;
  width: 100%;
  max-width: 1400px;
  min-width: 0;
  margin-inline: auto;
}

.marketplace-history.marketplace-history--compact { gap: 10px; }

.history-heading {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 16px;
}

.history-heading p {
  margin: 3px 0 0;
  color: var(--muted);
  font-size: 13px;
}

.marketplace-history .history-panel {
  display: grid;
  gap: 12px;
}

.history-toolbar-row {
  display: grid;
  grid-template-columns: minmax(180px, 330px) minmax(0, 1fr);
  align-items: center;
  gap: 12px;
}

.history-toolbar-actions {
  display: flex;
  flex: 0 1 auto;
  flex-wrap: nowrap;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  min-width: 0;
  max-width: 100%;
  justify-self: end;
}
.history-item-filter { flex: 0 1 220px; min-width: 0; }

.marketplace-history .history-search,
.marketplace-history .history-panel select {
  min-height: 36px;
  border: 1px solid #dcd8ef;
  border-radius: 8px;
  background: #fff;
  color: #172244;
  font: inherit;
  font-size: 12px;
}

.marketplace-history .history-search {
  display: flex;
  align-items: center;
  gap: 8px;
  width: 100%;
  min-width: 0;
  max-width: 330px;
  flex: 1 1 240px;
  padding: 0 11px;
}

.marketplace-history .history-search svg {
  flex: none;
  color: #85809a;
}

.marketplace-history .history-search input {
  width: 100%;
  min-width: 0;
  padding: 0;
  border: 0;
  outline: none;
  background: transparent;
  color: inherit;
  font: inherit;
}

.history-item-filter select {
  min-width: 125px;
  min-height: 36px;
  border: 1px solid #dcd8ef;
  border-radius: 8px;
  font-size: 12px;
}

.marketplace-history .history-panel select {
  width: auto;
  min-width: 140px;
  padding: 6px 9px;
  font-weight: 600;
}

.history-summary {
  display: flex;
  justify-content: flex-end;
  margin: 10px 0 18px;
  color: var(--muted);
  font-size: 12px;
  font-weight: 650;
  text-align: right;
}

.marketplace-history .history-search:focus-within,
.marketplace-history .history-panel select:focus-visible,
.marketplace-history .history-scroll:focus-visible {
  outline: 2px solid #6c2dea;
  outline-offset: 2px;
}

.marketplace-history .history-scroll {
  max-width: 100%;
  overflow-x: auto;
  border: 1px solid #e8e7f0;
  border-radius: 15px;
  background: #fff;
  box-shadow: 0 4px 15px rgb(16 17 50 / 4%);
}

.marketplace-history .history-actions {
  display: flex;
  justify-content: left;
  max-width: 100%;
  min-width: 0;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  white-space: normal;
}

.marketplace-history .history-scroll :deep(td.actions-column) {
  min-width: 0;
  overflow-wrap: anywhere;
}

.marketplace-history .history-actions > :deep(.base-button) {
  max-width: 100%;
  white-space: normal;
}

.marketplace-history .action-hint {
  display: block;
  margin: 6px 0 0;
  color: #625b7c;
  font-size: 12px;
}

.marketplace-history .history-pagination {
  width: 100%;
}

@media (max-width: 900px) {
  .marketplace-history {
    gap: 16px;
  }

  .history-toolbar-row {
    grid-template-columns: minmax(0, 1fr);
  }

  .marketplace-history .history-search {
    width: 100%;
    max-width: none;
  }

  .history-toolbar-actions {
    width: 100%;
    justify-content: flex-end;
    flex-wrap: wrap;
    justify-self: stretch;
  }

  .history-item-filter {
    flex: 0 1 220px;
  }
}
</style>
