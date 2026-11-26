<script setup lang="ts">
import { ref } from "vue";
import { Heart } from "@lucide/vue";
import { RouterLink } from "vue-router";

import PageHero from "@/components/layout/PageHero.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import BaseEmptyState from "@/components/ui/BaseEmptyState.vue";
import ListingCard from "../components/ListingCard.vue";
import ListingDetailsModal from "../components/ListingDetailsModal.vue";
import { useSavedListings } from "../composables/useMarketplace";
import type { MarketplaceListing } from "../types/marketplace";

const { data, isLoading, isError, refetch } = useSavedListings();
const selectedListing = ref<MarketplaceListing | null>(null);
const isDetailsModalOpen = ref(false);

function openListingDetails(listing: MarketplaceListing) {
  selectedListing.value = listing;
  isDetailsModalOpen.value = true;
}
</script>

<template>
  <main class="saved-listings-page">
    <PageHero
      eyebrow="CAMPUS MARKETPLACE"
      title="Wishlist"
      title-id="saved-listings-title"
      description="Marketplace listings you have saved for later."
      :icon="Heart"
    />

    <BaseCard as="section" padded class="wishlist-panel" aria-labelledby="wishlist-heading">
      <header class="panel-heading">
        <div class="heading-icon" aria-hidden="true">
          <Heart :size="20" />
        </div>
        <div class="heading-copy">
          <h2 id="wishlist-heading">My Wishlist</h2>
          <p>Keep track of the marketplace items you want to revisit.</p>
        </div>
        <div class="panel-actions">
          <span class="saved-count">
            <strong>{{ data?.meta?.total ?? data?.data.length ?? 0 }}</strong>
            {{ (data?.meta?.total ?? data?.data.length ?? 0) === 1 ? "saved item" : "saved items" }}
          </span>
          <RouterLink :to="{ name: 'marketplace' }" custom v-slot="{ navigate }">
            <BaseButton variant="outline" @click="navigate">Browse Marketplace</BaseButton>
          </RouterLink>
        </div>
      </header>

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
        v-else-if="!data?.data.length"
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

      <div v-else class="wishlist-grid">
        <ListingCard
          v-for="listing in data.data"
          :key="listing.id"
          :listing="listing"
          @view-details="openListingDetails"
        />
      </div>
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
  color: var(--danger);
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

.saved-count {
  color: var(--muted);
  font-size: 13px;
  white-space: nowrap;
}

.saved-count strong {
  color: var(--text);
  font-size: 17px;
}

.wishlist-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  align-items: stretch;
  gap: 20px;
}

@media (max-width: 1050px) {
  .wishlist-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 760px) {
  .panel-heading {
    flex-wrap: wrap;
  }

  .panel-actions {
    width: 100%;
    justify-content: space-between;
    margin-left: 59px;
  }

}

@media (max-width: 480px) {
  .wishlist-panel {
    padding: 16px;
  }

  .panel-actions {
    align-items: stretch;
    flex-direction: column;
    margin-left: 0;
  }
}

@media (max-width: 650px) {
  .wishlist-grid {
    grid-template-columns: 1fr;
  }
}
</style>
