<script setup lang="ts">
import { Package } from '@lucide/vue'
import { formatMarketplaceListingPrice } from '../utils/formatMarketplaceListingPrice'
import type { TransactionListing } from '../types/marketplaceTransactions'

defineProps<{
  listing: Pick<TransactionListing, 'title' | 'listing_type' | 'price'>
  listingId?: number
  label: string
  image?: string
  showImage?: boolean
}>()

const emit = defineEmits<{
  viewListing: [listingId: number]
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
      <button
        v-if="listingId"
        type="button"
        class="listing-title-link"
        :aria-label="`View details for ${listing.title}`"
        @click="emit('viewListing', listingId)"
      ><strong>{{ listing.title }}</strong></button>
      <strong v-else>{{ listing.title }}</strong>
      <span class="transaction-terms">
        <span class="listing-type">{{ listing.listing_type === 'wanted' ? 'Needed' : listing.listing_type }}</span>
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
.listing-title-link { width: fit-content; padding: 0; border: 0; background: transparent; color: #172244; font: inherit; text-align: left; text-decoration: underline; text-underline-offset: 2px; cursor: pointer; }
.listing-title-link:hover { color: #6427d4; }
</style>
