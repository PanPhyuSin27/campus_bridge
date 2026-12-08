<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useQuery } from "@tanstack/vue-query";
import { GraduationCap } from "@lucide/vue";

import BaseButton from "@/components/ui/BaseButton.vue";
import BaseModal from "@/components/ui/BaseModal.vue";

import type { MarketplaceListing } from "../types/marketplace";
import type { MarketplaceMatchDetails, MarketplaceMatchListing } from "../types/marketplaceMatches";
import { formatMarketplaceListingPrice } from "../utils/formatMarketplaceListingPrice";

import ListingRequestForm from "./ListingRequestForm.vue";

import { authApi } from "../../../modules/auth/api/authApi";
import { authSession } from "@/modules/auth/authToken";

import { useMyRequests } from "../composables/useMarketplace";
import type { ListingRequest } from "../types/marketplace";

const props = defineProps<{
  modelValue: boolean;
  listing: MarketplaceListing | MarketplaceMatchListing | MarketplaceMatchDetails | null;
  request?: ListingRequest | null;
  showActions?: boolean;
  readOnly?: boolean;
  loading?: boolean;
  errorMessage?: string;
  retryable?: boolean;
}>();

const emit = defineEmits<{
  "update:modelValue": [value: boolean];
  confirm: [requestId: number];
  cancel: [];
  retry: [];
}>();

const selectedImageIndex = ref(0);

// ============================================
// Images
// ============================================

const images = computed(() => props.listing?.images ?? []);

const currentImage = computed(
  () => images.value[selectedImageIndex.value]?.url ?? "",
);

// ============================================
// Price
// ============================================

const formattedPrice = computed(() => {
  const listing = props.listing;
  return listing ? formatMarketplaceListingPrice(listing) : "";
});

// ============================================
// Date
// ============================================

const formattedDate = computed(() => {
  const date = props.listing?.created_at;

  if (!date) {
    return "";
  }

  const parsed = new Date(date);

  return Number.isNaN(parsed.getTime())
    ? ""
    : parsed.toLocaleDateString("en-GB", {
        day: "2-digit",
        month: "short",
        year: "numeric",
      });
});

// ============================================
// Current User
// ============================================

const { data: currentUser, isLoading: isUserLoading } = useQuery({
  queryKey: computed(() => ["auth", "me", authSession.value.version]),
  queryFn: authApi.me,
  enabled: computed(() => !props.readOnly && authSession.value.authenticated),
  retry: false,
});

// ============================================
// My Requests
// ============================================

const {
  data: myRequests,
  isLoading: isRequestsLoading,
  isError: isRequestsError,
} = useMyRequests(undefined, computed(() => !props.readOnly));

// ============================================
// Listing Owner
// ============================================

const isOwner = computed(() => {
  return props.listing?.user?.id === currentUser.value?.id;
});

// ============================================
// Wanted Listing
// ============================================

const isWantedListing = computed(() => {
  return props.listing?.listing_type === "wanted";
});

// ============================================
// Already Requested
// ============================================

const isAlreadyRequested = computed(() => {
  if (!props.listing || !myRequests.value?.data) {
    return false;
  }

  return myRequests.value.data.some((request) => {
    return (
      request.listing?.id === props.listing?.id &&
      ["pending", "accepted"].includes(request.status)
    );
  });
});

// ============================================
// Reset Image Gallery
// ============================================

watch(
  () => props.listing?.id,
  () => {
    selectedImageIndex.value = 0;
  },
);
</script>

