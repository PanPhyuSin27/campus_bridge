<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { ClipboardList, Search } from "@lucide/vue";
import { RouterLink, useRoute, useRouter } from "vue-router";
import { useToast } from "@/composables/useToast";

import { requestConfirmation } from "@/composables/useConfirmationDialog";
import PageHero from "@/components/layout/PageHero.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseEmptyState from "@/components/ui/BaseEmptyState.vue";
import { authSession } from "@/modules/auth/authToken";

import {
  useMarketplaceRequestHistory,
  useCancelListingRequest,
  useConfirmListingRequest,
} from "../composables/useMarketplace";

import type {
  ListingRequest,
  ListingRequestStatus,
  MarketplaceListing,
} from "../types/marketplace";

import ListingDetailsModal from "../components/ListingDetailsModal.vue";
import MatchedRequestDialog from "../components/MatchedRequestDialog.vue";
import { formatTransactionDate, requestLinkId } from "../utils/marketplaceTransactionMessages";

const route = useRoute();
const router = useRouter();

const statusFilter = ref<ListingRequestStatus | "">("");
const searchQuery = ref("");


const browseRequestId = computed(() => requestLinkId(route.query.request));
const linkedTransactionId = computed(() => requestLinkId(route.query.transaction));

const requestFilters = computed(() => ({
  status: statusFilter.value,
  search: browseRequestId.value === null ? searchQuery.value.trim() : "",
  requestId: browseRequestId.value,
}));

const {
  data: requestsResponse,
  isLoading,
  isError,
  error,
} = useMarketplaceRequestHistory(() => null, () => requestFilters.value);

const cancelMutation = useCancelListingRequest();
const confirmRequestMutation = useConfirmListingRequest();
const toast = useToast();

const requests = computed(() => requestsResponse.value?.data ?? []);

const filteredRequests = computed(() => {
  const query = searchQuery.value.trim().toLowerCase();

  if (!query || browseRequestId.value !== null) return requests.value;

  return requests.value.filter((request) =>
    request.intent === "matched_request" || [
      request.id,
      request.listing?.title,
      request.listing?.listing_type,
      request.listing?.status,
      request.status,
      request.message,
      request.seller_message,
    ]
      .filter(Boolean)
      .some((value) => String(value).toLowerCase().includes(query)),
  );
});

const hasActiveFilters = computed(() =>
  Boolean(statusFilter.value || searchQuery.value.trim()),
);

function clearFilters() {
  statusFilter.value = "";
  searchQuery.value = "";
}

const selectedListing = ref<MarketplaceListing | null>(null);
const showListingDetails = ref(false);

const selectedScheduleRequest = ref<ListingRequest | null>(null);
const showScheduleModal = ref(false);
const selectedRequest = ref<ListingRequest | null>(null);
const showRequestActions = ref(false);
const lastOpenedBrowseRequestId = ref<number | null>(null);

watch(browseRequestId, (id) => {
  if (id === null) {
    lastOpenedBrowseRequestId.value = null;
    return;
  }
  statusFilter.value = "";
  searchQuery.value = "";
}, { immediate: true });

watch([browseRequestId, requests], ([id, currentRequests]) => {
  if (id === null) return;
  const request = currentRequests.find((entry) => entry.id === id && entry.intent === "browse_request");
  if (!request || request.intent !== "browse_request" || lastOpenedBrowseRequestId.value === id || !request.listing) return;

  lastOpenedBrowseRequestId.value = id;
  if (request.status === "accepted") {
    openScheduleModal(request);
  } else {
    openListingDetails(
      request.listing,
      request,
      request.status === "pending" && !request.confirmation,
    );
  }
});

watch(authSession, () => {
  selectedListing.value = null;
  showListingDetails.value = false;
  selectedScheduleRequest.value = null;
  showScheduleModal.value = false;
  selectedRequest.value = null;
  showRequestActions.value = false;
  lastOpenedBrowseRequestId.value = null;
  statusFilter.value = "";
  searchQuery.value = "";
  cancelMutation.reset();
  confirmRequestMutation.reset();
}, { flush: "sync" });

function removeQueryParameter(key: "request" | "transaction") {
  const query = { ...route.query };
  delete query[key];
  void router.replace({ query });
}

function updateListingDetails(open: boolean) {
  showListingDetails.value = open;
  if (!open && browseRequestId.value !== null) removeQueryParameter("request");
}

function closeScheduleModal() {
  showScheduleModal.value = false;
  selectedScheduleRequest.value = null;
  if (browseRequestId.value !== null) removeQueryParameter("request");
}

