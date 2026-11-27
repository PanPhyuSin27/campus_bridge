
<script setup lang="ts">
import { computed, ref } from "vue";
import { ClipboardList, Search } from "@lucide/vue";
import { RouterLink } from "vue-router";
import { useToast } from "@/composables/useToast";
import PageHero from "@/components/layout/PageHero.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseEmptyState from "@/components/ui/BaseEmptyState.vue";

import {
  useMyRequests,
  useCancelListingRequest,
  useConfirmListingRequest,
} from "../composables/useMarketplace";

import type {
  ListingRequest,
  MarketplaceListing,
} from "../types/marketplace";

import ListingDetailsModal from "../components/ListingDetailsModal.vue";

const { data: requestsResponse, isLoading, isError, error } = useMyRequests();

const cancelMutation = useCancelListingRequest();
const confirmRequestMutation = useConfirmListingRequest();
const toast = useToast();

const requests = computed(() => requestsResponse.value?.data ?? []);

const searchQuery = ref("");

const selectedListing = ref<MarketplaceListing | null>(null);
const showListingDetails = ref(false);

function openListingDetails(listing: MarketplaceListing) {
  selectedListing.value = listing;
  showListingDetails.value = true;
}

const filteredRequests = computed(() => {
  const query = searchQuery.value.trim().toLowerCase();

  if (!query) return requests.value;

  return requests.value.filter((request) => {
    return [
      request.id,
      request.listing.title,
      request.listing.listing_type,
      request.status,
      request.message,
      request.seller_message,
    ]
      .filter(Boolean)
      .some((value) => String(value).toLowerCase().includes(query));
  });
});

function formatPrice(
  price: string | number | null,
  listingType: "sale" | "donation" | "wanted",
): string {
  if (listingType === "donation") return "Free";
  if (listingType === "wanted") return "Open to offers";
  if (price === null || price === "") {
    return "Contact for price";
  }

  return `${Number(price).toLocaleString("en-US")} MMK`;
}

function formatDate(date: string): string {
  return new Date(date).toLocaleDateString("en-GB", {
    day: "2-digit",
    month: "short",
    year: "numeric",
  });
}

function formatDateTime(date: string | null | undefined): string {
  if (!date) return "Not scheduled";

  const parsedDate = new Date(date);

  if (Number.isNaN(parsedDate.getTime())) {
    return "Invalid date";
  }

  return parsedDate.toLocaleString("en-GB", {
    day: "2-digit",
    month: "short",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
    hour12: true,
  });
}

function formatStatus(status: string): string {
  return status.charAt(0).toUpperCase() + status.slice(1);
}

function cancelRequest(request: ListingRequest) {
  if (request.status !== "pending") return;

  const confirmed = window.confirm(
    `Are you sure you want to cancel your request for "${request.listing.title}"?`,
  );

  if (!confirmed) return;

  cancelMutation.mutate(request.id, {
    onSuccess: () => toast.success("Marketplace request cancelled."),
    onError: () => toast.error("The marketplace request could not be cancelled."),
  });
}

function handleConfirmRequest(requestId: number) {
  confirmRequestMutation.mutate(requestId);
}
</script>

