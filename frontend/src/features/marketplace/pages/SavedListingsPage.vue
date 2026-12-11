<script setup lang="ts">
import "../styles/listingGrid.css";
import { computed, ref, watch } from "vue";
import { Heart, Search } from "@lucide/vue";
import { RouterLink } from "vue-router";

import PageHero from "@/components/layout/PageHero.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import BaseEmptyState from "@/components/ui/BaseEmptyState.vue";
import BasePagination from "@/components/ui/BasePagination.vue";
import { authSession } from "@/modules/auth/authToken";
import { ITEMS_PER_PAGE } from "@/constants/pagination";
import ListingCard from "../components/ListingCard.vue";
import ListingDetailsModal from "../components/ListingDetailsModal.vue";
import { useSavedListings } from "../composables/useMarketplace";
import type { MarketplaceListing } from "../types/marketplace";

const selectedListing = ref<MarketplaceListing | null>(null);
const isDetailsModalOpen = ref(false);
const searchQuery = ref("");
const selectedCategory = ref("");
const selectedType = ref("");
const page = ref(1);

watch(authSession, () => {
  selectedListing.value = null;
  isDetailsModalOpen.value = false;
  searchQuery.value = "";
  selectedCategory.value = "";
  selectedType.value = "";
  page.value = 1;
}, { flush: "sync" });

const filters = computed(() => ({
  page: page.value,
  search: searchQuery.value.trim() || undefined,
  category_id: selectedCategory.value || undefined,
  listing_type: selectedType.value || undefined,
}));

watch([searchQuery, selectedCategory, selectedType], () => {
  page.value = 1;
});

const { data, isLoading, isFetching, isError, refetch } = useSavedListings(true, filters);

const savedListings = computed(() => data.value?.data ?? []);
const totalListings = computed(() => data.value?.meta.total ?? savedListings.value.length);
const currentPage = computed(() => data.value?.meta.current_page ?? page.value);
const lastPage = computed(() => data.value?.meta.last_page ?? 1);

watch(() => data.value?.meta.last_page, (last) => {
  if (typeof last === "number" && page.value > last) page.value = last;
});

const categories = computed(() => {
  const uniqueCategories = new Map<number, string>();

  for (const listing of savedListings.value) {
    if (listing.category) {
      uniqueCategories.set(listing.category.id, listing.category.name);
    }
  }

  return [...uniqueCategories].map(([id, name]) => ({ id, name }));
});