function openTransaction(transactionId: number) {
  const { request, ...query } = route.query;
  void router.push({ query: { ...query, transaction: String(transactionId) } });
}

function openListingDetails(
  listing: MarketplaceListing,
  request: ListingRequest,
  showActions = false,
) {
  selectedListing.value = listing;
  selectedRequest.value = request;
  showRequestActions.value = showActions;
  showListingDetails.value = true;
}

function openScheduleModal(request: ListingRequest) {
  selectedScheduleRequest.value = request;
  showScheduleModal.value = true;
}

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

function formatStatus(status: string, listingStatus?: string): string {
  if (status === "accepted" && listingStatus === "sold") {
    return "Completed";
  }

  return status.charAt(0).toUpperCase() + status.slice(1);
}

async function cancelRequest(request: ListingRequest) {
  if (request.status !== "pending") return;

  const session = authSession.value.version;
  const confirmed = await requestConfirmation({
    title: "Cancel marketplace request?",
    message: `Are you sure you want to cancel your request for "${request.listing.title}"?`,
    confirmLabel: "Cancel request",
  });
  if (!confirmed || session !== authSession.value.version) return;

  cancelMutation.mutate(request.id, {
    onSuccess: () => {
      if (session !== authSession.value.version) return;
      showListingDetails.value = false;
      selectedListing.value = null;
      selectedRequest.value = null;
      showRequestActions.value = false;

      toast.success("Marketplace request cancelled.");
    },
    onError: () => {
      if (session !== authSession.value.version) return;
      toast.error("The marketplace request could not be cancelled.");
    },
  });
}

function handleConfirmRequest(requestId: number) {
  const session = authSession.value.version;
  confirmRequestMutation.mutate(requestId, {
    onSuccess: () => {
      if (session !== authSession.value.version) return;
      showListingDetails.value = false;
      selectedListing.value = null;
      selectedRequest.value = null;
      showRequestActions.value = false;

      toast.success("Updated listing confirmed.");
    },
    onError: () => {
      if (session !== authSession.value.version) return;
      toast.error("The updated listing could not be confirmed.");
    },
  });
}
</script>

