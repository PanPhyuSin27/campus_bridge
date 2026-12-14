<script setup lang="ts">
import { Package } from "@lucide/vue";
import type { MarketplaceListing } from "../types/marketplace";

defineProps<{ listingType: MarketplaceListing["listing_type"]; detail?: boolean }>();
</script>

<template>
  <div class="image-placeholder" :class="{ 'image-placeholder--detail': detail }" role="img" aria-label="No listing photo uploaded">
    <span class="placeholder-icon"><Package :size="29" aria-hidden="true" /></span>
    <strong>Campus community</strong>
    <span class="placeholder-caption">{{ listingType === "wanted" ? "Wanted by a student" : "Shared by a student" }}</span>
  </div>
</template>

<style scoped>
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

.image-placeholder--detail {
  position: relative;
  display: flex;
  width: 100%;
  min-height: min(220px, 100%);
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 8px;
  overflow: hidden;
  border: 1px dashed #d9cef4;
  border-radius: 12px;
  background: radial-gradient(
    ellipse at 50% 120%,
    #e9ddff 0,
    #f4efff 42%,
    #faf9ff 80%
  );
  color: var(--text);
}

.image-placeholder--detail::before,
.image-placeholder--detail::after {
  position: absolute;
  width: 105px;
  height: 105px;
  border: 1px solid #e5dcf7;
  border-radius: 50%;
  content: "";
}

.image-placeholder--detail::before {
  top: -65px;
  left: -35px;
}

.image-placeholder--detail::after {
  right: -38px;
  bottom: -72px;
  width: 140px;
  height: 140px;
}

.image-placeholder--detail .placeholder-icon {
  z-index: 1;
  display: grid;
  width: 48px;
  height: 48px;
  place-items: center;
  border: 1px solid #e3d9f8;
  border-radius: 15px;
  background: #fff;
  color: var(--purple);
  box-shadow: 0 5px 15px #4c2c8e12;
}

.image-placeholder--detail strong,
.image-placeholder--detail .placeholder-caption {
  z-index: 1;
}

.image-placeholder--detail strong {
  font-size: 13px;
  font-weight: 750;
}

.image-placeholder--detail .placeholder-caption {
  color: var(--muted);
  font-size: 11px;
}

</style>
