<script setup lang="ts">
import { useRoute, useRouter, type RouteLocationRaw } from "vue-router";
import { computed, ref, watch } from "vue";
import { useQuery } from "@tanstack/vue-query";
import { isAxiosError } from "axios";
import { Pencil, Trash2 } from "@lucide/vue";

import BaseBackButton from "@/components/ui/BaseBackButton.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import { requestConfirmation } from "@/composables/useConfirmationDialog";
import { useToast } from "@/composables/useToast";

import {
  useMarketplaceListing,
  useMyRequests,
  useDeleteListing,
} from "../composables/useMarketplace";

import { authApi } from "../../../modules/auth/api/authApi";
import { authSession } from "../../../modules/auth/authToken";

import ListingImagePlaceholder from "../components/ListingImagePlaceholder.vue";
import ListingRequestForm from "../components/ListingRequestForm.vue";
import { formatMarketplaceCondition } from "../utils/formatMarketplaceCondition";
import {
  listingManagementRestriction,
  transactionError,
} from "../utils/marketplaceTransactionMessages";

// ============================================
// Router
// ============================================

const route = useRoute();
const router = useRouter();

const toast = useToast();
const closeListingMutation = useDeleteListing();

const NOT_FOUND_LOCATION: RouteLocationRaw = { path: "/404" };

const listingId = computed<number | null>(() => {
  const rawId = Array.isArray(route.params.id)
    ? route.params.id[0]
    : route.params.id;
  if (typeof rawId !== "string" || !/^[1-9]\d*$/.test(rawId)) return null;

  const parsedId = Number(rawId);
  return Number.isSafeInteger(parsedId) ? parsedId : null;
});

const hasHistoryOrigin = computed(() => {
  if (route.name !== "marketplace-detail") return false;
  const back = router.options.history.state.back;
  if (typeof back !== "string" || !back.startsWith("/seller/requests?")) return false;

  const origin = router.resolve(back);
  return origin.name === "seller-requests-list" && (origin.query.tab === "requests" || origin.query.tab === "offers");
});

// ============================================
// Marketplace Listing
// ============================================

const {
  data: listingResponse,
  isLoading,
  isError,
  error,
  refetch,
} = useMarketplaceListing(computed(() => listingId.value ?? 0));

// Never render a cached or mismatched listing for an invalid route id.
const listing = computed(() => {
  const requestedId = listingId.value;
  const loadedListing = listingResponse.value;

  if (requestedId === null || !loadedListing || loadedListing.id !== requestedId) {
    return undefined;
  }

  return loadedListing;
});

const isListingNotFound = computed(() => {
  if (listingId.value === null) return true;
  if (isLoading.value) return false;
  if (isError.value) {
    return isAxiosError(error.value) && error.value.response?.status === 404;
  }

  // A successful response must contain the exact listing that was requested.
  return !listing.value;
});

watch(
  isListingNotFound,
  (notFound) => {
    if (notFound) void router.replace(NOT_FOUND_LOCATION);
  },
  { immediate: true },
);

// ============================================
// Current User
// ============================================

const { data: currentUser, isLoading: isUserLoading } = useQuery({
  queryKey: computed(() => ["auth", "me", authSession.value.version]),
  queryFn: authApi.me,
  enabled: computed(() => authSession.value.authenticated),
  retry: false,
});

// ============================================
// My Requests
// ============================================

const {
  data: myRequests,
  isLoading: isRequestsLoading,
  isError: isRequestsError,
} = useMyRequests();

// ============================================
// Computed Properties
// ============================================

// Check listing owner
const isOwner = computed(() => {
  return Boolean(
    currentUser.value && listing.value?.user?.id === currentUser.value.id,
  );
});

// Listing management restriction
const managementRestriction = computed(() => {
  return listing.value
    ? listingManagementRestriction(listing.value.status)
    : "";
});

// Check wanted listing
const isWantedListing = computed(() => {
  return listing.value?.listing_type === "wanted";
});

// Check whether current user already requested this listing
const isAlreadyRequested = computed(() => {
  if (!listing.value || !myRequests.value?.data) {
    return false;
  }

  const currentListingId = listing.value.id;

  return myRequests.value.data.some((request) => {
    return (
      request.listing?.id === currentListingId &&
      ["pending", "accepted"].includes(request.status)
    );
  });
});

// ============================================
// Image Gallery
// ============================================

const selectedImage = ref(0);
const imageFailed = ref(false);

const images = computed(() => {
  return listing.value?.images ?? [];
});

