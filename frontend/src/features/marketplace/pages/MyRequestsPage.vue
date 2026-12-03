<script setup lang="ts">
import { computed, ref } from "vue";
import { ClipboardList, Search } from "@lucide/vue";
import { RouterLink } from "vue-router";
import { useToast } from "@/composables/useToast";
import { requestConfirmation } from "@/composables/useConfirmationDialog";
import PageHero from "@/components/layout/PageHero.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseEmptyState from "@/components/ui/BaseEmptyState.vue";

import {
  useMyRequests,
  useCancelListingRequest,
  useConfirmListingRequest,
} from "../composables/useMarketplace";

import type {
  ListingRequest,
  ListingRequestStatus,
  MarketplaceListing,
} from "../types/marketplace";

import ListingDetailsModal from "../components/ListingDetailsModal.vue";

const statusFilter = ref<ListingRequestStatus | "">("");
const { data: requestsResponse, isLoading, isError, error } = useMyRequests(statusFilter);

const cancelMutation = useCancelListingRequest();
const confirmRequestMutation = useConfirmListingRequest();
const toast = useToast();

const requests = computed(() => requestsResponse.value?.data ?? []);

const searchQuery = ref("");

const selectedListing = ref<MarketplaceListing | null>(null);
const showListingDetails = ref(false);

const selectedScheduleRequest = ref<ListingRequest | null>(null);
const showScheduleModal = ref(false);

function openListingDetails(listing: MarketplaceListing) {
  selectedListing.value = listing;
  showListingDetails.value = true;
}

function openScheduleModal(request: ListingRequest) {
  selectedScheduleRequest.value = request;
  showScheduleModal.value = true;
}