<template>
  <main class="my-requests-page">
    <PageHero
      eyebrow="CAMPUS MARKETPLACE"
      title="My requests"
      title-id="my-marketplace-requests-title"
      description="Manage the requests you have sent to other students."
      :icon="ClipboardList"
    />

    <!-- Table Toolbar -->
    <div class="table-toolbar">
      <div class="toolbar-right">
        <!-- Search -->
        <div class="search-wrapper">
          <Search :size="18" class="search-icon" />

          <input
            v-model="searchQuery"
            type="text"
            class="search-input"
            placeholder="Search requests..."
          />

          <button
            v-if="searchQuery"
            type="button"
            class="clear-search"
            @click="searchQuery = ''"
          >
            Clear
          </button>
        </div>

        <!-- Total Requests -->
        <div class="total-count">
          <ClipboardList :size="18" />
          <span>{{ requests.length }} requests</span>
        </div>
      </div>
    </div>

    <!-- Loading -->
    <div v-if="isLoading" class="state-message">
      Loading your requests...
    </div>

    <!-- Error -->
    <div v-else-if="isError" class="state-message error">
      {{ error?.message || "Failed to load your requests." }}
    </div>

    <!-- Empty -->
    <BaseEmptyState
      v-else-if="requests.length === 0"
      title="No requests yet"
      description="You haven't sent any listing requests yet. Explore the marketplace and find something you need."
    >
      <template #icon>
        <ClipboardList :size="30" />
      </template>

      <template #action>
        <RouterLink :to="{ name: 'marketplace' }" custom v-slot="{ navigate }">
          <BaseButton @click="navigate">
            Explore Marketplace
          </BaseButton>
        </RouterLink>
      </template>
    </BaseEmptyState>

    <!-- Requests Table -->
    <section v-else class="requests-table-container">
      <div class="table-wrapper">
        <table class="requests-table">
          <thead>
            <tr>
              <th>Request</th>
              <th>Listing</th>
              <th>Type</th>
              <th>Price</th>
              <th>Status</th>
              <th>Requested Date</th>
              <th>Actions</th>
            </tr>
          </thead>

          <tbody>
            <!-- No Search Results -->
            <tr v-if="filteredRequests.length === 0">
              <td colspan="7" class="no-results">
                <div class="no-results-content">
                  <Search :size="25" />

                  <span>No matching requests found.</span>

                  <button
                    type="button"
                    class="clear-search-button"
                    @click="searchQuery = ''"
                  >
                    Clear search
                  </button>
                </div>
              </td>
            </tr>

            <tr v-for="request in filteredRequests" :key="request.id">
              <!-- Request ID -->
              <td class="request-id-cell">
                <span class="request-id">
                  #{{ request.id }}
                </span>
              </td>

              <!-- Listing -->
              <td class="listing-cell">
                <RouterLink
                  :to="`/marketplace/${request.listing.id}`"
                  class="listing-title-link"
                >
                  {{ request.listing.title }}
                </RouterLink>

                <div class="request-message">
                  {{ request.message || "No message provided." }}
                </div>

                <details
                  v-if="request.seller_message"
                  class="seller-message-accordion"
                >
                  <summary>
                    Message from Seller
                  </summary>

                  <div class="seller-message-content">
                    {{ request.seller_message }}
                  </div>
                </details>

                <!-- Listing Updated Confirmation -->
                <div
                  v-if="request.status === 'pending' && !request.confirmation"
                  class="confirmation-panel"
                >
                  <h4>Listing Updated</h4>

                  <p>
                    The seller has updated this listing.
                    Please review the updated post and confirm
                    if you are still interested.
                  </p>

                  <RouterLink
                    :to="`/marketplace/${request.listing.id}`"
                    class="review-listing-button"
                  >
                    Review Listing
                  </RouterLink>

                  <button
                    type="button"
                    class="confirm-button"
                    :disabled="confirmRequestMutation.isPending.value"
                    @click="handleConfirmRequest(request.id)"
                  >
                    {{
                      confirmRequestMutation.isPending.value
                        ? "Confirming..."
                        : "Confirm Updated Listing"
                    }}
                  </button>
                </div>

                <div
                  v-else-if="request.status === 'pending' && request.confirmation"
                  class="confirmation-success"
                >
                  You confirmed this listing.
                </div>
              </td>

              <!-- Listing Type -->
              <td>
                <span class="listing-type">
                  {{ request.listing.listing_type }}
                </span>
              </td>

              <!-- Price -->
              <td class="price-cell">
                {{
                  formatPrice(
                    request.listing.price,
                    request.listing.listing_type,
                  )
                }}
              </td>

              <!-- Status -->
              <td>
                <span
                  :class="[
                    'status-badge',
                    `status-${request.status}`,
                  ]"
                >
                  {{ formatStatus(request.status) }}
                </span>
              </td>

              <!-- Requested Date -->
              <td class="date-cell">
                {{ formatDate(request.created_at) }}
              </td>

              <!-- Actions -->
              <td class="actions-cell">
                <button
                  type="button"
                  class="view-button"
                  @click="openListingDetails(request.listing)"
                >
                  View Listing
                </button>

                <button
                  v-if="request.status === 'pending'"
                  type="button"
                  class="cancel-button"
                  :disabled="cancelMutation.isPending.value"
                  @click="cancelRequest(request)"
                >
                  {{
                    cancelMutation.isPending.value
                      ? "Cancelling..."
                      : "Cancel"
                  }}
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Accepted Request Meeting Information -->
      <div
        v-for="request in requests.filter(
          (item) => item.status === 'accepted',
        )"
        :key="`schedule-${request.id}`"
        class="schedule-panel"
      >
        <div class="schedule-heading">
          <div>
            <span class="schedule-label">
              SELLER SCHEDULE
            </span>

            <h3>
              {{ request.listing.title }}
            </h3>

            <p class="schedule-request-id">
              Request #{{ request.id }}
            </p>
          </div>

          <span class="schedule-confirmed">
            Scheduled
          </span>
        </div>

        <div class="schedule-details">
          <!-- Seller Phone -->
          <div class="schedule-item">
            <span class="detail-label">
              Seller Phone
            </span>

            <a
              v-if="request.seller_phone"
              :href="`tel:${request.seller_phone}`"
              class="detail-value phone-link"
            >
              {{ request.seller_phone }}
            </a>

            <span v-else class="detail-value">
              Not provided
            </span>
          </div>

          <!-- Campus Location -->
          <div class="schedule-item">
            <span class="detail-label">
              Meeting Location
            </span>

            <span class="detail-value">
              {{
                request.campus_location?.display_name ||
                request.campus_location?.name ||
                "Not provided"
              }}
            </span>
          </div>

          <!-- Meeting Date -->
          <div class="schedule-item">
            <span class="detail-label">
              Meeting Date & Time
            </span>

            <span class="detail-value">
              {{ formatDateTime(request.meeting_at) }}
            </span>
          </div>
        </div>

        <p class="schedule-notice">
          Your request has been accepted.
          Please contact the seller if you need to discuss
          the meeting details.
        </p>

        <!-- Completed / Sold -->
        <div
          v-if="request.listing.status === 'sold'"
          class="completed-notice"
        >
          This listing has been marked as completed.
        </div>
      </div>
    </section>

    <!-- Listing Details Modal -->
    <ListingDetailsModal
      v-model="showListingDetails"
      :listing="selectedListing"
    />
  </main>