<template>
  <BaseModal
    v-if="listing"
    :model-value="modelValue"
    :title="listing.title"
    :manage-focus="readOnly"
    :subtitle="
      (listing.category?.name || 'Marketplace item') +
      ' · ' +
      listing.listing_type
    "
    @update:model-value="emit('update:modelValue', $event)"
  >
    <div v-if="loading" class="request-message" role="status">
      Loading listing details…
    </div>
    <div v-else-if="errorMessage" class="details-load-error">
      <p class="request-message error-message" role="alert">{{ errorMessage }}</p>
      <BaseButton v-if="retryable" variant="outline" size="sm" @click="emit('retry')">
        Retry
      </BaseButton>
    </div>
    <div v-else class="listing-details">
      <!-- ================================= -->
      <!-- IMAGE GALLERY -->
      <!-- ================================= -->

      <div class="details-gallery">
        <div class="main-image">
          <img v-if="currentImage" :src="currentImage" :alt="listing.title" />

          <div
            v-else
            class="image-placeholder"
            aria-label="No listing photo uploaded"
          >
            <span class="placeholder-icon">
              <GraduationCap :size="29" aria-hidden="true" />
            </span>

            <strong>Campus community</strong>

            <span class="placeholder-caption">
              {{
                listing.listing_type === "wanted"
                  ? "Wanted by a student"
                  : "Shared by a student"
              }}
            </span>
          </div>
        </div>

        <!-- Thumbnails -->

        <div
          v-if="images.length > 1"
          class="thumbnail-list"
          aria-label="Listing photos"
        >
          <button
            v-for="(image, index) in images"
            :key="image.id"
            type="button"
            :class="{ active: selectedImageIndex === index }"
            :aria-label="'Show listing photo ' + (index + 1)"
            @click="selectedImageIndex = index"
          >
            <img
              :src="image.url"
              :alt="listing.title + ' photo ' + (index + 1)"
            />
          </button>
        </div>
      </div>

      <!-- ================================= -->
      <!-- LISTING INFORMATION -->
      <!-- ================================= -->

      <section class="details-copy" aria-label="Listing information">
        <div class="price">
          {{ formattedPrice }}
        </div>

        <p class="description">
          {{ listing.description || "No description provided." }}
        </p>

        <dl class="details-list">
          <div>
            <dt>Category</dt>
            <dd>{{ listing.category?.name || "Uncategorized" }}</dd>
          </div>

          <div>
            <dt>Type</dt>
            <dd class="capitalize">{{ listing.listing_type }}</dd>
          </div>

          <div>
            <dt>Condition</dt>
            <dd>{{ listing.condition || "Not specified" }}</dd>
          </div>

          <div>
            <dt>Seller</dt>
            <dd>{{ listing.user?.name || "Unknown seller" }}</dd>
          </div>

          <div v-if="formattedDate">
            <dt>Posted</dt>
            <dd>{{ formattedDate }}</dd>
          </div>
        </dl>
      </section>
      <!-- ACTIONS -->
      <footer v-if="!readOnly" class="details-actions">
        <div class="request-actions">
          <!-- Review Listing: Show Confirm and Cancel -->
          <div v-if="showActions && request" class="review-actions">
            <p class="request-description">
              Please review the updated listing before confirming.
            </p>

            <div class="review-action-buttons">
              <BaseButton
                variant="primary"
                @click="emit('confirm', request.id)"
              >
                Confirm
              </BaseButton>

              <BaseButton variant="outline" @click="emit('cancel')">
                Cancel
              </BaseButton>
            </div>
          </div>

          <!-- Normal Listing Details: Send Request -->
          <template v-else>
            <div v-if="isUserLoading" class="request-message">
              Checking user information...
            </div>

            <div v-else-if="isOwner" class="request-message">
              You are the owner of this listing.
            </div>

            <div
              v-else-if="isWantedListing"
              class="request-message wanted-message"
            >
              <strong>Wanted Post</strong>
              <p>Students cannot send requests to wanted listings.</p>
            </div>

            <div
              v-else-if="isAlreadyRequested"
              class="request-message already-requested"
            >
              <strong>You already have an active request for this item.</strong>
            </div>

            <div v-else-if="isRequestsLoading" class="request-message">
              Checking your requests...
            </div>

            <div
              v-else-if="isRequestsError"
              class="request-message error-message"
            >
              Unable to check your previous requests. Please try again.
            </div>

            <div
              v-else-if="listing.status === 'pending'"
              class="request-form-wrapper"
            >
              <h3>Interested in this item?</h3>
              <p class="request-description">
                Send a request to contact the seller.
              </p>
              <ListingRequestForm :listing-id="listing.id" />
            </div>

            <div v-else class="request-message">
              This listing is not currently accepting requests.
            </div>
          </template>
        </div>
      </footer>
    </div>
  </BaseModal>
</template>

<style scoped>
.listing-details {
  display: grid;
  grid-template-columns: minmax(0, 1.1fr) minmax(240px, 0.9fr);
  gap: 22px;
  align-items: start;
}