function closeScheduleModal() {
  showScheduleModal.value = false;
  selectedScheduleRequest.value = null;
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

async function cancelRequest(request: ListingRequest) {
  if (request.status !== "pending") return;

  const confirmed = await requestConfirmation({
    title: "Cancel marketplace request?",
    message: `Are you sure you want to cancel your request for "${request.listing.title}"?`,
    confirmLabel: "Cancel request",
  });
  if (!confirmed) return;

  cancelMutation.mutate(request.id, {
    onSuccess: () => toast.success("Marketplace request cancelled."),
    onError: () => toast.error("The marketplace request could not be cancelled."),
  });
}

function handleConfirmRequest(requestId: number) {
  confirmRequestMutation.mutate(requestId, {
    onSuccess: () => toast.success("Updated listing confirmed."),
    onError: () => toast.error("The updated listing could not be confirmed."),
  });
}
</script>

<template>
  <main class="my-requests-page">
    <PageHero
      title="Request History"
      title-id="my-marketplace-requests-title"
      description="Manage the requests you have sent to other students."
      :icon="ClipboardList"
    />

    <!-- Request count and search, aligned like the marketplace toolbars -->
    <BaseCard as="section" padded class="requests-toolbar-card" aria-label="Filter your requests">
      <div class="table-toolbar">
        <div class="toolbar-left">
          <div class="total-count">
            <ClipboardList :size="18" aria-hidden="true" />
            <span>{{ filteredRequests.length }} {{ filteredRequests.length === 1 ? "request" : "requests" }}</span>
          </div>

          <label class="search-wrapper">
            <Search :size="18" class="search-icon" aria-hidden="true" />
            <span class="sr-only">Search requests</span>
            <input
              v-model="searchQuery"
              type="search"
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
          </label>
        </div>

        <label class="request-status-filter">
          <select v-model="statusFilter">
            <option value="">All statuses</option>
            <option value="pending">Pending</option>
            <option value="accepted">Accepted</option>
            <option value="rejected">Rejected</option>
            <option value="cancelled">Cancelled</option>
          </select>
        </label>
      </div>
    </BaseCard>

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
      :title="statusFilter ? `No ${statusFilter} requests` : 'No requests yet'"
      :description="statusFilter
        ? 'No requests match this status. Choose another status to see more.'
        : 'You have not sent any listing requests yet. Explore the marketplace and find something you need.'"
    >
      <template #icon>
        <ClipboardList :size="30" />
      </template>

      <template v-if="statusFilter" #action>
        <BaseButton variant="outline" @click="statusFilter = ''">
          Show all requests
        </BaseButton>
      </template>

      <template v-else #action>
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
              <th class="actions-heading">Actions</th>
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

            <template v-for="request in filteredRequests" :key="request.id">
              <!-- Main Request Row -->
              <tr>
                <!-- Request ID -->
                <td class="request-id-cell">
                  <span class="request-id">
                    {{ request.id }}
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

                <!-- Actions when listing is updated -->
                <td
                  v-if="request.status === 'pending' && !request.confirmation"
                  class="actions-cell"
                >
                  <div class="action-button-group">
                    <button
                      type="button"
                      class="review-button"
                      @click="openListingDetails(request.listing)"
                    >
                      Review Listing
                    </button>

                    <button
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
                  </div>
                </td>

                <!-- Actions after buyer confirmation -->
                <td
                  v-else-if="
                    request.status === 'pending' && request.confirmation
                  "
                  class="actions-cell"
                >
                  <div class="action-button-group">
                    <button
                      type="button"
                      class="view-button"
                      @click="openListingDetails(request.listing)"
                    >
                      View Listing
                    </button>

                    <button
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
                  </div>
                </td>

                <!-- Accepted Request: Seller Schedule Modal Button -->
                <td
                  v-else-if="request.status === 'accepted'"
                  class="actions-cell"
                >
                  <button
                    type="button"
                    class="view-schedule-button"
                    @click="openScheduleModal(request)"
                  >
                    View Schedule
                  </button>
                </td>

                <!-- Other statuses -->
                <td v-else class="actions-cell">
                  <span class="no-action-text">
                    No actions
                  </span>
                </td>
              </tr>

              <!-- Listing Updated Confirmation - Full Table Width -->
              <tr
                v-if="request.status === 'pending' && !request.confirmation"
                class="listing-updated-row"
              >
                <td colspan="7">
                  <div class="confirmation-panel">
                    <div class="confirmation-content">
                      <div class="confirmation-text">
                        <h4>Listing Updated</h4>

                        <p>
                          The seller has updated this listing.
                          Please review the updated post and confirm
                          if you are still interested.
                        </p>
                      </div>

                      <div class="confirmation-actions">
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
                    </div>
                  </div>
                </td>
              </tr>

              <!-- Buyer Confirmation Success -->
              <tr
                v-else-if="
                  request.status === 'pending' && request.confirmation
                "
                class="confirmation-success-row"
              >
                <td colspan="7">
                  <div class="confirmation-success">
                    You confirmed this listing.
                  </div>
                </td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>
    </section>

    <!-- Seller Schedule Modal -->
    <Teleport to="body">
      <div
        v-if="showScheduleModal && selectedScheduleRequest"
        class="schedule-modal-overlay"
        @click.self="closeScheduleModal"
      >
        <div
          class="schedule-modal"
          role="dialog"
          aria-modal="true"
          aria-labelledby="schedule-modal-title"
        >
          <!-- Modal Header -->
          <div class="schedule-modal-header">
            <div class="schedule-header-content">
              <span class="schedule-label">
                CAMPUS MARKETPLACE
              </span>

              <h3 id="schedule-modal-title">
                Seller Schedule
              </h3>

              <p class="schedule-subtitle">
                Meeting details for your accepted request
              </p>
            </div>

            <button
              type="button"
              class="schedule-modal-close"
              aria-label="Close schedule modal"
              @click="closeScheduleModal"
            >
              &times;
            </button>
          </div>

          <!-- Meeting Details -->
          <div class="schedule-section">
            <h4 class="schedule-section-title">
              Meeting Information
            </h4>

            <div class="schedule-details">
              <!-- Seller Phone -->
              <div class="schedule-item">
                <span class="detail-label">
                  Seller Phone
                </span>

                <a
                  v-if="selectedScheduleRequest.seller_phone"
                  :href="`tel:${selectedScheduleRequest.seller_phone}`"
                  class="detail-value phone-link"
                >
                  {{ selectedScheduleRequest.seller_phone }}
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
                    selectedScheduleRequest.campus_location?.display_name ||
                    selectedScheduleRequest.campus_location?.name ||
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
                  {{ formatDateTime(selectedScheduleRequest.meeting_at) }}
                </span>
              </div>
            </div>
          </div>

          <!-- Messages -->
          <div class="schedule-section">
            <!-- Seller Message -->
            <div class="schedule-message-box seller-message-box">
              <div class="message-heading">
                <span class="message-avatar seller-avatar">
                  <icon-placeholder />
                  S
                </span>

                <div>
                  <span class="message-title">
                    Message from Seller
                  </span>

                  <span class="message-subtitle">
                    Seller's message about your meeting
                  </span>
                </div>
              </div>

              <p class="message-content">
                {{
                  selectedScheduleRequest.seller_message ||
                  "The seller has not provided an additional message."
                }}
              </p>
            </div>
          </div>

          <!-- Completed / Sold -->
          <div
            v-if="selectedScheduleRequest.listing.status === 'sold'"
            class="completed-notice"
          >
            This listing has been marked as completed.
          </div>

          <!-- Footer -->
          <div class="schedule-modal-footer">
            <p class="schedule-notice">
              Your request has been accepted. Please contact the seller
              using the phone number above if you need to discuss
              the meeting details.
            </p>

            <button
              type="button"
              class="schedule-close-button"
              @click="closeScheduleModal"
            >
              Close
            </button>
          </div>
        </div>
      </div>
    </Teleport>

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
  max-width: 1400px;
  margin: 0 auto;
}