const currentImage = computed(() => {
  return images.value[selectedImage.value]?.url ?? "";
});

watch(listingId, () => { selectedImage.value = 0; });
watch(currentImage, () => { imageFailed.value = false; });

const conditionLabel = computed(() => listing.value?.condition
  ? formatMarketplaceCondition(listing.value.condition) : "Condition not specified");

// ============================================
// Price
// ============================================

const formattedPrice = computed(() => {
  if (listing.value?.listing_type === "wanted") {
    return "Open to offers";
  }

  if (listing.value?.listing_type === "donation") {
    return "Free";
  }

  if (listing.value?.price === null || listing.value?.price === undefined) {
    return "Contact for price";
  }

  const price = Number(listing.value.price);

  if (Number.isNaN(price)) {
    return "Contact for price";
  }

  return `${new Intl.NumberFormat("en-US").format(price)} MMK`;
});

// ============================================
// Error Message
// ============================================

const errorMessage = computed(() => {
  if (error.value instanceof Error) {
    return error.value.message;
  }

  return "Unable to load listing details.";
});

// ============================================
// Actions
// ============================================

function goToEdit() {
  if (
    !isOwner.value ||
    managementRestriction.value ||
    closeListingMutation.isPending.value
  ) {
    return;
  }

  router.push({
    name: "marketplace-edit",
    params: { id: listingId.value },
  });
}

async function deleteListing() {
  const listingToClose = listing.value;

  if (
    !listingToClose ||
    !isOwner.value ||
    managementRestriction.value ||
    closeListingMutation.isPending.value
  ) {
    return;
  }

  const session = authSession.value.version;

  const confirmed = await requestConfirmation({
    title: "Close marketplace item?",
    message: `Close "${listingToClose.title}"? Existing request history will be kept.`,
    confirmLabel: "Close item",
  });

  if (
    !confirmed ||
    session !== authSession.value.version ||
    listingId.value !== listingToClose.id ||
    closeListingMutation.isPending.value
  ) {
    return;
  }

  closeListingMutation.mutate(listingToClose.id, {
    onSuccess: () => {
      if (session === authSession.value.version) {
        toast.success("Marketplace listing closed.");
      }
    },

    onError: (error) => {
      if (session !== authSession.value.version) {
        return;
      }

      const feedback = transactionError(
        error,
        false,
        undefined,
        "Unable to close the listing. Please try again.",
      );

      toast.error(feedback.text);

      if (feedback.refresh) {
        void refetch();
      }
    },
  });
}
</script>