</template>

<style scoped>
/* ============================================
   Main Page
============================================ */

.my-requests-page {
  display: grid;
  gap: 22px;
  width: 100%;
  max-width: 1100px;
  margin: 0 auto;
}

/* ============================================
   Table Toolbar
============================================ */

.table-toolbar {
  display: flex;
  justify-content: flex-end;
  align-items: center;
  width: 100%;
}

.toolbar-right {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 12px;
  width: fit-content;
  max-width: 100%;
}

.total-count {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  width: fit-content;
  padding: 10px 14px;
  border-radius: 10px;
  border: 1px solid #e8e7f0;
  background: #f6f6fd;
  color: #6c2dea;
  font-size: 13px;
  font-weight: 600;
  white-space: nowrap;
}

.search-wrapper {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 320px;
  max-width: 100%;
  padding: 10px 13px;
  border: 1px solid #e8e7f0;
  border-radius: 10px;
  background: #fff;
  transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.search-wrapper:focus-within {
  border-color: #8f50f8;
  box-shadow: 0 0 0 3px rgba(108, 45, 234, 0.08);
}

.search-icon {
  flex-shrink: 0;
  color: #9292a8;
}

.search-input {
  width: 100%;
  min-width: 0;
  border: none;
  outline: none;
  background: transparent;
  color: #101132;
  font-size: 13px;
}

.search-input::placeholder {
  color: #a1a1b5;
}

.clear-search {
  flex-shrink: 0;
  border: none;
  background: transparent;
  color: #6c2dea;
  font-size: 12px;
  font-weight: 650;
  cursor: pointer;
}

.clear-search:hover {
  color: #4e1db8;
}

/* ============================================
   Table
============================================ */

.requests-header {
  display: flex;
  justify-content: flex-end;
}

.requests-table-container {
  display: grid;
  gap: 24px;
  width: 100%;
  min-width: 0;
}

.table-wrapper {
  width: 100%;
  overflow-x: auto;
  border: 1px solid #e8e7f0;
  border-radius: 15px;
  background: #fff;
  box-shadow: 0 4px 15px rgba(16, 17, 50, 0.04);
}

.requests-table {
  width: 100%;
  border-collapse: collapse;
  min-width: 950px;
}

.requests-table thead {
  background: #f8f6ff;
}

.requests-table th {
  padding: 16px;
  border-bottom: 1px solid #e8e7f0;
  color: #101132;
  font-size: 13px;
  font-weight: 750;
  text-align: left;
  white-space: nowrap;
}

.requests-table td {
  padding: 18px 16px;
  border-bottom: 1px solid #eeebf5;
  color: #44445a;
  font-size: 13px;
  vertical-align: top;
}

.requests-table tbody tr:last-child td {
  border-bottom: none;
}

.requests-table tbody tr {
  transition: background 0.2s ease;
}

.requests-table tbody tr:hover {
  background: #fcfbff;
}

/* ============================================
   Request Information
============================================ */

.request-id-cell {
  white-space: nowrap;
}

.request-id {
  display: inline-flex;
  align-items: center;
  padding: 6px 9px;
  border-radius: 7px;
  background: #f4efff;
  color: #6c2dea;
  font-size: 12px;
  font-weight: 750;
}

.listing-cell {
  min-width: 240px;
  max-width: 350px;
}

.listing-title-link {
  color: #101132;
  font-size: 14px;
  font-weight: 750;
  line-height: 1.6;
  text-decoration: none;
  overflow-wrap: anywhere;
  transition: color 0.2s ease;
}

.listing-title-link:hover {
  color: #6c2dea;
}

.request-message {
  margin-top: 8px;
  color: #77778e;
  font-size: 12px;
  line-height: 1.7;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}

/* ============================================
   Listing Type and Price
============================================ */

.listing-type {
  display: inline-flex;
  width: fit-content;
  padding: 6px 10px;
  border-radius: 7px;
  background: #f5f3ff;
  color: #6c2dea;
  font-size: 12px;
  font-weight: 650;
  text-transform: capitalize;
}

.price-cell {
  color: #6c2dea !important;
  font-weight: 750;
  white-space: nowrap;
}

/* ============================================
   Status
============================================ */

.status-badge {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 7px 12px;
  border-radius: 20px;
  font-size: 12px;
  font-weight: 750;
  text-transform: capitalize;
  white-space: nowrap;
}

.status-pending {
  border: 1px solid #fde2a3;
  background: #fff8e8;
  color: #a16207;
}

.status-accepted {
  border: 1px solid #bbf7d0;
  background: #f0fdf4;
  color: #15803d;
}

.status-rejected {
  border: 1px solid #fecaca;
  background: #fef2f2;
  color: #b91c1c;
}

.status-cancelled {
  border: 1px solid #e5e7eb;
  background: #f9fafb;
  color: #6b7280;
}

/* ============================================
   Date
============================================ */

.date-cell {
  min-width: 110px;
  color: #8b8ba3 !important;
  line-height: 1.7;
  white-space: nowrap;
}

/* ============================================
   Actions
============================================ */

.actions-cell {
  display: flex;
  flex-direction: column;
  gap: 9px;
  min-width: 120px;
}

.view-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 9px 12px;
  border: 1px solid #d7c7ff;
  border-radius: 8px;
  background: #faf8ff;
  color: #6c2dea;
  font-size: 12px;
  font-weight: 700;
  text-decoration: none;
  cursor: pointer;
  transition: all 0.2s ease;
}