/* ============================================
   Table Toolbar
============================================ */

.table-toolbar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 16px;
  width: 100%;
}

.toolbar-left {
  display: flex;
  align-items: center;
  justify-content: flex-start;
  gap: 12px;
  width: auto;
  flex: 1 1 auto;
  max-width: 100%;
}

.request-status-filter {
  display: flex;
  flex: none;
  align-items: center;
  gap: 8px;
  color: #77778e;
  font-size: 12px;
  font-weight: 650;
  white-space: nowrap;
}

.request-status-filter select {
  min-width: 145px;
  min-height: 38px;
  padding: 7px 30px 7px 10px;
  border: 1px solid #ded7f2;
  border-radius: 8px;
  background: #fff;
  color: #101132;
  font: inherit;
  font-weight: 600;
}

.request-status-filter select:focus-visible {
  outline: 2px solid #6c2dea;
  outline-offset: 2px;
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
  width: min(360px, 100%);
  min-height: 38px;
  flex: 0 1 360px;
  max-width: 100%;
  padding: 0 12px;
  border: 1px solid #ded7f2;
  border-radius: 8px;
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

.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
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
  min-width: 1020px;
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
  min-width: 250px;
  vertical-align: middle !important;
  text-align: left;
  white-space: nowrap;
}

.actions-cell button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: auto;
  min-width: 0;
  box-sizing: border-box;
  margin: 0;
  white-space: nowrap;
}

.action-button-group {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  white-space: nowrap;
}

.action-button-group button {
  min-height: 34px;
  padding: 7px 10px;
}

.actions-cell .no-action-text {
  display: inline-block;
  text-align: center;
}

.actions-heading {
  min-width: 250px;
  text-align: left !important;
}

/* Review Listing */
.review-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 145px;
  min-width: 145px;
  box-sizing: border-box;
  padding: 10px 12px;
  border: 1px solid #f5d58b;
  border-radius: 9px;
  background: #fffbeb;
  color: #92400e;
  font-size: 12px;
  font-weight: 700;
  text-decoration: none;
  cursor: pointer;
  transition: all 0.2s ease;
}

.review-button:hover {
  border-color: #6c2dea;
  background: #6c2dea;
  color: #fff;
}

/* View Listing */
.view-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 145px;
  min-width: 145px;
  box-sizing: border-box;
  padding: 10px 12px;
  border: 1px solid #d7c7ff;
  border-radius: 9px;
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

/* View Schedule */
.view-schedule-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 145px;
  min-width: 145px;
  box-sizing: border-box;
  padding: 10px 12px;
  border: 1px solid #d7c7ff;
  border-radius: 9px;
  background: #faf8ff;
  color: #6c2dea;
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.2s ease;
}

.view-schedule-button:hover {
  border-color: #6c2dea;
  background: #6c2dea;
  color: #fff;
}

.cancel-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 145px;
  min-width: 145px;
  box-sizing: border-box;
  padding: 10px 12px;
  border: 1px solid #fecaca;
  border-radius: 9px;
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

.no-action-text {
  color: #a1a1b5;
  font-size: 12px;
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
   Listing Updated - Full Table Width
============================================ */

.listing-updated-row td {
  padding: 14px 16px !important;
  background: #fcfbff;
  border-bottom: 1px solid #fcfbff;
}

.confirmation-panel {
  width: 100%;
  box-sizing: border-box;
  padding: 18px 20px;
  border: 1px solid #f5b58b;
  border-radius: 12px;
  background: #fffbeb;
}

.confirmation-content {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 24px;
  width: 100%;
}

.confirmation-text {
  flex: 1;
  min-width: 0;
}

.confirmation-panel h4 {
  margin: 0 0 8px;
  color: #92400e;
  font-size: 14px;
  font-weight: 750;
}

.confirmation-panel p {
  margin: 0;
  color: #92400e;
  font-size: 12px;
  line-height: 1.7;
}

.confirmation-actions {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 10px;
  flex-wrap: wrap;
  flex-shrink: 0;
}

.confirm-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 190px;
  padding: 10px 14px;
  border: 1px solid #6c2dea;
  border-radius: 9px;
  background: #6c2dea;
  color: #fff;
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.2s ease;
}