<template>
  <main class="my-requests-page">
    <PageHero
      title="Request History"
      title-id="my-marketplace-requests-title"
      description="Manage the item requests you have sent."
      :icon="ClipboardList"
    />

    <!-- Request count and search -->
    <BaseCard
      as="section"
      padded
      class="requests-toolbar-card"
      aria-label="Filter your requests"
    >
      <div class="table-toolbar">
        <div class="toolbar-left">
          <div class="total-count">
            <ClipboardList :size="18" aria-hidden="true" />
            <span>
              {{ filteredRequests.length }}
              {{ filteredRequests.length === 1 ? "request" : "requests" }}
            </span>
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

            <!-- <button
              v-if="searchQuery.trim()"
              type="button"
              class="clear-search"
              @click="searchQuery = ''"
            >
              Clear
            </button> -->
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
        <BaseButton
          v-if="hasActiveFilters"
          type="button"
          variant="outline"
          size="sm"
          @click="clearFilters"
        >
          Clear Filters
        </BaseButton>
      </div>
    </BaseCard>

    <!-- Loading -->
    <div v-if="isLoading" class="state-message">Loading your requests...</div>

    <!-- Error -->
    <div v-else-if="isError" class="state-message error">
      {{ error?.message || "Failed to load your requests." }}
    </div>

    <!-- Empty -->
    <BaseEmptyState
      v-else-if="requests.length === 0"
      :title="statusFilter ? `No ${statusFilter} requests` : 'No requests yet'"
      :description="
        statusFilter
          ? 'No requests match this status. Choose another status to see more.'
          : 'You have not sent any item requests yet.'
      "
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
          <BaseButton @click="navigate"> Explore Marketplace </BaseButton>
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
              <th>Message</th>
              <th>Type</th>
              <th>Price</th>
              <th>Status</th>

              <th>Requested Date</th>
              <th class="actions-heading">Actions</th>
            </tr>
          </thead>

          <tbody>
            <!-- No matching requests -->
            <tr v-if="filteredRequests.length === 0">
              <td colspan="8" class="no-results">
                <div class="no-results-content">
                  <Search :size="25" />
                  <span>No matching requests found.</span>

                  <button
                    type="button"
                    class="clear-search-button"
                    @click="clearFilters"
                  >
                    Clear filters
                  </button>
                </div>
              </td>
            </tr>

            <!-- Request rows -->
            <template v-for="request in filteredRequests" :key="request.id">
              <tr v-if="request.intent === 'matched_request'" :class="{ 'request-row-selected': linkedTransactionId === request.id }">
                <td class="request-id-cell"><span class="request-id">{{ request.id }}</span></td>
                <td class="listing-cell">
                  <RouterLink :to="`/marketplace/${request.target_listing.id}`" class="listing-title-link">
                    {{ request.target_listing.title }}
                  </RouterLink>
                  <span class="request-origin">Matched Request</span>
                </td>
                <td class="request-message-cell">{{ request.message || "No message provided." }}</td>
                <td><span class="listing-type">{{ request.target_listing.listing_type }}</span></td>
                <td class="price-cell">{{ formatPrice(request.target_listing.price, request.target_listing.listing_type) }}</td>
                <td><span :class="['status-badge', `status-${request.status}`]">{{ formatStatus(request.status) }}</span></td>
                <td class="date-cell">{{ request.created_at ? formatDate(request.created_at) : "—" }}</td>
                <td class="actions-cell">
                  <button type="button" class="view-button" @click="openTransaction(request.id)">
                    {{ request.status === "accepted" ? "View Schedule" : "View Request" }}
                  </button>
                </td>
              </tr>
              <tr v-else :class="{ 'request-row-selected': browseRequestId === request.id }">
                <td class="request-id-cell">
                  <span class="request-id">{{ request.id }}</span>
                </td>

                <td class="listing-cell">
                  <RouterLink
                    v-if="request.listing"
                    :to="`/marketplace/${request.listing.id}`"
                    class="listing-title-link"
                  >
                    {{ request.listing.title }}
                  </RouterLink>
                  <span v-else>Listing unavailable</span>
                </td>

                <td class="request-message-cell">
                  {{ request.message || "No message provided." }}
                </td>

                <td>
                  <span class="listing-type">
                    {{ request.listing?.listing_type || "—" }}
                  </span>
                </td>

                <td class="price-cell">
                  {{
                    request.listing
                      ? formatPrice(
                          request.listing.price,
                          request.listing.listing_type,
                        )
                      : "—"
                  }}
                </td>

                <td>
                  <span :class="['status-badge', `status-${request.status}`]">
                    {{ formatStatus(request.status, request.listing?.status) }}
                  </span>
                </td>

                <td class="date-cell">
                  {{ formatDate(request.created_at) }}
                </td>

                <td class="actions-cell">
                  <template
                    v-if="request.status === 'pending' && !request.confirmation"
                  >
                    <button
                      type="button"
                      class="review-button"
                      :disabled="!request.listing"
                      @click="
                        request.listing &&
                        openListingDetails(request.listing, request, true)
                      "
                    >
                      Review Listing
                    </button>
                  </template>

                  <template
                    v-else-if="
                      request.status === 'pending' && request.confirmation
                    "
                  >
                    <div class="action-button-group">
                      <button
                        type="button"
                        class="view-button"
                        :disabled="!request.listing"
                        @click="
                          request.listing &&
                          openListingDetails(request.listing, request, false)
                        "
                      >
                        View Listing
                      </button>

                      <button
                        type="button"
                        class="cancel-button"
                        :disabled="cancelMutation.isPending.value"
                        @click="cancelRequest(request)"
                      >
                        Cancel
                      </button>
                    </div>
                  </template>

                  <button
                    v-else-if="request.status === 'accepted'"
                    type="button"
                    class="view-schedule-button"
                    @click="openScheduleModal(request)"
                  >
                    View Schedule
                  </button>

                  <span v-else class="no-action-text">No actions</span>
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
              <span class="schedule-label"> CAMPUS MARKETPLACE </span>

              <h3 id="schedule-modal-title">Seller Schedule</h3>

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
            <h4 class="schedule-section-title">Meeting Information</h4>

            <div class="schedule-details">
              <!-- Seller Phone -->
              <div class="schedule-item">
                <span class="detail-label"> Seller Phone </span>

                <a
                  v-if="selectedScheduleRequest.seller_phone"
                  :href="`tel:${selectedScheduleRequest.seller_phone}`"
                  class="detail-value phone-link"
                >
                  {{ selectedScheduleRequest.seller_phone }}
                </a>

                <span v-else class="detail-value"> Not provided </span>
              </div>

              <!-- Campus Location -->
              <div class="schedule-item">
                <span class="detail-label"> Meeting Location </span>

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
                <span class="detail-label"> Meeting Date & Time </span>

                <span class="detail-value">
                  {{ formatDateTime(selectedScheduleRequest.meeting_at) }}
                </span>
              </div>
            </div>
          </div>

          <!-- Seller Message -->
          <div class="schedule-section">
            <div class="schedule-message-box seller-message-box">
              <div class="message-heading">
                <span class="message-avatar seller-avatar"> S </span>

                <div>
                  <span class="message-title"> Message from Seller </span>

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
              Your request has been accepted. Please contact the seller using
              the phone number above if you need to discuss the meeting details.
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

    <ListingDetailsModal
      :model-value="showListingDetails"
      :listing="selectedListing"
      :request="selectedRequest"
      :show-actions="showRequestActions"
      @confirm="handleConfirmRequest"
      @cancel="selectedRequest && cancelRequest(selectedRequest)"
      @update:model-value="updateListingDetails"
    />

    <MatchedRequestDialog
      v-if="linkedTransactionId !== null"
      :key="linkedTransactionId"
      :transaction-id="linkedTransactionId"
      intent="matched_request"
      box="outgoing"
      redirect-legacy
      @close="removeQueryParameter('transaction')"
    />
  </main>
