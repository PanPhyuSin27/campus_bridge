<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { Plus, Search, Store } from "@lucide/vue";
import PageHero from "@/components/layout/PageHero.vue";
import BaseModal from "@/components/ui/BaseModal.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import BaseEmptyState from "@/components/ui/BaseEmptyState.vue";

import ListingCard from "../components/ListingCard.vue";
import ListingDetailsModal from "../components/ListingDetailsModal.vue";
import CreateListingView from "./CreateListingView.vue";
import type { MarketplaceListing } from "../types/marketplace";
import { useMarketplaceCategories, useMarketplaceListings } from "../composables/useMarketplace";

const searchQuery = ref("");
const route = useRoute();
const router = useRouter();
const selectedCategory = ref("");
const selectedType = ref("");
const hasActiveFilters = computed(() =>
  Boolean(searchQuery.value.trim() || selectedCategory.value || selectedType.value),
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

const { data, isLoading, isError, error, refetch } = useMarketplaceListings();
const { data: categoryResponse } = useMarketplaceCategories();

const listings = computed(() => data.value?.data ?? []);
const categories = computed(() => categoryResponse.value?.data ?? []);

const filteredListings = computed(() => {
  const keyword = searchQuery.value.trim().toLowerCase();

  return listings.value.filter((listing) => {
    const matchesSearch = !keyword ||
      listing.title.toLowerCase().includes(keyword) ||
      (listing.description ?? "").toLowerCase().includes(keyword) ||
      (listing.user?.name ?? "").toLowerCase().includes(keyword);
    const matchesCategory = !selectedCategory.value ||
      String(listing.category?.id ?? "") === selectedCategory.value;
    const matchesType = !selectedType.value || listing.listing_type === selectedType.value;

    return matchesSearch && matchesCategory && matchesType;
  });
});

const errorMessage = computed(() => error.value instanceof Error
  ? error.value.message
  : "Something went wrong while loading marketplace listings.");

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
      eyebrow="CAMPUS MARKETPLACE"
      title="Find what you need"
      title-id="marketplace-title"
      description="Buy, donate, or post a wanted listing with your campus community."
      :icon="Store"
    />

    <BaseCard as="section" padded class="marketplace-panel" aria-labelledby="browse-listings-heading">
      <header class="panel-heading">
        <div class="heading-icon" aria-hidden="true">
          <Store :size="20" />
        </div>
        <div class="heading-copy">
          <h2 id="browse-listings-heading">Explore Listings</h2>
          <p>Find something useful for your campus life.</p>
        </div>
        <div class="panel-actions">
          <span class="result-summary">
            <strong>{{ filteredListings.length }}</strong>
            {{ filteredListings.length === 1 ? "listing" : "listings" }}
          </span>
          <BaseButton type="button" @click="isCreateModalOpen = true">
            <Plus :size="17" aria-hidden="true" />
            Create Listing
          </BaseButton>
        </div>
      </header>

      <div class="marketplace-toolbar" role="search" aria-label="Filter marketplace listings">
        <label class="search-wrapper">
          <Search class="search-icon" :size="17" aria-hidden="true" />
          <span class="sr-only">Search marketplace listings</span>
          <input
            v-model="searchQuery"
            type="search"
            placeholder="Search items, descriptions or sellers..."
          />
        </label>
        <div class="filter-controls">
          <label>
            <span class="sr-only">Listing category</span>
            <select v-model="selectedCategory">
              <option value="">All Categories</option>
              <option v-for="category in categories" :key="category.id" :value="String(category.id)">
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
          <BaseButton v-if="hasActiveFilters" type="button" variant="outline" size="sm" @click="clearFilters">
            Clear Filters
          </BaseButton>
        </div>
      </div>

      <BaseEmptyState v-if="isLoading" title="Loading marketplace..." description="Please wait while we fetch the listings.">
        <template #icon><span class="spinner" aria-hidden="true" /></template>
      </BaseEmptyState>

      <BaseEmptyState v-else-if="isError" title="Unable to load listings" :description="errorMessage">
        <template #icon><Store :size="30" aria-hidden="true" /></template>
        <template #action>
          <BaseButton type="button" size="sm" @click="refetch()">Try Again</BaseButton>
        </template>
      </BaseEmptyState>

      <BaseEmptyState
        v-else-if="filteredListings.length === 0"
        title="No listings found"
        :description="listings.length === 0
          ? 'There are no marketplace listings available yet.'
          : 'Try changing your search or filters.'"
      >
        <template #icon><Store :size="30" aria-hidden="true" /></template>
        <template v-if="listings.length > 0" #action>
          <BaseButton v-if="hasActiveFilters" type="button" variant="outline" size="sm" @click="clearFilters">
            Clear Filters
          </BaseButton>
        </template>
      </BaseEmptyState>

      <div v-else class="listing-grid">
        <ListingCard
          v-for="listing in filteredListings"
          :key="listing.id"
          :listing="listing"
          @view-details="openListingDetails"
        />
      </div>
    </BaseCard>

    <BaseModal
      v-model="isCreateModalOpen"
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
  gap: 20px;
}

.panel-heading {
  display: flex;
  min-width: 0;
  align-items: center;
  gap: 13px;
}

.heading-icon {
  display: grid;
  width: 46px;
  height: 46px;
  flex: none;
  place-items: center;
  border-radius: 13px;
  background: #f1eaff;
  color: var(--purple);
}

.heading-copy {
  min-width: 0;
}

.heading-copy h2 {
  margin: 0;
  color: var(--text);
  font-size: 19px;
}

.heading-copy p {
  margin: 5px 0 0;
  color: var(--muted);
  font-size: 13px;
}

.panel-actions {
  display: flex;
  align-items: center;
  gap: 14px;
  margin-left: auto;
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
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

.search-wrapper {
  position: relative;
  display: flex;
  width: min(360px, 100%);
  min-width: 0;
  min-height: 38px;
  align-items: center;
  gap: 9px;
  padding: 0 12px;
  border: 1px solid #ded7f2;
  border-radius: 8px;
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
  font-size: 13px;
}

.filter-controls {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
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

.listing-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 290px), 1fr));
  align-items: stretch;
  gap: 15px;
}

.spinner {
  display: inline-block;
  width: 34px;
  height: 34px;
  border: 3px solid #e8e1f7;
  border-top-color: var(--purple);
  border-radius: 50%;
  animation: spin .8s linear infinite;
}

@keyframes spin {
  to { transform: rotate(360deg); }
}

:deep(.modal-container) { max-width: 820px; }
:deep(.modal-header) { background: linear-gradient(100deg, #f2ecff, #e5dbff); }
:deep(.modal-heading h2) { color: var(--text); }

@media (max-width: 760px) {
  .panel-heading {
    flex-wrap: wrap;
  }

  .panel-actions {
    width: 100%;
    justify-content: space-between;
    margin-left: 59px;
  }

  .marketplace-toolbar {
    align-items: stretch;
  }

  .search-wrapper {
    width: 100%;
  }

  .filter-controls {
    width: 100%;
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .filter-controls label {
    min-width: 0;
  }
}

@media (max-width: 480px) {
  .marketplace-panel {
    padding: 16px;
  }

  .panel-actions {
    align-items: stretch;
    flex-direction: column;
    margin-left: 0;
  }

  .panel-actions :deep(button) {
    width: 100%;
  }

  .filter-controls {
    grid-template-columns: 1fr;
  }
}
</style>