.confirm-button:hover:not(:disabled) {
  border-color: #5820c9;
  background: #5820c9;
}

.confirm-button:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

/* ============================================
   Buyer Confirmation Success
============================================ */

.confirmation-success-row td {
  padding: 10px 16px !important;
  background: #fcfbff;
}

.confirmation-success {
  width: 100%;
  box-sizing: border-box;
  padding: 12px 14px;
  border: 1px solid #bbf7d0;
  border-radius: 9px;
  background: #f0fdf4;
  color: #15803d;
  font-size: 12px;
  font-weight: 650;
}

/* ============================================
   Seller Schedule Modal
============================================ */

.schedule-modal-overlay {
  position: fixed;
  inset: 0;
  z-index: 9999;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 20px;
  background: rgba(16, 17, 50, 0.58);
  backdrop-filter: blur(5px);
}

.schedule-modal {
  width: 100%;
  max-width: 620px;
  max-height: 90vh;
  overflow-y: auto;
  padding: 26px;
  border: 1px solid #e8e7f0;
  border-radius: 18px;
  background: #fff;
  box-shadow: 0 24px 70px rgba(16, 17, 50, 0.24);
  animation: schedule-modal-enter 0.2s ease-out;
}

@keyframes schedule-modal-enter {
  from {
    opacity: 0;
    transform: translateY(12px) scale(0.98);
  }

  to {
    opacity: 1;
    transform: translateY(0) scale(1);
  }
}

.schedule-modal-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 16px;
  padding-bottom: 20px;
  border-bottom: 1px solid #eeebf5;
}

.schedule-label {
  color: #6c2dea;
  font-size: 10px;
  font-weight: 800;
  letter-spacing: 1.2px;
}

.schedule-modal-header h3 {
  margin: 8px 0 5px;
  color: #101132;
  font-size: 22px;
  font-weight: 800;
}

.schedule-subtitle {
  margin: 0;
  color: #8b8ba3;
  font-size: 12px;
  line-height: 1.6;
}

.schedule-modal-close {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 36px;
  height: 36px;
  flex-shrink: 0;
  border: 1px solid #e8e7f0;
  border-radius: 10px;
  background: #fff;
  color: #77778e;
  font-size: 24px;
  cursor: pointer;
  transition: all 0.2s ease;
}

.schedule-modal-close:hover {
  border-color: #d7c7ff;
  background: #f4efff;
  color: #6c2dea;
}

/* Listing Card */

