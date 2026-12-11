<script setup lang="ts" generic="T extends MarketplaceListing | MarketplaceMatchListing">
import { computed } from "vue";
import { GraduationCap, Heart } from "@lucide/vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import type { MarketplaceListing } from "../types/marketplace";
import type { MarketplaceMatchListing } from "../types/marketplaceMatches";
import { formatMarketplaceListingPrice } from "../utils/formatMarketplaceListingPrice";
import {
  useSavedListings,
  useSaveListing,
  useUnsaveListing,
} from "../composables/useMarketplace";

const props = withDefaults(
  defineProps<{
    listing: T;
    showSave?: boolean;
    selected?: boolean;
    badgeMode?: "type" | "status";
    readOnly?: boolean;
  }>(),
  {
    showSave: true,
    selected: false,
    badgeMode: "type",
  },
);
const emit = defineEmits<{ viewDetails: [listing: T] }>();
const { data: savedListings } = useSavedListings(
  computed(() => props.showSave && !props.readOnly),
);
const saveMutation = useSaveListing();
const unsaveMutation = useUnsaveListing();

const imageUrl = computed(() => props.listing.images?.[0]?.url || "");

const isSaved = computed(
  () =>
    savedListings.value?.data.some((item) => item.id === props.listing.id) ??
    false,
);
const isSaving = computed(
  () => saveMutation.isPending.value || unsaveMutation.isPending.value,
);
const formattedPrice = computed(() => formatMarketplaceListingPrice(props.listing));

async function toggleSave() {
  if (isSaving.value) return;
  try {
    if (isSaved.value) await unsaveMutation.mutateAsync(props.listing.id);
    else await saveMutation.mutateAsync(props.listing.id);
  } catch (error) {
    console.error("Failed to update saved listing:", error);
  }
}
</script>

<template>
  <BaseCard as="article" class="listing-card flex flex-col h-full" :class="{ selected }">
    <div class="listing-image-wrapper">
      <img
        v-if="imageUrl"
        :src="imageUrl"
        :alt="listing.title"
        class="listing-image"
        loading="lazy"
      />
      <div
        v-else
        class="image-placeholder"
        aria-label="No listing photo uploaded"
      >
        <span class="placeholder-icon"
          ><GraduationCap :size="29" aria-hidden="true"
        /></span>
        <strong>Campus community</strong>
        <span class="placeholder-caption">{{
          listing.listing_type === "wanted"
            ? "Wanted by a student"
            : "Shared by a student"
        }}</span>
      </div>
      <span :class="['listing-type-badge', listing.listing_type]">
        {{ listing.listing_type }}
      </span>
      <BaseButton
        v-if="showSave && !readOnly"
        type="button"
        variant="subtle"
        size="sm"
        class="save-button"
        :class="{ saved: isSaved }"
        :disabled="isSaving"
        :aria-label="isSaved ? 'Remove from saved listings' : 'Save listing'"
        :title="isSaved ? 'Unsave listing' : 'Save listing'"
        @click="toggleSave"
      >
        <Heart :size="18" :fill="isSaved ? 'currentColor' : 'none'" aria-hidden="true" />
      </BaseButton>
    </div>

    <div class="listing-content flex flex-col">
      <div class="listing-meta-row">
        <span class="listing-category">{{
          listing.category?.name || "Uncategorized"
        }}</span>

        <span
          v-if="badgeMode === 'status'"
          :class="['listing-status-badge', `status-${listing.status}`]"
        >
          {{ listing.status }}
        </span>
      </div>
      <h2 class="listing-title">{{ listing.title }}</h2>
      <p class="listing-description">
        {{ listing.description || "No description available." }}
      </p>
      <div v-if="!readOnly || listing.condition" class="listing-condition">
        <span>Condition</span>
        <strong>{{ listing.condition || "Not specified" }}</strong>
      </div>
      <slot name="context" />
      <div class="listing-card-footer mt-auto">
        <div class="listing-credit">
          <div v-if="!readOnly || listing.listing_type !== 'wanted'" class="listing-price">{{ formattedPrice }}</div>
          <div class="seller-name">
            Posted by: {{ listing.user?.name || (readOnly ? "Marketplace member" : "Unknown Seller") }}
          </div>
        </div>
        <div class="card-actions flex flex-wrap items-center justify-end gap-2 w-full">
          <slot name="management-actions" :listing="listing" />
          <slot name="primary-action" :listing="listing">
            <BaseButton type="button" variant="subtle" size="sm" @click="emit('viewDetails', listing)">
              View
            </BaseButton>
          </slot>
        </div>
      </div>
    </div>
  </BaseCard>
</template>

<style scoped>
.listing-card.base-card {
  min-width: 0;
  overflow: hidden;
  border: 1px solid #e7e5ef;
  border-radius: 12px;
  background: #fff;
  box-shadow: 0 1px 3px rgb(25 20 45 / 5%);
  transition:
    border-color 160ms ease,
    box-shadow 160ms ease,
    transform 160ms ease;
}

.listing-card:hover {
  transform: translateY(-2px);
  border-color: #cfc4e7;
  box-shadow: 0 5px 14px rgb(25 20 45 / 8%);
}

.listing-card.selected {
  border-color: var(--purple);
  box-shadow: 0 0 0 2px rgb(114 70 219 / 12%);
}

.listing-image-wrapper {
  position: relative;
  display: grid;
  width: 100%;
  aspect-ratio: 3 / 2;
  flex: none;
  place-items: center;
  overflow: hidden;
  padding: 10px;
  background: #f4f4f6;
}