<template>
  <main class="detail-page">
    <!-- Back Button -->
    <BaseBackButton
      class="back-button"
      to="/marketplace"
      :use-history="hasHistoryOrigin"
      :label="hasHistoryOrigin ? 'Back to My Posts' : 'Back to Explore Marketplace'"
    />

    <!-- Loading -->
    <section v-if="isLoading" class="state-container">
      <div class="spinner"></div>
      <h3>Loading listing details...</h3>
    </section>

    <!-- Error -->
    <section v-else-if="isError" class="state-container">
      <h3>Unable to load listing</h3>
      <p>{{ errorMessage }}</p>

      <button type="button" @click="refetch()">Try Again</button>
    </section>

    <!-- Listing Detail -->
    <template v-else-if="listing">
      <div class="detail-layout">
        <!-- Image Gallery -->
        <section class="gallery-section">
          <div class="main-image">
            <img v-if="currentImage && !imageFailed" :src="currentImage" :alt="listing.title" @error="imageFailed = true" />

            <ListingImagePlaceholder v-else :listing-type="listing.listing_type" detail />
          </div>

          <!-- Thumbnails -->
          <div v-if="images.length > 1" class="thumbnail-list">
            <button
              v-for="(image, index) in images"
              :key="image.id"
              type="button"
              :class="['thumbnail-button', { active: selectedImage === index }]"
              :aria-label="`View image ${index + 1}`"
              :aria-pressed="selectedImage === index"
              @click="selectedImage = index"
            >
              <img :src="image.url" :alt="`Image ${index + 1}`" />
            </button>
          </div>
        </section>

        <!-- Listing Information -->
        <section class="information-section">
          <div class="category-label">
            {{ listing.category?.name || "Uncategorized" }}
          </div>

          <h1>{{ listing.title }}</h1>

          <div class="price">
            {{ formattedPrice }}
          </div>

          <!-- Listing Meta -->
          <div class="listing-meta">
            <span>{{ listing.listing_type === 'wanted' ? 'Needed' : listing.listing_type }}</span>

            <span>
              {{ conditionLabel }}
            </span>

            <span>{{ listing.status }}</span>
          </div>

          <div class="divider"></div>

          <h2>Description</h2>

          <p class="description">
            {{ listing.description || "No description available." }}
          </p>

          <!-- Seller Information -->
          <div class="seller-information">
            <div class="seller-avatar">
              {{ (listing.user?.name || "M").charAt(0).toUpperCase() }}
            </div>

            <div>
              <span class="seller-label">Posted by</span>

              <strong>
                {{ listing.user?.name || "Marketplace member" }}
              </strong>
            </div>
          </div>

          <!-- ================================= -->
          <!-- OWNER ACTIONS -->
          <!-- ================================= -->

          <div v-if="isOwner" class="owner-actions">
            <BaseButton
              type="button"
              variant="ghost"
              size="sm"
              :disabled="
                Boolean(managementRestriction) ||
                closeListingMutation.isPending.value ||
                listing.status === 'sold'
              "
              :aria-description="managementRestriction || undefined"
              :title="
                listing.status === 'sold'
                  ? 'Sold listings cannot be edited'
                  : managementRestriction || 'Edit listing'
              "
              @click="goToEdit"
            >
              <Pencil :size="15" aria-hidden="true" />
              Edit Listing
            </BaseButton>

            <BaseButton
              type="button"
              variant="danger"
              size="sm"
              :disabled="
                Boolean(managementRestriction) ||
                closeListingMutation.isPending.value
              "
              :aria-description="managementRestriction || undefined"
              :title="managementRestriction || 'Close item'"
              @click="deleteListing"
            >
              <Trash2 :size="15" aria-hidden="true" />
              {{
                closeListingMutation.isPending.value
                  ? "Closing…"
                  : "Close Item"
              }}
            </BaseButton>
          </div>

          <!-- ================================= -->
          <!-- STUDENT REQUEST SECTION -->
          <!-- ================================= -->

          <template v-else>
            <!-- Checking current user -->
            <div v-if="isUserLoading" class="unavailable-message">
              Checking user information...
            </div>

            <!-- Wanted Listing -->
            <div
              v-else-if="isWantedListing"
              class="unavailable-message wanted-message"
            >
              <strong>Needed Post</strong>

              <p>
                This is a needed post. Students cannot send requests to needed
                listings.
              </p>
            </div>

            <!-- Already Requested -->
            <div
              v-else-if="isAlreadyRequested"
              class="already-requested-message"
            >
              <strong>
                You already have an active request for this item.
              </strong>
            </div>

            <!-- Checking Request -->
            <div v-else-if="isRequestsLoading" class="unavailable-message">
              Checking your request...
            </div>

            <!-- Failed to Load Requests -->
            <div
              v-else-if="isRequestsError"
              class="unavailable-message error-message"
            >
              Unable to check your previous requests. Please refresh the page
              and try again.
            </div>

            <!-- Listing Accepting Requests -->
            <div
              v-else-if="listing.status === 'pending'"
              class="request-section"
            >
              <h2>Interested in this item?</h2>

              <p>Send a request to contact the seller.</p>

              <ListingRequestForm :listing-id="listing.id" />
            </div>

            <!-- Listing Unavailable -->
            <div v-else class="unavailable-message">
              This item is not currently accepting requests. (or) This post is deleted !
            </div>
          </template>
        </section>
      </div>
    </template>
  </main>
</template>

<style scoped>
.detail-page {
  max-width: 1250px;
  margin: 0 auto;
  padding: 30px;
}

/* Back Button */

.back-button {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 25px;
  padding: 10px 15px;
  border: 1px solid var(--line);
  border-radius: 8px;
  background: #ffffff;
  color: #475569;
  font-size: 13px;
  text-decoration: none;
  cursor: pointer;
}

.back-button:hover {
  border-color: #818cf8;
  color: var(--purple);
}

/* Layout */

.detail-layout {
  display: grid;
  grid-template-columns: minmax(0, 1.1fr) minmax(0, 0.9fr);
  gap: 40px;
}

.gallery-section {
  min-width: 0;
}

.information-section {
  min-width: 0;
}

/* Main Image */

.main-image {
  display: flex;
  align-items: center;
  justify-content: center;
  height: 430px;
  overflow: hidden;
  border-radius: 16px;
  background: #f1f5f9;
}

.main-image img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: contain;
  object-position: center;
}

/* Thumbnails */

.thumbnail-list {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  margin-top: 15px;
}

