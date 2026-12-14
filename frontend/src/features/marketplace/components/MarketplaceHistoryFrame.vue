<script setup lang="ts">
import { ClipboardList, Search } from "@lucide/vue";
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
      <PageHero :title="title" title-id="marketplace-history-title" :description="description" :icon="ClipboardList" />
      <slot name="navigation" />
    </template>

    <BaseCard as="section" padded class="history-toolbar" :class="{ 'history-toolbar--with-items': $slots.filters }" aria-label="Filter transactions">
      <span class="history-count">
        <ClipboardList :size="18" aria-hidden="true" />
        {{ count }} {{ entry }}{{ count === 1 ? "" : "s" }}
      </span>
      <div v-if="$slots.filters" class="history-item-filter"><slot name="filters" /></div>
      <label class="history-search">
        <Search :size="18" aria-hidden="true" />
        <input
          v-model="search"
          type="search"
          maxlength="255"
          :aria-label="'Search ' + entry + 's'"
          :placeholder="'Search ' + entry + 's…'"
        />
      </label>
      <select v-model="status" aria-label="Status">
        <option value="">All statuses</option>
        <option v-for="(label, value) in historyStatusFilterLabels" :key="value" :value="value">{{ label }}</option>
      </select>
      <BaseButton v-if="status || search.trim() || scoped" variant="outline" size="sm" @click="clearFilters">
        Clear filters
      </BaseButton>
    </BaseCard>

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

.marketplace-history .history-toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
}

.marketplace-history .history-count {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 9px 13px;
  border: 1px solid #e8e7f0;
  border-radius: 10px;
  background: #f6f6fd;
  color: #6427d4;
  font-size: 13px;
  font-weight: 650;
  white-space: nowrap;
}

.marketplace-history .history-toolbar--with-items { overflow: visible; }
.history-item-filter { flex: 0 1 260px; min-width: 0; }

.marketplace-history .history-search,
.marketplace-history .history-toolbar select {
  min-height: 38px;
  border: 1px solid #ded7f2;
  border-radius: 8px;
  background: #fff;
  color: #172244;
  font: inherit;
  font-size: 13px;
}

.marketplace-history .history-search {
  display: flex;
  align-items: center;
  gap: 8px;
  flex: 1 1 190px;
  min-width: 0;
  max-width: 360px;
  padding: 0 12px;
}

.marketplace-history .history-search svg {
  flex: none;
  color: #77718f;
}

.marketplace-history .history-search input {
  width: 100%;
  min-width: 0;
  border: 0;
  outline: none;
  background: transparent;
  color: inherit;
  font: inherit;
}

.marketplace-history .history-toolbar select {
  width: auto;
  margin-inline-start: auto;
  padding: 7px 12px;
  font-weight: 600;
}

.marketplace-history .history-search:focus-within,
.marketplace-history .history-toolbar select:focus-visible,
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
  justify-content: center;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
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

@media (max-width: 600px) {
  .marketplace-history {
    gap: 16px;
  }

  .marketplace-history .history-search {
    order: 1;
    flex-basis: 100%;
    max-width: none;
  }

  .history-item-filter { flex-basis: 100%; }
}
</style>