.view-button:hover {
  border-color: #6c2dea;
  background: #6c2dea;
  color: #fff;
}

.cancel-button {
  padding: 9px 12px;
  border: 1px solid #fecaca;
  border-radius: 8px;
  background: #fff;
  color: #dc2626;
  font-size: 12px;
  font-weight: 650;
  cursor: pointer;
  transition: all 0.2s ease;
}

.cancel-button:hover:not(:disabled) {
  border-color: #dc2626;
  background: #dc2626;
  color: #fff;
}

.cancel-button:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

/* ============================================
   No Search Results
============================================ */

.no-results {
  padding: 40px 20px !important;
  text-align: center;
}

.no-results-content {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 12px;
  color: #8b8ba3;
}

.no-results-content svg {
  color: #a78bfa;
}

.clear-search-button {
  padding: 8px 14px;
  border: 1px solid #d7c7ff;
  border-radius: 8px;
  background: #faf8ff;
  color: #6c2dea;
  font-size: 12px;
  font-weight: 650;
  cursor: pointer;
  transition: all 0.2s ease;
}

.clear-search-button:hover {
  background: #6c2dea;
  color: #fff;
}

/* ============================================
   Buyer Confirmation
============================================ */

.confirmation-panel {
  display: grid;
  gap: 10px;
  margin-top: 14px;
  padding: 14px;
  border: 1px solid #f5d58b;
  border-radius: 10px;
  background: #fffbeb;
}

.confirmation-panel h4 {
  margin: 0;
  color: #92400e;
  font-size: 13px;
  font-weight: 750;
}

.confirmation-panel p {
  margin: 0;
  color: #92400e;
  font-size: 12px;
  line-height: 1.7;
}

.review-listing-button {
  display: inline-flex;
  width: fit-content;
  align-items: center;
  justify-content: center;
  padding: 9px 12px;
  border: 1px solid #d97706;
  border-radius: 8px;
  background: #fff;
  color: #92400e;
  font-size: 12px;
  font-weight: 650;
  text-decoration: none;
  transition: all 0.2s ease;
}