.listing-image {
  display: block;
  width: 100%;
  height: 100%;
  min-width: 0;
  min-height: 0;
  object-fit: contain;
  object-position: center;
}

.image-placeholder {
  display: flex;
  width: 100%;
  height: 100%;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 6px;
  background: #f4f4f6;
  color: #6d6878;
}

.placeholder-icon {
  display: grid;
  width: 38px;
  height: 38px;
  place-items: center;
  color: #7652c8;
}

.image-placeholder strong {
  font-size: 11px;
  font-weight: 700;
}

.placeholder-caption {
  color: #817d89;
  font-size: 10px;
}

.listing-type-badge {
  position: absolute;
  top: 9px;
  left: 9px;
  padding: 4px 8px;
  border: 1px solid #e7e4ed;
  border-radius: 6px;
  background: rgb(255 255 255 / 96%);
  color: var(--text);
  font-size: 10px;
  font-weight: 750;
  text-transform: capitalize;
}

.listing-type-badge.sale {
  color: #047857;
}
.listing-type-badge.donation {
  color: #16734f;
}
.listing-type-badge.wanted {
  color: var(--purple);
}

.save-button {
  position: absolute;
  top: 8px;
  right: 8px;
  z-index: 1;
  display: grid;
  width: 44px;
  height: 44px;
  min-height: 44px;
  padding: 0;
  place-items: center;
  border-radius: 9px;
  background: #fff;
  color: #77717f;
  cursor: pointer;
  transition:
    color 140ms ease,
    border-color 140ms ease,
    background 140ms ease;
}

.save-button:hover:not(:disabled),
.save-button.saved {
  border-color: #c9b8f3;
  background: #f8f5ff;
  color: var(--purple);
}

.save-button.saved:hover:not(:disabled) {
  color: #d33b62;
}

.save-button:disabled {
  opacity: 0.55;
  cursor: wait;
}

.save-button:focus-visible {
  outline: 3px solid #a98af0;
  outline-offset: 2px;
}

.listing-content {
  min-width: 0;
  flex: 1;
  gap: 7px;
  padding: 12px;
}

.listing-meta-row {
  display: flex;
  min-width: 0;
  align-items: center;
  justify-content: space-between;
  gap: 6px;
}

.listing-category {
  overflow: hidden;
  color: #7353b5;
  font-size: 10px;
  font-weight: 700;
  text-overflow: ellipsis;
  text-transform: uppercase;
  white-space: nowrap;
}

.listing-status-badge {
  flex: none;
  padding: 3px 6px;
  border: 1px solid #e9e4f2;
  border-radius: 5px;
  background: #faf9fc;
  color: #6e6878;
  font-size: 9px;
  font-weight: 700;
  line-height: 1.2;
  text-transform: capitalize;
}

.listing-title {
  display: -webkit-box;
  min-height: 36px;
  margin: 0;
  overflow: hidden;
  color: #211d2b;
  font-size: 14px;
  font-weight: 700;
  line-height: 1.3;
  overflow-wrap: anywhere;
  -webkit-box-orient: vertical;
}

.listing-description {
  display: -webkit-box;
  min-height: 30px;
  margin: 0;
  overflow: hidden;
  color: #77727e;
  font-size: 11px;
  line-height: 1.4;
  overflow-wrap: anywhere;
  -webkit-box-orient: vertical;
}

.listing-condition {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  color: #77727e;
  font-size: 11px;
}

.listing-condition strong {
  color: #383342;
  font-weight: 650;
  text-transform: capitalize;
}

.listing-card-footer {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 8px;
  padding-top: 9px;
  border-top: 1px solid #efedf2;
}

.listing-credit {
  min-width: 0;
  text-align: left;
}

.listing-status-badge {
  flex: none;
  padding: 3px 6px;
  border: 1px solid #e9e4f2;
  border-radius: 5px;
  background: #faf9fc;
  color: #6e6878;
  font-size: 9px;
  font-weight: 700;
  line-height: 1.2;
  text-transform: capitalize;
}

.listing-status-badge.status-active {
  border-color: #bbf7d0;
  background: #f0fdf4;
  color: #15803d;
}

.listing-status-badge.status-pending {
  border-color: #fde2a3;
  background: #fff8e8;
  color: #a16207;
}

.listing-status-badge.status-reserved {
  border-color: #d7c7ff;
  background: #faf8ff;
  color: #6c2dea;
}

.listing-status-badge.status-sold,
.listing-status-badge.status-closed {
  border-color: #e5e7eb;
  background: #f3f4f6;
  color: #6b7280;
}

.listing-status-badge.status-rejected {
  border-color: #fecaca;
  background: #fef2f2;
  color: #b91c1c;
}

.listing-price {
  color: #6338ba;
  font-size: 14px;
  font-weight: 800;
  line-height: 1.25;
  white-space: nowrap;
}

.seller-name {
  margin-top: 3px;
  color: #827d89;
  font-size: 10px;
  line-height: 1.35;
  overflow-wrap: anywhere;
}

.card-actions {
  min-width: 0;
}

.card-actions :deep(.base-button),
.card-actions :deep(.listing-view-trigger) {
  flex-shrink: 0;
  min-height: 44px;
}

/* The Vue app uses scoped CSS for these card utilities. */
.flex {
  display: flex;
}

.flex-col {
  flex-direction: column;
}

.h-full {
  height: 100%;
}

.mt-auto {
  margin-top: auto;
}

.flex-wrap {
  flex-wrap: wrap;
}

.items-center {
  align-items: center;
}

.justify-end {
  justify-content: flex-end;
}

.gap-2 {
  gap: 0.5rem;
}

.w-full {
  width: 100%;
}
</style>
