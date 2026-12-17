<script setup lang="ts">
import "../styles/listingGrid.css";
import { computed, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { BookOpenIcon, LucideShoppingCart, Plus, Search, Store } from "@lucide/vue";
import PageHero from "@/components/layout/PageHero.vue";
import BaseModal from "@/components/ui/BaseModal.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import BaseEmptyState from "@/components/ui/BaseEmptyState.vue";
import BasePagination from "@/components/ui/BasePagination.vue";
import { MARKETPLACE_ITEMS_PER_PAGE } from "@/constants/pagination";
import { useInitialLoadingOverlay } from "@/composables/loadingOverlay";

import ListingCard from "../components/ListingCard.vue";
import ListingDetailsModal from "../components/ListingDetailsModal.vue";
import CreateListingView from "./CreateListingView.vue";
import type { MarketplaceListing } from "../types/marketplace";
import {
  useMarketplaceCategories,
  useMarketplaceListings,
} from "../composables/useMarketplace";

const searchQuery = ref("");
const route = useRoute();
const router = useRouter();
const selectedCategory = ref("");
const selectedType = ref("");
const page = ref(1);

const hasActiveFilters = computed(() =>
  Boolean(
    searchQuery.value.trim() ||
      selectedCategory.value ||
      selectedType.value,
  ),
);

const isCreateModalOpen = ref(false);
const isDetailsModalOpen = ref(false);
const selectedListing = ref<MarketplaceListing | null>(null);

watch(
  () => route.query.create,
  (value) => {
    if (value === "1") isCreateModalOpen.value = true;
  },
  { immediate: true },
);

const listingFilters = computed(() => ({
  page: page.value,
  search: searchQuery.value.trim(),
  category_id: selectedCategory.value || undefined,
  listing_type: selectedType.value || undefined,
}));

watch([searchQuery, selectedCategory, selectedType], () => {
  page.value = 1;
});

const {
  data,
  isLoading,
  isFetching,
  isError,
  error,
  refetch,
} = useMarketplaceListings(listingFilters);
useInitialLoadingOverlay(isLoading);

const { data: categoryResponse } = useMarketplaceCategories();

const listings = computed(() => data.value?.data ?? []);
const totalListings = computed(() => data.value?.meta.total ?? listings.value.length);
const currentPage = computed(() => data.value?.meta.current_page ?? page.value);
const lastPage = computed(() => data.value?.meta.last_page ?? 1);
const categories = computed(() => categoryResponse.value?.data ?? []);

watch(() => data.value?.meta.last_page, (last) => {
  if (typeof last === "number" && page.value > last) page.value = last;
});

const errorMessage = computed(() =>
  error.value instanceof Error
    ? error.value.message
    : "Something went wrong while loading marketplace listings.",
);

function clearFilters() {
  searchQuery.value = "";
  selectedCategory.value = "";
  selectedType.value = "";
}

function openListingDetails(listing: MarketplaceListing) {
  selectedListing.value = listing;
  isDetailsModalOpen.value = true;
}

function closeCreateModal() {
  isCreateModalOpen.value = false;

  if (route.query.create === "1") {
    const query = { ...route.query };
    delete query.create;
    void router.replace({ name: "marketplace", query });
  }
}
</script>

<template>
  <main class="marketplace-page">
    <PageHero
      title="Explore Marketplace"
      title-id="marketplace-title"
      description="Buy, donate, or post a wanted listing with your campus community."
      :icon="LucideShoppingCart"
    />

    <BaseCard
      as="section"
      padded
      class="marketplace-panel"
      aria-label="Browse marketplace listings"
    >
      <div
        class="marketplace-toolbar"
        role="search"
        aria-label="Filter marketplace listings"
      >

        <label class="search-wrapper">
          <Search class="search-icon" :size="17" aria-hidden="true" />
          <span class="sr-only">Search marketplace listings</span>
          <input
            v-model="searchQuery"
            type="search"
            placeholder="Search items..."
          />
        </label>

        <div class="marketplace-toolbar-actions">
          <div class="filter-controls">
            <label>
              <span class="sr-only">Listing category</span>
              <select v-model="selectedCategory">
                <option value="">All Categories</option>
                <option
                  v-for="category in categories"
                  :key="category.id"
                  :value="String(category.id)"
                >
                  {{ category.name }}
                </option>
              </select>
            </label>

            <label>
              <span class="sr-only">Listing type</span>
              <select v-model="selectedType">
                <option value="">All Types</option>
                <option value="sale">For Sale</option>
                <option value="donation">Donation</option>
                <option value="wanted">Wanted</option>
              </select>
            </label>

            <BaseButton
              v-if="hasActiveFilters"
              type="button"
              variant="outline"
              size="sm"
              @click="clearFilters"
            >
              Clear Filters
            </BaseButton>
          </div>

          <BaseButton
            type="button"
            @click="isCreateModalOpen = true"
          >
            <Plus :size="17" aria-hidden="true" />
            Create Item
          </BaseButton>
        </div>
      </div>

      <div v-if="data" class="marketplace-summary" aria-live="polite">
        {{ totalListings }} {{ totalListings === 1 ? "listing" : "listings" }}
      </div>

      <BaseEmptyState
        v-if="isError"
        title="Unable to load listings"
        :description="errorMessage"
      >
        <template #icon>
          <Store :size="30" aria-hidden="true" />
        </template>
        <template #action>
          <BaseButton
            type="button"
            size="sm"
            @click="refetch()"
          >
            Try Again
          </BaseButton>
        </template>
      </BaseEmptyState>

      <BaseEmptyState
        v-else-if="!isLoading && listings.length === 0"
        title="No listings found"
        :description="
          hasActiveFilters
            ? 'Try changing your search or filters.'
            : 'There are no marketplace listings available yet.'
        "
      >
        <template #icon>
          <Store :size="30" aria-hidden="true" />
        </template>
        <template v-if="hasActiveFilters" #action>
          <BaseButton
            type="button"
            variant="outline"
            size="sm"
            @click="clearFilters"
          >
            Clear Filters
          </BaseButton>
        </template>
      </BaseEmptyState>

      <div v-else-if="!isLoading" class="listing-grid marketplace-card-grid">
        <ListingCard
          v-for="listing in listings"
          :key="listing.id"
          :listing="listing"
          @view-details="openListingDetails"
        />
      </div>

      <BasePagination
        v-if="!isLoading && !isError && totalListings > 0"
        class="marketplace-pagination"
        label="Marketplace listings pagination"
        :current-page="currentPage"
        :last-page="lastPage"
        :per-page="MARKETPLACE_ITEMS_PER_PAGE"
        :total="totalListings"
        item-label="listings"
        :busy="isFetching"
        @page="page = $event"
      />
    </BaseCard>

    <BaseModal
      v-model="isCreateModalOpen"
      eyebrow="Explore Marketplace"
      title="Create marketplace listing"
      subtitle="Share an item with your campus community."
    >
      <CreateListingView
        embedded
        @close="closeCreateModal"
        @created="closeCreateModal"
      />
    </BaseModal>

    <ListingDetailsModal
      v-model="isDetailsModalOpen"
      :listing="selectedListing"
    />
  </main>
</template>

<style scoped>
.marketplace-page {
  display: grid;
  width: 100%;
  max-width: 1400px;
  gap: 18px;
  margin: 0 auto;
}

.marketplace-panel {
  display: grid;
  gap: 14px;
}

.marketplace-panel.base-card--padded {
  padding: 16px;
  border-color: #e7e5ed;
  border-radius: 12px;
  box-shadow: 0 1px 4px rgb(25 20 45 / 5%);
}

.result-summary {
  display: inline-flex;
  align-items: baseline;
  gap: 5px;
  color: var(--muted);
  font-size: 13px;
  white-space: nowrap;
}

.result-summary strong {
  color: var(--text);
  font-size: 17px;
}

.marketplace-toolbar {
  display: flex;
  width: 100%;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.search-wrapper {
  position: relative;
  display: flex;
  width: min(330px, 100%);
  min-width: 180px;
  max-width: 330px;
  flex: 1 1 240px;
  min-height: 38px;
  align-items: center;
  gap: 8px;
  padding: 0 11px;
  border: 1px solid #e2dcf2;
  border-radius: 9px;
  background: #fff;
  color: var(--muted);
}

.search-wrapper:focus-within {
  border-color: var(--purple);
  box-shadow: 0 0 0 3px #7246db1c;
}

.search-icon {
  flex: none;
}

.search-wrapper input {
  width: 100%;
  min-width: 0;
  border: 0;
  outline: 0;
  background: transparent;
  color: var(--text);
  font: inherit;
  font-size: 12px;
}

.marketplace-summary {
  display: flex;
  justify-content: flex-end;
  margin: 10px 0 18px;
  color: var(--muted);
  font-size: 12px;
  font-weight: 650;
  text-align: right;
}

.filter-controls {
  display: flex;
  flex-wrap: nowrap;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
}

.marketplace-toolbar-actions {
  display: flex;
  min-width: 0;
  flex: 0 1 auto;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  margin-left: auto;
}

.filter-controls label {
  min-width: 125px;
}

.filter-controls select {
  width: 100%;
  min-height: 36px;
  padding: 6px 9px;
  border: 1px solid #dcd8ef;
  border-radius: 8px;
  background: #fff;
  color: var(--text);
  font: inherit;
  font-size: 12px;
}

.spinner {
  display: inline-block;
  width: 34px;
  height: 34px;
  border: 3px solid #e8e1f7;
  border-top-color: var(--purple);
  border-radius: 50%;
  animation: spin 0.8s linear infinite;
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}

:deep(.modal-container) {
  max-width: 820px;
}

@media (max-width: 1000px) {
  .marketplace-toolbar-actions {
    width: 100%;
    justify-content: flex-end;
    margin-left: 0;
  }

  .filter-controls {
    flex: 1 1 auto;
  }

  .filter-controls label {
    min-width: 0;
  }
}

@media (max-width: 480px) {
  .marketplace-panel {
    padding: 16px;
  }

  .marketplace-toolbar-actions {
    display: grid;
    grid-template-columns: 1fr;
    justify-items: end;
  }

  .filter-controls {
    display: grid;
    grid-template-columns: 1fr;
    width: 100%;
  }

  .marketplace-toolbar-actions > :deep(button) {
    width: auto;
  }
}
</style>