</template>

<style scoped>
/* Main Page */
.my-requests-page {
  display: grid;
  gap: 22px;
  width: 100%;
  max-width: 1400px;
  margin: 0 auto;
}

.request-origin {
  display: table;
  margin-top: 4px;
  padding: 2px 6px;
  background: #f1ebff;
  color: #5832a9;
  border-radius: 6px;
  font-size: 11px;
}

.requests-table tbody tr.request-row-selected {
  background: #f1ebff;
}

/* Table Toolbar */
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
  transition:
    border-color 0.2s ease,
    box-shadow 0.2s ease;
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

/* Table */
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

.requests-table tbody tr {
  transition: background 0.2s ease;
}

.requests-table tbody tr:hover {
  background: #fcfbff;
}

/* Request Information */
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
  min-width: 200px;
  max-width: 300px;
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

.request-message-cell {
  min-width: 160px;
  max-width: 230px;
  overflow-wrap: anywhere;
  white-space: pre-wrap;
}

/* Seller Action Messages */
.seller-notice-row td {
  padding: 10px 16px !important;
  background: #fcfbff;
}

.seller-notice {
  padding: 15px 18px;
  border: 1px solid;
  border-radius: 10px;
}

.seller-notice strong {
  display: block;
  margin-bottom: 6px;
  font-size: 13px;
  font-weight: 750;
}

.seller-notice p {
  margin: 0;
  font-size: 12px;
  line-height: 1.7;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}

.seller-notice-rejected {
  border-color: #fecaca;
  background: #fef2f2;
  color: #b91c1c;
}

.seller-notice-completed {
  border-color: #bbf7d0;
  background: #f0fdf4;
  color: #15803d;
}

.seller-notice-info {
  border-color: #d7c7ff;
  background: #faf8ff;
  color: #6c2dea;
}

/* Listing Type and Price */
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

/* Status */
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

/* Date */
.date-cell {
  min-width: 110px;
  color: #8b8ba3 !important;
  line-height: 1.7;
  white-space: nowrap;
}

/* Actions */
.actions-cell {
  min-width: 210px;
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
  min-width: 210px;
  text-align: left !important;
}

.review-button,
.view-button,
.view-schedule-button,
.cancel-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 145px;
  min-width: 145px;
  box-sizing: border-box;
  padding: 10px 12px;
  border-radius: 9px;
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.2s ease;
}

.review-button {
  border: 1px solid #f5d58b;
  background: #fffbeb;
  color: #92400e;
}

.review-button:hover {
  border-color: #6c2dea;
  background: #6c2dea;
  color: #fff;
}

.view-button,
.view-schedule-button {
  border: 1px solid #d7c7ff;
  background: #faf8ff;
  color: #6c2dea;
}

.view-button:hover,
.view-schedule-button:hover {
  border-color: #6c2dea;
  background: #6c2dea;
  color: #fff;
}

.cancel-button {
  border: 1px solid #fecaca;
  background: #fff;
  color: #dc2626;
  font-weight: 650;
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

/* No Search Results */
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

/* Buyer Confirmation Success */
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

/* Seller Schedule Modal */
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
  transition:
    border-color 0.2s ease,
    background 0.2s ease;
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

/* Seller Message */
.schedule-message-box {
  padding: 15px;
  border: 1px solid #e5dcff;
  border-radius: 12px;
  background: #faf8ff;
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

/* Loading / Error */
.state-message {
  padding: 50px 20px;
  text-align: center;
  color: #8b8ba3;
}

.error {
  color: #dc2626;
}

/* Responsive */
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

  .schedule-modal {
    padding: 19px;
    border-radius: 14px;
  }

  .schedule-modal-header h3 {
    font-size: 19px;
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
}
</style>