.review-listing-button:hover {
  background: #fef3c7;
}

.confirm-button {
  display: inline-flex;
  width: fit-content;
  align-items: center;
  justify-content: center;
  padding: 10px 12px;
  border: none;
  border-radius: 8px;
  background: #6c2dea;
  color: #fff;
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.2s ease;
}

.confirm-button:hover:not(:disabled) {
  background: #5820c9;
}

.confirm-button:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.confirmation-success {
  margin-top: 12px;
  padding: 10px 12px;
  border: 1px solid #bbf7d0;
  border-radius: 9px;
  background: #f0fdf4;
  color: #15803d;
  font-size: 12px;
  font-weight: 650;
}

/* ============================================
   Seller Message
============================================ */

.seller-message-accordion {
  margin-top: 12px;
  border: 1px solid #e5d9ff;
  border-radius: 10px;
  background: #faf8ff;
  overflow: hidden;
}

.seller-message-accordion summary {
  padding: 10px 12px;
  color: #6c2dea;
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
  list-style: none;
}

.seller-message-accordion summary::-webkit-details-marker {
  display: none;
}

.seller-message-accordion summary::after {
  content: "+";
  float: right;
  font-size: 17px;
  font-weight: 400;
}

.seller-message-accordion[open] summary::after {
  content: "−";
}

.seller-message-content {
  padding: 12px;
  border-top: 1px solid #e5d9ff;
  color: #44445a;
  font-size: 12px;
  line-height: 1.7;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}

/* ============================================
   Schedule Information
============================================ */

.schedule-panel {
  display: grid;
  gap: 20px;
  padding: 22px;
  border: 1px solid #dcd5ff;
  border-radius: 14px;
  background: linear-gradient(145deg, #faf8ff, #fff);
}

.schedule-heading {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
}

.schedule-label {
  color: #6c2dea;
  font-size: 11px;
  font-weight: 750;
  letter-spacing: 1px;
}

.schedule-heading h3 {
  margin: 7px 0 0;
  color: #101132;
  font-size: 19px;
  font-weight: 750;
}

.schedule-request-id {
  margin: 5px 0 0;
  color: #8b8ba3;
  font-size: 12px;
}

.schedule-confirmed {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 8px 13px;
  border: 1px solid #bbf7d0;
  border-radius: 20px;
  background: #f0fdf4;
  color: #15803d;
  font-size: 12px;
  font-weight: 700;
}

.schedule-details {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 14px;
}

.schedule-item {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 16px;
  border: 1px solid #e8e7f0;
  border-radius: 11px;
  background: #fff;
  overflow-wrap: anywhere;
  transition: border-color 0.2s ease;
}

.schedule-item:hover {
  border-color: #d7c7ff;
}

.detail-label {
  color: #8b8ba3;
  font-size: 12px;
  font-weight: 600;
}

.detail-value {
  color: #101132;
  font-size: 14px;
  font-weight: 650;
  line-height: 1.6;
}

.phone-link {
  color: #6c2dea;
  text-decoration: none;
}

.phone-link:hover {
  text-decoration: underline;
}

.schedule-notice {
  margin: 0;
  padding: 13px;
  border-radius: 9px;
  background: #f4efff;
  color: #6c2dea;
  font-size: 12px;
  line-height: 1.7;
}

.completed-notice {
  padding: 15px;
  border: 1px solid #bbf7d0;
  border-radius: 10px;
  background: #f0fdf4;
  color: #15803d;
  font-size: 13px;
  font-weight: 650;
  line-height: 1.6;
}

/* ============================================
   Loading / Error
============================================ */

.state-message {
  padding: 50px 20px;
  text-align: center;
  color: #8b8ba3;
}

.error {
  color: #dc2626;
}

/* ============================================
   Responsive
============================================ */

@media (max-width: 768px) {
  .my-requests-page {
    gap: 16px;
  }

  .table-toolbar {
    display: flex;
    justify-content: flex-end;
    width: 100%;
  }

  .toolbar-right {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 10px;
    width: 100%;
    flex-wrap: wrap;
  }

  .search-wrapper {
    width: min(100%, 320px);
  }

  .total-count {
    flex-shrink: 0;
  }

  .schedule-details {
    grid-template-columns: 1fr;
  }

  .schedule-heading {
    align-items: flex-start;
    flex-direction: column;
  }
}
</style>
