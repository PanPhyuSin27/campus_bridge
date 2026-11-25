<script setup lang="ts">
import { computed } from "vue";
import { Bookmark } from "@lucide/vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import type { MarketplaceListing } from "../types/marketplace";
import { useSavedListings, useSaveListing, useUnsaveListing } from "../composables/useMarketplace";

const props = defineProps<{ listing: MarketplaceListing }>();
const emit = defineEmits<{ viewDetails: [listing: MarketplaceListing] }>();
const { data: savedListings } = useSavedListings();
const saveMutation = useSaveListing();
const unsaveMutation = useUnsaveListing();

const imageUrl = computed(() => props.listing.images?.[0]?.url || "");
const isSaved = computed(() =>
  savedListings.value?.data.some((item) => item.id === props.listing.id) ?? false,
);
const isSaving = computed(() =>
  saveMutation.isPending.value || unsaveMutation.isPending.value,
);
const formattedPrice = computed(() => {
  if (props.listing.listing_type === "donation") return "Free";
  if (props.listing.listing_type === "wanted" || props.listing.price === null) {
    return "Price not available";
  }
  const price = Number(props.listing.price);
  return Number.isNaN(price)
    ? "Price not available"
    : new Intl.NumberFormat("en-US", { maximumFractionDigits: 0 }).format(price) + " MMK";
});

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
  <BaseCard as="article" class="listing-card">
    <div class="listing-image-wrapper">
      <img v-if="imageUrl" :src="imageUrl" :alt="listing.title" class="listing-image" loading="lazy" />
      <div v-else class="image-placeholder">No image available</div>
      <span :class="['listing-type-badge', listing.listing_type]">{{ listing.listing_type }}</span>
      <button
        type="button"
        class="save-button"
        :class="{ saved: isSaved }"
        :disabled="isSaving"
        :aria-label="isSaved ? 'Remove from saved listings' : 'Save listing'"
        :title="isSaved ? 'Unsave listing' : 'Save listing'"
        @click="toggleSave"
      >
        <Bookmark :size="18" :fill="isSaved ? 'currentColor' : 'none'" aria-hidden="true" />
      </button>
    </div>

    <div class="listing-content">
      <div class="listing-category">{{ listing.category?.name || "Uncategorized" }}</div>
      <h2 class="listing-title">{{ listing.title }}</h2>
      <p class="listing-description">{{ listing.description || "No description available." }}</p>
      <div class="listing-condition">
        <span>Condition</span>
        <strong>{{ listing.condition || "Not specified" }}</strong>
      </div>
      <div class="listing-card-footer">
        <div>
          <div class="listing-price">{{ formattedPrice }}</div>
          <div class="seller-name">Seller: {{ listing.user?.name || "Unknown Seller" }}</div>
        </div>
        <BaseButton type="button" variant="outline" size="sm" @click="emit('viewDetails', listing)">
          View Details
        </BaseButton>
      </div>
    </div>
  </BaseCard>
</template>

<style scoped>
.listing-card { display: flex; min-width: 0; height: 100%; flex-direction: column; transition: transform .18s ease, border-color .18s ease, box-shadow .18s ease; }
.listing-card:hover { transform: translateY(-2px); border-color: #c8b8f2; }
.listing-image-wrapper { position: relative; display: grid; height: 115px; place-items: center; overflow: hidden; background: linear-gradient(140deg, #f1eaff, #ddeeff); }
.listing-image { display: block; width: 100%; height: 100%; object-fit: cover; object-position: center; }
.image-placeholder { display: grid; width: 100%; height: 100%; place-items: center; color: var(--muted); font-size: 13px; }
.listing-type-badge { position: absolute; top: 12px; left: 12px; padding: 6px 11px; border-radius: 20px; background: #fff; color: var(--text); font-size: 11px; font-weight: 750; text-transform: capitalize; box-shadow: 0 2px 8px #0f172a14; }
.listing-type-badge.sale { color: #047857; }
.listing-type-badge.donation { color: var(--success); }
.listing-type-badge.wanted { color: var(--purple); }
.save-button { position: absolute; top: 12px; right: 12px; z-index: 1; display: grid; width: 38px; height: 38px; place-items: center; border: 1px solid var(--line); border-radius: 50%; background: #fff; color: var(--muted); cursor: pointer; box-shadow: 0 2px 8px #0f172a18; }
.save-button:hover, .save-button.saved { color: var(--purple); }
.save-button:disabled { opacity: .55; cursor: wait; }
.listing-content { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 11px; padding: 17px; }
.listing-category { color: var(--purple); font-size: 11px; font-weight: 750; text-transform: uppercase; }
.listing-title { margin: 0; overflow-wrap: anywhere; color: var(--text); font-size: 15px; line-height: 1.35; }
.listing-description { display: -webkit-box; min-height: 36px; margin: 0; overflow: hidden; color: var(--muted); font-size: 12px; line-height: 1.5; overflow-wrap: anywhere; -webkit-box-orient: vertical; -webkit-line-clamp: 2; }
.listing-condition { display: flex; flex-wrap: wrap; gap: 5px; color: var(--muted); font-size: 12px; }
.listing-condition strong { color: var(--text); font-weight: 650; text-transform: capitalize; }
.listing-card-footer { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-top: auto; padding-top: 11px; border-top: 1px solid var(--line); }
.listing-price { color: var(--purple); font-size: 16px; font-weight: 800; }
.seller-name { margin-top: 4px; color: var(--muted); font-size: 11px; overflow-wrap: anywhere; }
@media (max-width: 480px) { .listing-content { padding: 15px; } .listing-card-footer { align-items: flex-start; flex-direction: column; } }
</style>
