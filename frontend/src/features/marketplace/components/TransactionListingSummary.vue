<script setup lang="ts">
import { Package } from '@lucide/vue'
import { RouterLink } from 'vue-router'
import { formatMarketplaceListingPrice } from '../utils/formatMarketplaceListingPrice'
import type { TransactionListing } from '../types/marketplaceTransactions'

defineProps<{
  listing: Pick<TransactionListing, 'title' | 'listing_type' | 'price'>
  listingId?: number
  label: string
  image?: string
  showImage?: boolean
}>()
</script>

<template>
  <div class="transaction-listing">
    <span v-if="showImage" class="transaction-image" aria-hidden="true">
      <img v-if="image" :src="image" alt="" />
      <Package v-else :size="23" />
    </span>
    <div class="transaction-listing-copy">
      <span class="transaction-label">{{ label }}</span>
      <RouterLink v-if="listingId" :to="`/marketplace/${listingId}`"><strong>{{ listing.title }}</strong></RouterLink>
      <strong v-else>{{ listing.title }}</strong>
      <span class="transaction-terms">
        <span class="listing-type">{{ listing.listing_type }}</span>
        <span v-if="listing.listing_type !== 'wanted'"> · {{ formatMarketplaceListingPrice(listing) }}</span>
      </span>
    </div>
  </div>
</template>

<style scoped>
.transaction-listing {
  display: flex;
  align-items: center;
  min-width: 0;
  gap: 10px;
  padding: 10px 12px;
  border: 1px solid var(--line);
  border-radius: 10px;
  background: #fbf9ff;
}

.transaction-listing-copy {
  display: grid;
  min-width: 0;
  gap: 3px;
  overflow-wrap: anywhere;
}

.transaction-image {
  display: grid;
  flex: 0 0 48px;
  height: 48px;
  place-items: center;
  overflow: hidden;
  border-radius: 8px;
  background: #f2ecff;
  color: var(--purple);
}

.transaction-image img { width: 100%; height: 100%; object-fit: contain; }
.transaction-label, .transaction-terms { color: var(--muted); font-size: 12px; }
.listing-type { text-transform: capitalize; }
</style>
