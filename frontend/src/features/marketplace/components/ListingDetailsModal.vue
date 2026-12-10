<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useQuery } from "@tanstack/vue-query";
import { GraduationCap } from "@lucide/vue";

import BaseButton from "@/components/ui/BaseButton.vue";
import BaseModal from "@/components/ui/BaseModal.vue";

import type { MarketplaceBrowseTermsSnapshot, MarketplaceListing } from "../types/marketplace";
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
  requestActionPending?: boolean;
  readOnly?: boolean;
  loading?: boolean;
  errorMessage?: string;
  retryable?: boolean;
}>();

const emit = defineEmits<{
  "update:modelValue": [value: boolean];
  confirm: [requestId: number, expectedStateVersion: number];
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

function isReliableBrowseSnapshot(value: unknown): value is MarketplaceBrowseTermsSnapshot {
  if (!value || typeof value !== "object") return false;
  const snapshot = value as Partial<MarketplaceBrowseTermsSnapshot>;
  return Number.isInteger(snapshot.id)
    && Number.isInteger(snapshot.version)
    && typeof snapshot.title === "string"
    && (typeof snapshot.description === "string" || snapshot.description === null)
    && ["sale", "donation", "wanted"].includes(snapshot.listing_type ?? "")
    && (typeof snapshot.price === "string" || snapshot.price === null)
    && Number.isInteger(snapshot.category_id)
    && (snapshot.condition === null || typeof snapshot.condition === "string")
    && Array.isArray(snapshot.images);
}

function displayCondition(value: string | null): string {
  return value ? value.replaceAll("_", " ") : "Not specified";
}

const browseSnapshot = computed(() => {
  const value = props.request?.terms_snapshot?.browse;
  return isReliableBrowseSnapshot(value) ? value : null;
});

const changedFields = computed(() => {
  const snapshot = browseSnapshot.value;
  const listing = props.listing;
  if (!snapshot || !listing) return [];

  const currentImages = [...(listing.images ?? [])].sort(
    (left, right) => left.sort_order - right.sort_order || left.id - right.id,
  );
  const previousImages = [...snapshot.images].sort(
    (left, right) => left.sort_order - right.sort_order || left.id - right.id,
  );
  const changedImages = JSON.stringify(previousImages) !== JSON.stringify(
    currentImages.map(({ id, url, sort_order }) => ({ id, url, sort_order })),
  );
  const categoryName = listing.category?.name || "Uncategorized";
  const previousCategoryName = snapshot.category?.name || `Category ${snapshot.category_id}`;
  const fields = [
    {
      key: "title",
      label: "Title",
      changed: snapshot.title !== listing.title,
      previous: snapshot.title,
      current: listing.title,
    },
    {
      key: "price",
      label: "Price",
      changed: snapshot.price !== listing.price
        && !(snapshot.price !== null && listing.price !== null && Number(snapshot.price) === Number(listing.price)),
      previous: formatMarketplaceListingPrice({ listing_type: snapshot.listing_type, price: snapshot.price }),
      current: formatMarketplaceListingPrice(listing),
    },
    {
      key: "description",
      label: "Description",
      changed: snapshot.description !== listing.description,
      previous: snapshot.description || "No description provided.",
      current: listing.description || "No description provided.",
    },
    {
      key: "category",
      label: "Category",
      changed: snapshot.category_id !== listing.category?.id || previousCategoryName !== categoryName,
      previous: previousCategoryName,
      current: categoryName,
    },
    {
      key: "condition",
      label: "Condition",
      changed: snapshot.condition !== listing.condition,
      previous: displayCondition(snapshot.condition),
      current: displayCondition(listing.condition),
    },
    {
      key: "listing_type",
      label: "Listing type",
      changed: snapshot.listing_type !== listing.listing_type,
      previous: (snapshot.listing_type?.[0]?.toUpperCase() ?? '') + (snapshot.listing_type?.slice(1) ?? ''),
      current: (listing.listing_type?.[0]?.toUpperCase() ?? '') + (listing.listing_type?.slice(1) ?? ''),
    },
    {
      key: "images",
      label: "Images",
      changed: changedImages,
      previousImages,
      currentImages,
    },
  ];

  return fields.filter((field) => field.changed);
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
    :manage-focus="readOnly || Boolean(request)"
    :dismissible="!requestActionPending"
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
            <p class="listing-update-notice" role="status">
              <strong>Listing updated.</strong> Review the latest listing details above.
            </p>
            <section
              v-if="browseSnapshot && changedFields.length"
              class="listing-change-review"
              aria-label="Changed listing details"
            >
              <h3>Changed details</h3>
              <dl>
                <div v-for="field in changedFields" :key="field.key">
                  <dt>{{ field.label }}</dt>
                  <dd v-if="field.key === 'images'" class="image-change-values">
                <div class="image-change-set">
                  <span class="image-change-label">Previous</span>
                  <div v-if="field.previousImages?.length" class="image-change-thumbnails">
                    <template v-for="image in field.previousImages" :key="image.id">
                      <img v-if="image.url" :src="image.url" alt="Previous listing image" />
                      <span v-else>Image preview unavailable</span>
                    </template>
                  </div>
                  <span v-else>No images</span>
                </div>
                <span class="change-arrow" aria-hidden="true">→</span>
                <div class="image-change-set">
                  <span class="image-change-label">Current <span class="updated-label">Updated</span></span>
                  <div v-if="field.currentImages?.length" class="image-change-thumbnails">
                    <img
                      v-for="image in field.currentImages"
                      :key="image.id"
                      :src="image.url"
                      alt="Current listing image"
                    />
                  </div>
                  <span v-else>No images</span>
                </div>
              </dd>
              <dd v-else class="change-values">
                <del class="change-old">{{ field.previous }}</del>
                <span class="change-arrow" aria-hidden="true">→</span>
                <span class="updated-value">
                  <span class="change-new">{{ field.current }}</span>
                  <span class="updated-label">Updated</span>
                </span>
              </dd>
                </div>
              </dl>
            </section>

            <p v-else-if="!browseSnapshot" class="listing-update-notice">
              Field-by-field previous-value comparisons are unavailable
              for this request. Please review the current listing details.
            </p>

            <div class="review-action-buttons">
              <BaseButton variant="danger" :disabled="requestActionPending" @click="emit('cancel')">
                Cancel
              </BaseButton>
              <BaseButton
                variant="primary"
                :disabled="requestActionPending"
                @click="emit('confirm', request.id, request.state_version)"
              >
                {{ requestActionPending ? "Saving…" : "Confirm" }}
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

.listing-update-notice {
  margin: 0 0 12px;
  padding: 10px 12px;
  border: 1px solid #f5d58b;
  border-radius: 9px;
  background: #fffbeb;
  color: #854d0e;
  font-size: 12px;
  line-height: 1.55;
}

.listing-change-review {
  margin: 0 0 14px;
  padding: 12px 14px;
  border: 1px solid #f5d58b;
  border-radius: 10px;
  background: #fffcf2;
}

.listing-change-review h3 {
  margin: 0 0 10px;
  color: #854d0e;
  font-size: 13px;
  font-weight: 700;
}

.listing-change-review dl {
  display: grid;
  gap: 10px;
  margin: 0;
}

.listing-change-review > dl > div {
  display: grid;
  gap: 6px;
}

.listing-change-review dt {
  color: #6b7280;
  font-size: 12px;
  font-weight: 700;
}

.listing-change-review dd {
  margin: 0;
  color: #172244;
  font-size: 13px;
  line-height: 1.55;
}

.change-values {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 10px;
}

.change-old {
  color: #6b7280;
  overflow-wrap: anywhere;
}

.change-arrow {
  color: #a16207;
  font-weight: 700;
  flex: none;
}

.updated-value {
  display: inline-flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  min-width: 0;
}

.change-new {
  color: #172244;
  font-weight: 600;
  text-decoration: underline;
  text-underline-offset: 2px;
  overflow-wrap: anywhere;
}

.updated-label {
  display: inline-flex;
  align-items: center;
  padding: 2px 8px;
  border-radius: 999px;
  background: #fef3c7;
  color: #92400e;
  font-size: 11px;
  font-weight: 700;
  text-decoration: none;
  white-space: nowrap;
}

.image-change-values {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: 10px 14px;
}

.image-change-set {
  display: grid;
  gap: 6px;
  min-width: min(180px, 100%);
}

.image-change-label {
  display: inline-flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  color: #6b7280;
  font-size: 12px;
  font-weight: 600;
}

.image-change-thumbnails {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.image-change-thumbnails img {
  width: 56px;
  height: 56px;
  object-fit: cover;
  border-radius: 8px;
  border: 1px solid #e5e7eb;
  background: #fff;
}

.review-action-buttons {
  display: flex;
  justify-content: flex-end;
  align-items: center;
  flex-wrap: wrap;
  gap: 10px;
}

.review-action-buttons :deep(.base-button) {
  min-height: 40px;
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

  .review-action-buttons {
    width: 100%;
  }
}
</style>