.thumbnail-button {
  display: grid;
  width: 75px;
  height: 75px;
  place-items: center;
  overflow: hidden;
  padding: 3px;
  border: 2px solid transparent;
  border-radius: 9px;
  background: #f1f5f9;
  cursor: pointer;
}

.thumbnail-button.active {
  border-color: var(--purple);
}

.thumbnail-button img {
  display: block;
  width: 100%;
  height: 100%;
  border-radius: 5px;
  object-fit: contain;
  object-position: center;
}

/* Listing Information */

.category-label {
  margin-bottom: 12px;
  color: var(--purple);
  font-size: 12px;
  font-weight: 800;
  text-transform: uppercase;
}

.information-section h1 {
  margin: 0 0 15px;
  color: var(--text);
  font-size: 29px;
  line-height: 1.3;
}

.price {
  margin-bottom: 18px;
  color: var(--purple);
  font-size: 25px;
  font-weight: 800;
}

/* Meta */

.listing-meta {
  display: flex;
  flex-wrap: wrap;
  gap: 9px;
}

.listing-meta span {
  padding: 6px 10px;
  border-radius: 20px;
  background: #f1f5f9;
  color: #475569;
  font-size: 11px;
  text-transform: capitalize;
}

.divider {
  height: 1px;
  margin: 25px 0;
  background: var(--line);
}

.information-section h2 {
  margin: 0 0 12px;
  color: var(--text);
  font-size: 17px;
}

/* Description */

.description {
  color: var(--muted);
  font-size: 14px;
  line-height: 1.8;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}

/* Seller */

.seller-information {
  display: flex;
  align-items: center;
  gap: 12px;
  margin: 25px 0;
  padding: 15px;
  border: 1px solid var(--line);
  border-radius: 12px;
}

.seller-avatar {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 45px;
  height: 45px;
  border-radius: 50%;
  background: #f2eeff;
  color: var(--purple);
  font-weight: 800;
}

.seller-information > div:last-child {
  display: flex;
  flex-direction: column;
  gap: 5px;
}

.seller-label {
  color: var(--muted);
  font-size: 11px;
}

.seller-information strong {
  color: var(--text);
  font-size: 13px;
}

/* Owner Actions */

.owner-actions {
  display: flex;
  gap: 10px;
  margin-top: 20px;
}

.owner-actions > * {
  flex: 1;
  min-width: 0;
}

.owner-actions .base-button:disabled {
  border: 1px solid #ded9e9;
  background: #f3f0f7;
  color: #585266;
  opacity: 1;
}

/* Request Section */

.request-section {
  margin-top: 25px;
}

.request-section > p {
  margin: 0 0 15px;
  color: var(--muted);
  font-size: 13px;
}

/* Already Requested */

.already-requested-message {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin-top: 20px;
  padding: 16px;
  border: 1px solid #bbf7d0;
  border-radius: 10px;
  background: #f0fdf4;
  color: #15803d;
  font-size: 13px;
}

.already-requested-message span {
  color: var(--muted);
}

/* Unavailable */

.unavailable-message {
  margin-top: 20px;
  padding: 15px;
  border-radius: 9px;
  background: #f8fafc;
  color: var(--muted);
  font-size: 13px;
  line-height: 1.7;
}

.wanted-message {
  border: 1px solid #fde68a;
  background: #fffbeb;
  color: #92400e;
}

.wanted-message p {
  margin: 6px 0 0;
}

.error-message {
  border: 1px solid #fecaca;
  background: #fef2f2;
  color: #b91c1c;
}

/* Loading / Error */

.state-container {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  min-height: 300px;
  text-align: center;
}

.state-container p {
  color: var(--muted);
  font-size: 13px;
}

.state-container button {
  padding: 10px 18px;
  border: none;
  border-radius: 8px;
  background: var(--purple);
  color: white;
  cursor: pointer;
}

.spinner {
  width: 35px;
  height: 35px;
  border: 3px solid #e0e7ff;
  border-top-color: var(--purple);
  border-radius: 50%;
  animation: spin 0.8s linear infinite;
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}

/* Responsive */

@media (max-width: 800px) {
  .detail-page {
    padding: 18px;
  }

  .detail-layout {
    grid-template-columns: 1fr;
    gap: 25px;
  }

  .main-image {
    height: 330px;
  }

  .information-section h1 {
    font-size: 24px;
  }
}

@media (max-width: 480px) {
  .owner-actions {
    flex-direction: column;
  }

  .main-image {
    height: 260px;
  }
}
</style>
