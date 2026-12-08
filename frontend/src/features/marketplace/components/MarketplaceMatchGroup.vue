<script setup lang="ts">
import { computed } from 'vue'
import { Package } from '@lucide/vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import ListingCard from './ListingCard.vue'
import type {
  MarketplaceMatchContext,
  MarketplaceMatchGroup,
  MarketplaceMatchListing,
} from '../types/marketplaceMatches'
import { formatMarketplaceListingPrice } from '../utils/formatMarketplaceListingPrice'

const props = defineProps<{
  group: MarketplaceMatchGroup
  resultLabel: string
  canCreate: boolean
}>()

const emit = defineEmits<{
  viewDetails: [context: MarketplaceMatchContext, listing: MarketplaceMatchListing]
  startTransaction: [context: MarketplaceMatchContext]
}>()

const source = computed(() => props.group.source_listing)
const sourceLabels = {
  wanted: 'My Wanted listing',
  sale: 'My Sale listing',
  donation: 'My Donation listing',
}

const reasonLabels = new Map([
  ['exact_title', 'Same title'],
  ['phrase_match', 'Similar title'],
  ['same_head_noun', 'Same item type'],
  ['shared_terms', 'Shared keywords'],
  ['same_category', 'Same category'],
  ['similar_description', 'Similar description'],
  ['bilingual_synonym', 'Equivalent item name'],
  ['semantic_similarity', 'Similar meaning'],
])

function visibleReasons(reasons: string[]): string[] {
  const labels = reasons.flatMap((reason) => reasonLabels.get(reason) ?? [])
  return [...new Set(labels)].slice(0, 3)
}

const recommendations = computed(() => props.group.matches.map(({ listing, match }) => ({
  listing,
  labels: visibleReasons(match.reasons),
})))

function openDetails(listing: MarketplaceMatchListing) {
  emit('viewDetails', {
    sourceListingId: source.value.id,
    candidateListingId: listing.id,
  }, listing)
}

function startTransaction(listing: MarketplaceMatchListing) {
  emit('startTransaction', { sourceListingId: source.value.id, candidateListingId: listing.id })
}
</script>

<template>
  <BaseCard as="section" class="source-group" :aria-labelledby="`match-source-${source.id}`">
    <header class="source-header">
      <span class="source-image" aria-hidden="true">
        <img v-if="source.images[0]" :src="source.images[0].url" alt="" loading="lazy" />
        <Package v-else :size="24" />
      </span>
      <div class="source-copy">
        <p class="source-label">{{ sourceLabels[source.listing_type] }}</p>
        <h2 :id="`match-source-${source.id}`">{{ source.title }}</h2>
        <p class="source-meta">
          <span>{{ source.category.name || 'Uncategorized' }}</span>
          <span v-if="source.listing_type !== 'wanted'">{{ formatMarketplaceListingPrice(source) }}</span>
          <span class="source-status">{{ source.status }}</span>
        </p>
      </div>
      <p class="match-count">
        {{ group.match_count }} {{ resultLabel }}{{ group.match_count === 1 ? '' : 's' }}
      </p>
    </header>

    <div v-if="group.matches.length" class="matches-grid">
      <ListingCard
        v-for="recommendation in recommendations"
        :key="recommendation.listing.id"
        :listing="recommendation.listing"
        read-only
        @view-details="openDetails"
      >
        <template v-if="canCreate" #management-actions>
          <BaseButton variant="subtle" size="sm" @click="startTransaction(recommendation.listing)">
            {{ source.listing_type === 'wanted' ? 'Request Item' : 'Offer Item' }}
          </BaseButton>
        </template>
        <template #context>
          <ul v-if="recommendation.labels.length" class="reasons" aria-label="Matching reasons">
            <li v-for="reason in recommendation.labels" :key="reason">
              {{ reason }}
            </li>
          </ul>
        </template>
      </ListingCard>
    </div>
    <p v-else class="source-empty">No matching listings found for this post yet.</p>
  </BaseCard>
</template>

<style scoped>
.source-group {
  box-shadow: 0 1px 4px rgb(25 20 45 / 5%);
}

.source-header {
  display: flex;
  align-items: center;
  gap: 13px;
  padding: 16px 18px;
  border-bottom: 1px solid var(--line);
  background: #fbf9ff;
}

.source-image {
  display: grid;
  flex: 0 0 58px;
  height: 58px;
  place-items: center;
  overflow: hidden;
  border: 1px solid var(--line);
  border-radius: 10px;
  background: #f2ecff;
  color: var(--purple);
}

.source-image img {
  width: 100%;
  height: 100%;
  object-fit: contain;
}

.source-copy {
  flex: 1;
  min-width: 0;
}

.source-label {
  margin: 0 0 3px;
  color: #6238af;
  font-size: 12px;
  font-weight: 750;
}

.source-copy h2 {
  margin: 0;
  color: var(--text);
  font-size: clamp(16px, 2.2vw, 19px);
  line-height: 1.35;
  overflow-wrap: anywhere;
}

.source-meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 12px;
  margin: 4px 0 0;
  color: var(--muted);
  font-size: 12px;
  overflow-wrap: anywhere;
}

.source-status {
  text-transform: capitalize;
}

.match-count {
  margin: 0;
  color: #6238af;
  font-size: 12px;
  font-weight: 700;
  text-align: right;
}

.matches-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(230px, 100%), 1fr));
  align-items: stretch;
  gap: 14px;
  padding: 16px 18px;
}

.reasons {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.reasons li {
  padding: 3px 6px;
  border-radius: 5px;
  background: #f3edff;
  color: #5d399f;
  font-size: 10px;
  font-weight: 650;
}

.source-empty {
  margin: 0;
  padding: 19px 18px;
  color: var(--muted);
  font-size: 13px;
}

@media (max-width: 560px) {
  .source-header {
    display: grid;
    grid-template-columns: 44px minmax(0, 1fr);
    align-items: start;
    gap: 6px 10px;
    padding: 13px;
  }

  .source-image {
    height: 44px;
  }

  .match-count {
    grid-column: 2;
    text-align: left;
  }

  .matches-grid {
    padding: 13px;
  }
}
</style>