.schedule-listing-card {
  display: flex;
  align-items: center;
  gap: 13px;
  margin-top: 20px;
  padding: 16px;
  border: 1px solid #e5dcff;
  border-radius: 12px;
  background: linear-gradient(120deg, #faf8ff, #fff);
}

.schedule-listing-icon {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 43px;
  height: 43px;
  flex-shrink: 0;
  border-radius: 11px;
  background: #eee7ff;
  color: #6c2dea;
}

.schedule-listing-info {
  flex: 1;
  min-width: 0;
}

.schedule-listing-label {
  color: #9292a8;
  font-size: 10px;
  font-weight: 750;
  letter-spacing: 0.8px;
}

.schedule-listing-info h4 {
  margin: 4px 0;
  color: #101132;
  font-size: 14px;
  font-weight: 750;
  overflow-wrap: anywhere;
}

.schedule-listing-info p {
  margin: 0;
  color: #9292a8;
  font-size: 11px;
}

.schedule-confirmed {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 7px 11px;
  border: 1px solid #bbf7d0;
  border-radius: 20px;
  background: #f0fdf4;
  color: #15803d;
  font-size: 11px;
  font-weight: 750;
  white-space: nowrap;
}

/* Modal Sections */

.schedule-section {
  margin-top: 22px;
}

.schedule-section-title {
  margin: 0 0 12px;
  color: #101132;
  font-size: 14px;
  font-weight: 750;
}

/* Meeting Details */

.schedule-details {
  display: grid;
  gap: 10px;
}

.schedule-item {
  display: flex;
  flex-direction: column;
  gap: 7px;
  padding: 13px 15px;
  border: 1px solid #e8e7f0;
  border-radius: 10px;
  background: #fff;
  transition: border-color 0.2s ease, background 0.2s ease;
}

.schedule-item:hover {
  border-color: #d7c7ff;
  background: #fdfcff;
}

.detail-label {
  color: #8b8ba3;
  font-size: 11px;
  font-weight: 650;
}

.detail-value {
  color: #101132;
  font-size: 13px;
  font-weight: 700;
  line-height: 1.6;
  overflow-wrap: anywhere;
}

.phone-link {
  width: fit-content;
  color: #6c2dea;
  text-decoration: none;
}

.phone-link:hover {
  text-decoration: underline;
}

/* Message Boxes */

.schedule-message-box {
  padding: 15px;
  border: 1px solid #e5dcff;
  border-radius: 12px;
  background: #faf8ff;
}

.schedule-message-box + .schedule-message-box {
  margin-top: 12px;
}

.seller-message-box {
  border-color: #f5d58b;
  background: #fffbeb;
}

.message-heading {
  display: flex;
  align-items: center;
  gap: 11px;
  margin-bottom: 13px;
}

.message-avatar {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 34px;
  height: 34px;
  flex-shrink: 0;
  border-radius: 50%;
  font-size: 12px;
  font-weight: 800;
}

.student-avatar {
  background: #eee7ff;
  color: #6c2dea;
}

.seller-avatar {
  background: #fef0c7;
  color: #92400e;
}

.message-heading > div {
  display: flex;
  flex-direction: column;
  gap: 3px;
}

.message-title {
  color: #6c2dea;
  font-size: 12px;
  font-weight: 750;
}

.seller-message-box .message-title {
  color: #92400e;
}

.message-subtitle {
  color: #9292a8;
  font-size: 10px;
}

.message-content {
  margin: 0;
  padding-top: 12px;
  border-top: 1px solid rgba(108, 45, 234, 0.12);
  color: #44445a;
  font-size: 12px;
  line-height: 1.8;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}

.seller-message-box .message-content {
  border-top-color: rgba(146, 64, 14, 0.13);
}

/* Completed Notice */

.completed-notice {
  margin-top: 18px;
  padding: 13px 15px;
  border: 1px solid #bbf7d0;
  border-radius: 10px;
  background: #f0fdf4;
  color: #15803d;
  font-size: 12px;
  font-weight: 650;
  line-height: 1.7;
}

/* Modal Footer */

.schedule-modal-footer {
  display: grid;
  gap: 16px;
  margin-top: 22px;
  padding-top: 18px;
  border-top: 1px solid #eeebf5;
}

.schedule-notice {
  margin: 0;
  padding: 13px 15px;
  border: 1px solid #e5dcff;
  border-radius: 9px;
  background: #f4efff;
  color: #6c2dea;
  font-size: 11px;
  line-height: 1.8;
}

.schedule-close-button {
  justify-self: end;
  min-width: 110px;
  padding: 10px 20px;
  border: 1px solid #d7c7ff;
  border-radius: 9px;
  background: #faf8ff;
  color: #6c2dea;
  font-size: 12px;
  font-weight: 750;
  cursor: pointer;
  transition: all 0.2s ease;
}

.schedule-close-button:hover {
  border-color: #6c2dea;
  background: #6c2dea;
  color: #fff;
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
    justify-content: space-between;
    align-items: stretch;
    flex-wrap: wrap;
    gap: 12px;
    width: 100%;
  }

  .toolbar-left {
    display: flex;
    align-items: flex-start;
    justify-content: flex-start;
    gap: 10px;
    width: 100%;
    flex-wrap: wrap;
  }

  .request-status-filter {
    margin-left: auto;
  }

  .search-wrapper {
    width: min(100%, 360px);
    flex-basis: 260px;
  }

  .total-count {
    flex-shrink: 0;
  }

  .confirmation-content {
    flex-direction: column;
    align-items: stretch;
  }

  .confirmation-actions {
    justify-content: flex-start;
  }

  .confirm-button {
    width: 100%;
  }

  .schedule-modal {
    padding: 19px;
    border-radius: 14px;
  }

  .schedule-modal-header h3 {
    font-size: 19px;
  }

  .schedule-listing-card {
    align-items: flex-start;
    flex-wrap: wrap;
  }

  .schedule-confirmed {
    margin-left: 54px;
  }

  .schedule-close-button {
    width: 100%;
  }
}

@media (max-width: 480px) {
  .schedule-modal-overlay {
    padding: 10px;
  }

  .schedule-modal {
    max-height: 94vh;
    padding: 16px;
  }

  .schedule-listing-card {
    gap: 10px;
  }

  .schedule-listing-info h4 {
    font-size: 13px;
  }
}
</style>
