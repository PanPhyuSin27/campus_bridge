<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { GraduationCap } from "@lucide/vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseModal from "@/components/ui/BaseModal.vue";
import type { MarketplaceListing } from "../types/marketplace";

const props = defineProps<{
  modelValue: boolean;
  listing: MarketplaceListing | null;
}>();
const emit = defineEmits<{ "update:modelValue": [value: boolean] }>();
const selectedImageIndex = ref(0);

const images = computed(() => props.listing?.images ?? []);
const currentImage = computed(() => images.value[selectedImageIndex.value]?.url ?? "");
const formattedPrice = computed(() => {
  const listing = props.listing;
  if (!listing || listing.listing_type === "donation") return "Free";
  if (listing.listing_type === "wanted") return "Open to Offers";
  if (listing.price === null) return "Contact for price";
  const price = Number(listing.price);
  return Number.isNaN(price)
    ? "Contact for price"
    : new Intl.NumberFormat("en-US", { maximumFractionDigits: 0 }).format(price) + " MMK";
});
const formattedDate = computed(() => {
  const date = props.listing?.created_at;
  if (!date) return "";
  const parsed = new Date(date);
  return Number.isNaN(parsed.getTime())
    ? ""
    : parsed.toLocaleDateString("en-GB", { day: "2-digit", month: "short", year: "numeric" });
});

watch(() => props.listing?.id, () => { selectedImageIndex.value = 0; });
</script>

<template>
  <BaseModal
    v-if="listing"
    :model-value="modelValue"
    :title="listing.title"
    :subtitle="(listing.category?.name || 'Marketplace item') + ' · ' + listing.listing_type"
    @update:model-value="emit('update:modelValue', $event)"
  >
    <div class="listing-details">
      <div class="details-gallery">
        <div class="main-image">
          <img v-if="currentImage" :src="currentImage" :alt="listing.title" />
          <div v-else class="image-placeholder" aria-label="No listing photo uploaded">
            <span class="placeholder-icon"><GraduationCap :size="29" aria-hidden="true" /></span>
            <strong>Campus community</strong>
            <span class="placeholder-caption">{{ listing.listing_type === "wanted" ? "Wanted by a student" : "Shared by a student" }}</span>
          </div>
        </div>
        <div v-if="images.length > 1" class="thumbnail-list" aria-label="Listing photos">
          <button
            v-for="(image, index) in images"
            :key="image.id"
            type="button"
            :class="{ active: selectedImageIndex === index }"
            :aria-label="'Show listing photo ' + (index + 1)"
            @click="selectedImageIndex = index"
          >
            <img :src="image.url" :alt="listing.title + ' photo ' + (index + 1)" />
          </button>
        </div>
      </div>

      <section class="details-copy" aria-label="Listing information">
        <div class="price">{{ formattedPrice }}</div>
        <p class="description">{{ listing.description || "No description provided." }}</p>
        <dl class="details-list">
          <div><dt>Category</dt><dd>{{ listing.category?.name || "Uncategorized" }}</dd></div>
          <div><dt>Type</dt><dd class="capitalize">{{ listing.listing_type }}</dd></div>
          <div><dt>Condition</dt><dd>{{ listing.condition || "Not specified" }}</dd></div>
          <div><dt>Seller</dt><dd>{{ listing.user?.name || "Unknown seller" }}</dd></div>
          <div v-if="formattedDate"><dt>Posted</dt><dd>{{ formattedDate }}</dd></div>
        </dl>
      </section>
      <footer class="details-actions">
        <BaseButton type="button" variant="outline" @click="emit('update:modelValue', false)">
          Close details
        </BaseButton>
      </footer>
    </div>
  </BaseModal>
</template>

<style scoped>
.listing-details { display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(240px, .9fr); gap: 22px; align-items: start; }
.details-gallery { min-width: 0; }
.main-image { display: grid; min-height: 250px; max-height: 390px; place-items: center; overflow: hidden; padding: 12px; border: 1px solid var(--line); border-radius: 13px; background: #f6f6fd; }
.main-image img { display: block; width: 100%; max-height: 360px; object-fit: contain; }
.image-placeholder { position: relative; display: flex; width: 100%; min-height: 220px; flex-direction: column; align-items: center; justify-content: center; gap: 8px; overflow: hidden; border: 1px dashed #d9cef4; border-radius: 12px; background: radial-gradient(ellipse at 50% 120%, #e9ddff 0, #f4efff 42%, #faf9ff 80%); color: var(--text); }
.image-placeholder::before, .image-placeholder::after { position: absolute; width: 105px; height: 105px; border: 1px solid #e5dcf7; border-radius: 50%; content: ""; }
.image-placeholder::before { top: -65px; left: -35px; }
.image-placeholder::after { right: -38px; bottom: -72px; width: 140px; height: 140px; }
.placeholder-icon { z-index: 1; display: grid; width: 48px; height: 48px; place-items: center; border: 1px solid #e3d9f8; border-radius: 15px; background: #fff; color: var(--purple); box-shadow: 0 5px 15px #4c2c8e12; }
.image-placeholder strong, .placeholder-caption { z-index: 1; }
.image-placeholder strong { font-size: 13px; font-weight: 750; }
.placeholder-caption { color: var(--muted); font-size: 11px; }
.thumbnail-list { display: flex; gap: 8px; margin-top: 10px; overflow-x: auto; }
.thumbnail-list button { width: 64px; height: 64px; flex: none; padding: 4px; border: 1px solid var(--line); border-radius: 9px; background: #fff; cursor: pointer; }
.thumbnail-list button.active { border-color: var(--purple); box-shadow: 0 0 0 2px #7246db20; }
.thumbnail-list img { width: 100%; height: 100%; object-fit: contain; }
.details-copy { display: grid; gap: 15px; min-width: 0; }
.price { color: var(--purple); font-size: 22px; font-weight: 800; }
.description { margin: 0; color: var(--text); line-height: 1.6; overflow-wrap: anywhere; }
.details-list { display: grid; gap: 0; margin: 0; border-top: 1px solid var(--line); }
.details-list > div { display: flex; justify-content: space-between; gap: 14px; padding: 10px 0; border-bottom: 1px solid var(--line); }
.details-list dt { color: var(--muted); font-size: 13px; }
.details-list dd { margin: 0; color: var(--text); font-size: 13px; font-weight: 650; text-align: right; overflow-wrap: anywhere; }
.capitalize { text-transform: capitalize; }
.details-actions { grid-column: 1 / -1; display: flex; justify-content: flex-end; padding-top: 15px; border-top: 1px solid var(--line); }
@media (max-width: 680px) { .listing-details { grid-template-columns: 1fr; } .main-image { min-height: 190px; max-height: 280px; } .main-image img { max-height: 250px; } }
</style>