.details-gallery {
  min-width: 0;
}

.main-image {
  display: grid;
  height: 360px;
  place-items: center;
  overflow: hidden;
  padding: 12px;
  border: 1px solid var(--line);
  border-radius: 13px;
  background: #f6f6fd;
}

.main-image img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: contain;
  object-position: center;
}

.image-placeholder {
  position: relative;
  display: flex;
  width: 100%;
  min-height: 220px;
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

.image-placeholder::before,
.image-placeholder::after {
  position: absolute;
  width: 105px;
  height: 105px;
  border: 1px solid #e5dcf7;
  border-radius: 50%;
  content: "";
}

.image-placeholder::before {
  top: -65px;
  left: -35px;
}

.image-placeholder::after {
  right: -38px;
  bottom: -72px;
  width: 140px;
  height: 140px;
}

.placeholder-icon {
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

.image-placeholder strong,
.placeholder-caption {
  z-index: 1;
}

.image-placeholder strong {
  font-size: 13px;
  font-weight: 750;
}

.placeholder-caption {
  color: var(--muted);
  font-size: 11px;
}

.thumbnail-list {
  display: flex;
  gap: 8px;
  margin-top: 10px;
  overflow-x: auto;
}

.thumbnail-list button {
  width: 64px;
  height: 64px;
  flex: none;
  padding: 4px;
  border: 1px solid var(--line);
  border-radius: 9px;
  background: #fff;
  cursor: pointer;
}

.thumbnail-list button.active {
  border-color: var(--purple);
  box-shadow: 0 0 0 2px #7246db20;
}

.thumbnail-list img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: contain;
  object-position: center;
}

.details-copy {
  display: grid;
  gap: 15px;
  min-width: 0;
}

.price {
  color: var(--purple);
  font-size: 22px;
  font-weight: 800;
}

.description {
  margin: 0;
  color: var(--text);
  line-height: 1.6;
  overflow-wrap: anywhere;
}

.details-list {
  display: grid;
  gap: 0;
  margin: 0;
  border-top: 1px solid var(--line);
}

.details-list > div {
  display: flex;
  justify-content: space-between;
  gap: 14px;
  padding: 10px 0;
  border-bottom: 1px solid var(--line);
}

.details-list dt {
  color: var(--muted);
  font-size: 13px;
}

.details-list dd {
  margin: 0;
  color: var(--text);
  font-size: 13px;
  font-weight: 650;
  text-align: right;
  overflow-wrap: anywhere;
}

.capitalize {
  text-transform: capitalize;
}

/* ================================= */
/* ACTIONS */
/* ================================= */

.details-actions {
  grid-column: 1 / -1;
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  justify-content: space-between;
  gap: 15px;
  padding-top: 15px;
  border-top: 1px solid var(--line);
}

.request-actions {
  flex: 1;
  min-width: 0;
  width: 100%;
}

.request-form-wrapper {
  display: grid;
  gap: 15px;
  width: 100%;
  max-width: none;
  min-width: 0;
}

.request-form-wrapper h3 {
  margin: 0 0 8px;
  color: var(--text);
  font-size: 16px;
}

.request-description {
  margin: 0 0 12px;
  color: var(--muted);
  font-size: 13px;
}

.request-message {
  padding: 12px;
  border-radius: 9px;
  background: #f8fafc;
  color: var(--muted);
  font-size: 13px;
  line-height: 1.6;
}

.request-message p {
  margin: 6px 0 0;
}

.already-requested {
  border: 1px solid #bbf7d0;
  background: #f0fdf4;
  color: #15803d;
}

.wanted-message {
  border: 1px solid #fde68a;
  background: #fffbeb;
  color: #92400e;
}

.error-message {
  border: 1px solid #fecaca;
  background: #fef2f2;
  color: #b91c1c;
}

/* ================================= */
/* RESPONSIVE */
/* ================================= */

@media (max-width: 680px) {
  .listing-details {
    grid-template-columns: 1fr;
  }

  .main-image {
    height: 250px;
  }

  .main-image img {
    height: 100%;
  }

  .details-actions {
    flex-direction: column;
    align-items: stretch;
  }

  .request-actions {
    min-width: 0;
  }
}
</style>