const hasActiveFilters = computed(() =>
  Boolean(searchQuery.value.trim() || selectedCategory.value || selectedType.value),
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
</script>

<template>
  <main class="saved-listings-page">
    <PageHero
      title="Wishlist"
      title-id="saved-listings-title"
      description="Marketplace listings you have saved for later."
      :icon="Heart"
    />

    <BaseCard as="section" padded class="wishlist-panel" aria-label="Browse saved listings">
      <div class="wishlist-toolbar" role="search" aria-label="Search and filter saved listings">
        <span class="saved-count">
          <strong>{{ savedListings.length }}</strong>
          {{ savedListings.length === 1 ? "saved item" : "saved items" }}
        </span>

        <label class="wishlist-search">
          <Search :size="17" aria-hidden="true" />
          <span class="sr-only">Search saved listings</span>
          <input v-model="searchQuery" type="search" placeholder="Search saved listings..." />
        </label>

        <div class="wishlist-toolbar-actions">
          <div class="wishlist-filters">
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

          <RouterLink :to="{ name: 'marketplace' }" custom v-slot="{ navigate }">
            <BaseButton @click="navigate">Browse Marketplace</BaseButton>
          </RouterLink>
        </div>
      </div>

      <BaseEmptyState
        v-if="isLoading"
        title="Loading wishlist..."
        description="Your saved marketplace listings will appear here."
      >
        <template #icon><Heart :size="34" /></template>
      </BaseEmptyState>

      <BaseEmptyState
        v-else-if="isError"
        title="Wishlist could not be loaded"
        description="Please try again in a moment."
      >
        <template #icon><Heart :size="34" /></template>
        <template #action>
          <BaseButton size="sm" @click="refetch()">Try Again</BaseButton>
        </template>
      </BaseEmptyState>

      <BaseEmptyState
        v-else-if="!savedListings.length && !hasActiveFilters"
        title="Your wishlist is empty"
        description="Save listings from Browse Marketplace and they’ll be collected here."
      >
        <template #icon><Heart :size="34" /></template>
        <template #action>
          <RouterLink :to="{ name: 'marketplace' }" custom v-slot="{ navigate }">
            <BaseButton @click="navigate">Explore Marketplace</BaseButton>
          </RouterLink>
        </template>
      </BaseEmptyState>

      <BaseEmptyState
        v-else-if="!savedListings.length"
        title="No saved listings found"
        description="Try changing your search or filters, or clear them to see your saved listings."
      >
        <template #icon><Search :size="34" /></template>
        <template #action>
          <BaseButton type="button" variant="outline" @click="clearFilters">
            Clear Filters
          </BaseButton>
        </template>
      </BaseEmptyState>

      <div v-else class="wishlist-grid marketplace-card-grid">
        <ListingCard
          v-for="listing in savedListings"
          :key="listing.id"
          :listing="listing"
          @view-details="openListingDetails"
        />
      </div>

      <BasePagination
        v-if="!isLoading && !isError && totalListings > 0"
        class="wishlist-pagination"
        label="Wishlist pagination"
        :current-page="currentPage"
        :last-page="lastPage"
        :per-page="ITEMS_PER_PAGE"
        :total="totalListings"
        item-label="saved items"
        :busy="isFetching"
        @page="page = $event"
      />
    </BaseCard>

    <ListingDetailsModal v-model="isDetailsModalOpen" :listing="selectedListing" />
  </main>
</template>

<style scoped>
.saved-listings-page {
  display: grid;
  width: 100%;
  max-width: 1400px;
  gap: 18px;
  margin: 0 auto;
}

.wishlist-panel {
  display: grid;
  gap: 14px;
}

.wishlist-panel.base-card--padded {
  padding: 16px;
  border-color: #e7e5ed;
  border-radius: 12px;
  box-shadow: 0 1px 4px rgb(25 20 45 / 5%);
}

.wishlist-toolbar {
  display: flex;
  width: 100%;
  flex-wrap: nowrap;
  align-items: center;
  gap: 10px;
}

.saved-count {
  display: inline-flex;
  flex: none;
  align-items: baseline;
  gap: 5px;
  color: var(--muted);
  font-size: 13px;
  white-space: nowrap;
}

.saved-count strong {
  color: var(--text);
  font-size: 17px;
}

.wishlist-search {
  display: flex;
  width: min(225px, 21vw);
  min-width: 150px;
  flex: 0 1 225px;
  min-height: 38px;
  align-items: center;
  gap: 9px;
  padding: 0 12px;
  border: 1px solid #ded7f2;
  border-radius: 8px;
  background: #fff;
  color: var(--muted);
}

.wishlist-search:focus-within {
  border-color: var(--purple);
  box-shadow: 0 0 0 3px #7246db1c;
}

.wishlist-search input {
  width: 100%;
  min-width: 0;
  border: 0;
  outline: 0;
  background: transparent;
  color: var(--text);
  font: inherit;
  font-size: 13px;
}

.wishlist-toolbar-actions,
.wishlist-filters {
  display: flex;
  min-width: 0;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
}

.wishlist-toolbar-actions {
  margin-left: auto;
}

.wishlist-filters label {
  min-width: 125px;
}

.wishlist-filters select {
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

.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
}

@media (max-width: 1000px) {
  .wishlist-toolbar {
    flex-wrap: wrap;
  }

  .wishlist-search {
    width: min(280px, calc(100% - 100px));
    flex: 1 1 220px;
  }

  .wishlist-toolbar-actions {
    width: 100%;
    flex-wrap: wrap;
    justify-content: flex-end;
    margin-left: 0;
  }

  .wishlist-filters label {
    min-width: 0;
  }
}

@media (max-width: 480px) {
  .wishlist-panel {
    padding: 16px;
  }

  .wishlist-toolbar-actions {
    display: grid;
    grid-template-columns: 1fr;
  }

  .wishlist-filters {
    display: grid;
    grid-template-columns: 1fr;
  }

  .wishlist-toolbar-actions > :deep(button) {
    width: 100%;
  }
}

</style>
