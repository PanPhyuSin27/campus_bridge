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

    <div class="page-actions">
      <span v-if="data?.meta">{{ data.meta.total }} saved listing(s)</span>
      <RouterLink :to="{ name: 'marketplace' }" custom v-slot="{ navigate }">
        <BaseButton variant="outline" @click="navigate">Browse Marketplace</BaseButton>
      </RouterLink>
    </div>

    <BaseCard v-if="isLoading" as="section" padded class="state-message" role="status">
      Loading saved listings...
    </BaseCard>

    <BaseCard v-else-if="isError" as="section" padded>
      <BaseEmptyState title="Saved listings could not be loaded" description="Please try again in a moment.">
        <template #icon><Heart :size="30" /></template>
        <template #action><BaseButton size="sm" @click="refetch()">Try Again</BaseButton></template>
      </BaseEmptyState>
    </BaseCard>

    <BaseEmptyState v-else-if="!data?.data.length" title="No saved listings yet" description="Save listings that interest you and find them here later.">
      <template #icon><Heart :size="30" /></template>
      <template #action>
        <RouterLink :to="{ name: 'marketplace' }" custom v-slot="{ navigate }">
          <BaseButton @click="navigate">Explore Marketplace</BaseButton>
        </RouterLink>
      </template>
    </BaseEmptyState>

    <div v-else class="listings-grid">
      <ListingCard
        v-for="listing in data.data"
        :key="listing.id"
        :listing="listing"
        @view-details="openListingDetails"
      />
    </div>
    <ListingDetailsModal v-model="isDetailsModalOpen" :listing="selectedListing" />
  </main>
</template>

<style scoped>
.saved-listings-page { display: grid; gap: 18px; width: 100%; max-width: 1400px; margin: 0 auto; }
.page-actions { display: flex; align-items: center; justify-content: space-between; gap: 14px; color: var(--muted); font-size: 13px; }
.listings-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 20px; }
.state-message { color: var(--muted); text-align: center; }
@media (max-width: 1050px) { .listings-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 650px) { .listings-grid { grid-template-columns: 1fr; } .page-actions { align-items: flex-start; flex-direction: column; } }
</style>
