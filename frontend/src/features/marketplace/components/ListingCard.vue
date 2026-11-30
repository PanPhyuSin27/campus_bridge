<script setup lang="ts">
import { computed } from "vue";
import { GraduationCap, Heart } from "@lucide/vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import type { MarketplaceListing } from "../types/marketplace";
import { useSavedListings, useSaveListing, useUnsaveListing } from "../composables/useMarketplace";

const props = withDefaults(
  defineProps<{
    listing: MarketplaceListing;
    showSave?: boolean;
    selected?: boolean;
    badgeMode?: "type" | "status";
  }>(),
  {
    showSave: true,
    selected: false,
    badgeMode: "type",
  },
);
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
  if (props.listing.listing_type === "wanted") return "Open to Offers";
  if (props.listing.price === null) return "Contact for price";
  const price = Number(props.listing.price);
  return Number.isNaN(price)
    ? "Contact for price"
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
  <BaseCard as="article" class="listing-card" :class="{ selected }">
    <div class="listing-image-wrapper">
      <img v-if="imageUrl" :src="imageUrl" :alt="listing.title" class="listing-image" loading="lazy" />
      <div v-else class="image-placeholder" aria-label="No listing photo uploaded">
        <span class="placeholder-icon"><GraduationCap :size="29" aria-hidden="true" /></span>
        <strong>Campus community</strong>
        <span class="placeholder-caption">{{ listing.listing_type === "wanted" ? "Wanted by a student" : "Shared by a student" }}</span>
      </div>
      <span
        :class="['listing-type-badge', badgeMode === 'status' ? 'status-badge' : listing.listing_type]"
      >
        {{ badgeMode === "status" ? listing.status : listing.listing_type }}
      </span>
      <button
        v-if="showSave"
        type="button"
        class="save-button"
        :class="{ saved: isSaved }"
        :disabled="isSaving"
        :aria-label="isSaved ? 'Remove from saved listings' : 'Save listing'"
        :title="isSaved ? 'Unsave listing' : 'Save listing'"
        @click="toggleSave"
      >
        <Heart :size="18" :fill="isSaved ? 'currentColor' : 'none'" aria-hidden="true" />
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
          <div class="seller-name">Posted by: {{ listing.user?.name || "Unknown Seller" }}</div>
        </div>
        <div class="card-actions">
          <slot name="management-actions" :listing="listing" />
          <slot name="primary-action" :listing="listing">
            <BaseButton type="button" variant="outline" size="sm" @click="emit('viewDetails', listing)">
              View Details
            </BaseButton>
          </slot>
        </div>
      </div>
    </div>
  </BaseCard>
</template>

<style scoped>
.listing-card { display: flex; min-width: 0; height: 100%; flex-direction: column; transition: transform .18s ease, border-color .18s ease, box-shadow .18s ease; }
.listing-card:hover { transform: translateY(-2px); border-color: #c8b8f2; }
.listing-card.selected { border-color: var(--purple); box-shadow: 0 0 0 2px #7246db1c; }
.listing-image-wrapper { position: relative; display: grid; width: 100%; height: 180px; place-items: center; overflow: hidden; padding: 8px; background: #f6f6fd; }
.listing-image { display: block; width: 100%; height: 100%; object-fit: contain; object-position: center; }
.image-placeholder { position: relative; display: flex; width: 100%; height: 100%; flex-direction: column; align-items: center; justify-content: center; gap: 7px; overflow: hidden; border: 1px dashed #d9cef4; border-radius: 12px; background: radial-gradient(ellipse at 50% 120%, #e9ddff 0, #f4efff 42%, #faf9ff 80%); color: var(--text); }
.image-placeholder::before, .image-placeholder::after { position: absolute; width: 105px; height: 105px; border: 1px solid #e5dcf7; border-radius: 50%; content: ""; }
.image-placeholder::before { top: -65px; left: -35px; }
.image-placeholder::after { right: -38px; bottom: -72px; width: 140px; height: 140px; }
.placeholder-icon { z-index: 1; display: grid; width: 48px; height: 48px; place-items: center; border: 1px solid #e3d9f8; border-radius: 15px; background: #fff; color: var(--purple); box-shadow: 0 5px 15px #4c2c8e12; }
.image-placeholder strong, .placeholder-caption { z-index: 1; }
.image-placeholder strong { font-size: 12px; font-weight: 750; }
.placeholder-caption { color: var(--muted); font-size: 10px; }
.listing-type-badge { position: absolute; top: 12px; left: 12px; padding: 6px 11px; border-radius: 20px; background: #fff; color: var(--text); font-size: 11px; font-weight: 750; text-transform: capitalize; box-shadow: 0 2px 8px #0f172a14; }
.listing-type-badge.sale { color: #047857; }
.listing-type-badge.donation { color: var(--success); }
.listing-type-badge.wanted { color: var(--purple); }
.listing-type-badge.status-badge { color: var(--amber); }
.save-button { position: absolute; top: 12px; right: 12px; z-index: 1; display: grid; width: 38px; height: 38px; place-items: center; border: 1px solid var(--line); border-radius: 50%; background: #fff; color: var(--muted); cursor: pointer; box-shadow: 0 2px 8px #0f172a18; }
.save-button:hover, .save-button.saved { color: var(--danger); }
.save-button:disabled { opacity: .55; cursor: wait; }
.listing-content { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 11px; padding: 17px; }
.listing-category { color: var(--purple); font-size: 11px; font-weight: 750; text-transform: uppercase; }
.listing-title { margin: 0; overflow-wrap: anywhere; color: var(--text); font-size: 15px; line-height: 1.35; }
.listing-description { display: -webkit-box; min-height: 36px; margin: 0; overflow: hidden; color: var(--muted); font-size: 12px; line-height: 1.5; overflow-wrap: anywhere; -webkit-box-orient: vertical; -webkit-line-clamp: 2; }
.listing-condition { display: flex; flex-wrap: wrap; gap: 5px; color: var(--muted); font-size: 12px; }
.listing-condition strong { color: var(--text); font-weight: 650; text-transform: capitalize; }
.listing-card-footer { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-top: auto; padding-top: 11px; border-top: 1px solid var(--line); }
.card-actions { display: flex; flex: none; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: 7px; }
.listing-price { color: var(--purple); font-size: 16px; font-weight: 800; }
.seller-name { margin-top: 4px; color: var(--muted); font-size: 11px; overflow-wrap: anywhere; }
@media (max-width: 480px) { .listing-content { padding: 15px; } .listing-card-footer { align-items: flex-start; flex-direction: column; } }
</style>
