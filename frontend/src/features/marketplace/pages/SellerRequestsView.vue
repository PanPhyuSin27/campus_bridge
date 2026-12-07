<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { ArrowLeft, Inbox } from "@lucide/vue";
import { RouterLink, useRoute, useRouter } from "vue-router";

import PageHero from "@/components/layout/PageHero.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import BaseEmptyState from "@/components/ui/BaseEmptyState.vue";
import { useToast } from "@/composables/useToast";
import { requestConfirmation } from "@/composables/useConfirmationDialog";
import { authSession } from "@/modules/auth/authToken";
import MatchedRequestDialog from "../components/MatchedRequestDialog.vue";
import { useTransactionHistory } from "../composables/useMarketplaceTransactions";
import type { MarketplaceTransaction } from "../types/marketplaceTransactions";
import {
  currentCampusDate,
  formatTransactionDate,
  parseCampusMeeting,
  requestLinkId,
  transactionStatusLabel,
} from "../utils/marketplaceTransactionMessages";

import {
  useMarketplaceRequestHistory,
  useUpdateRequestStatus,
  useCampusLocations,
  useAcceptListingRequest,
  useReleaseSchedule,
  useCompleteListing,
  isBrowseReservationConflict,
} from "../composables/useMarketplace";

import type {
  ListingRequest,
  ListingRequestStatus,
  AcceptListingRequestPayload,
} from "../types/marketplace";

const route = useRoute();
const router = useRouter();
const toast = useToast();

const listingId = computed(() => Number(route.params.id));
const offerView = computed(() => {
  const view = route.query.view;
  return view === "sent-offers" || view === "received-offers" ? view : null;
});
const sentOffers = computed(() => offerView.value === "sent-offers");
const heading = computed(() => sentOffers.value ? "Sent Offers" : offerView.value ? "Received Offers" : "Incoming Requests");
const entryLabel = computed(() => offerView.value ? "offer" : "request");
const statusFilter = ref<ListingRequestStatus | "completed" | "">("");
const offerSearch = ref("");
const requestSearch = computed(() => requestLinkId(route.query.request));
const linkedTransactionId = computed(() => requestLinkId(route.query.transaction));

watch([listingId, offerView, requestSearch], () => {
  statusFilter.value = "";
  offerSearch.value = "";
}, { flush: "sync" });

const requests = useMarketplaceRequestHistory(
  () => listingId.value,
  () => ({
    status: statusFilter.value === "completed" ? "" : statusFilter.value,
    requestId: requestSearch.value,
  }),
  () => offerView.value === null,
);
const offers = useTransactionHistory(
  () => ({
    intent: "matched_offer",
    status: statusFilter.value || undefined,
    search: offerSearch.value.trim() || undefined,
    ...(sentOffers.value
      ? { box: "outgoing", source_listing_id: listingId.value }
      : { box: "incoming", target_listing_id: listingId.value }),
  }),
  () => offerView.value !== null && Number.isSafeInteger(listingId.value) && listingId.value > 0,
);

const currentHistory = computed(() => offerView.value ? offers : requests);
const isLoading = computed(() => currentHistory.value.isLoading.value);
const isError = computed(() => currentHistory.value.isError.value);
const errorMessage = computed(() => {
  const error = currentHistory.value.error.value;
  return error instanceof Error ? error.message : "";
});
const refetch = () => currentHistory.value.refetch();
const requestList = computed(() => offerView.value
  ? (offers.data.value?.pages.flatMap((page) => page.data) ?? [])
      .filter((row): row is MarketplaceTransaction & { intent: "matched_offer" } => row.intent === "matched_offer")
  : requests.data.value?.data ?? []);

function closeTransaction() {
  const { transaction, ...query } = route.query;
  void router.replace({ query });
}

function openTransaction(id: number) {
  const { request, ...query } = route.query;
  void router.push({ query: { ...query, transaction: String(id) } });
}

const statusMutation = useUpdateRequestStatus();
const acceptMutation = useAcceptListingRequest();

const releaseMutation = useReleaseSchedule();
const completeMutation = useCompleteListing();

const {
  data: campusResponse,
  isLoading: isLocationsLoading,
  isError: isLocationsError,
} = useCampusLocations();

const activeLocations = computed(() =>
  (campusResponse.value?.data ?? []).filter((location) => location.is_active),
);

const showScheduleModal = ref(false);
const selectedRequest = ref<ListingRequest | null>(null);

const sellerPhone = ref("");
const campusLocationId = ref<number | "">("");
const sellerMessage = ref("");
const meetingDate = ref("");
const meetingTime = ref("");

const today = currentCampusDate();

watch(authSession, () => {
  showScheduleModal.value = false;
  selectedRequest.value = null;
  sellerPhone.value = "";
  campusLocationId.value = "";
  sellerMessage.value = "";
  meetingDate.value = "";
  meetingTime.value = "";
  statusMutation.reset();
  acceptMutation.reset();
  releaseMutation.reset();
  completeMutation.reset();
  statusFilter.value = "";
  offerSearch.value = "";
  if (requestSearch.value !== null || linkedTransactionId.value !== null) {
    const { request, transaction, ...query } = route.query;
    void router.replace({ query });
  }
}, { flush: "sync" });

const isSubmitting = computed(
  () =>
    acceptMutation.isPending.value ||
    statusMutation.isPending.value ||
    releaseMutation.isPending.value ||
    completeMutation.isPending.value,
);

function formatDate(date: string | null | undefined): string {
  if (!date) return "—";

  const parsedDate = new Date(date);

  if (Number.isNaN(parsedDate.getTime())) {
    return "—";
  }

  return formatTransactionDate(parsedDate.toISOString());
}

function statusClass(status: string): string {
  return `status-${status.toLowerCase()}`;
}

function openScheduleModal(request: ListingRequest) {
  if (!request.confirmation) {
    window.alert(
      "The buyer must confirm the updated listing before you can schedule a meeting.",
    );
    return;
  }

  if (["reserved", "sold", "closed"].includes(request.listing.status)) {
    window.alert("This listing is no longer available.");
    return;
  }

  selectedRequest.value = request;

  sellerPhone.value = "";
  campusLocationId.value = "";
  sellerMessage.value = "";
  meetingDate.value = "";
  meetingTime.value = "";

  showScheduleModal.value = true;
}

function closeScheduleModal() {
  if (acceptMutation.isPending.value) return;

  showScheduleModal.value = false;
  selectedRequest.value = null;
}
// function rejectRequest(request: ListingRequest) {
//   const confirmed = window.confirm(
//     `Are you sure you want to reject the request from ${request.requester?.name || "this buyer"}?`,
//   );

async function rejectRequest(request: ListingRequest) {
  const session = authSession.value.version;
  const confirmed = await requestConfirmation({
    title: "Reject marketplace request?",
    message: `Are you sure you want to reject the request from ${request.requester?.name || "this buyer"}?`,
    confirmLabel: "Reject request",
  });
  if (!confirmed || session !== authSession.value.version) return;

  statusMutation.mutate(
    {
      requestId: request.id,
      payload: {
        status: "rejected",
        seller_message: "Sorry, your request has been rejected by the seller.",
      },
    },
    {
      onSuccess: () => {
        if (session !== authSession.value.version) return;
        toast.success("Marketplace request rejected.");
        void refetch();
      },
      onError: () => {
        if (session !== authSession.value.version) return;
        toast.error("The marketplace request could not be rejected.");
      },
    },
  );
}

function submitSchedule() {
  const request = selectedRequest.value;

  if (!request) return;

  if (!request.confirmation) {
    window.alert(
      "The buyer must confirm the updated listing before scheduling.",
    );
    return;
  }

  if (
    !sellerPhone.value.trim() ||
    !campusLocationId.value ||
    !meetingDate.value ||
    !meetingTime.value
  ) {
    window.alert("Please fill in all required fields.");
    return;
  }

  if (meetingDate.value < today) {
    window.alert("Please select today or a future date.");
    return;
  }

  const session = authSession.value.version;
  const meetingAt = parseCampusMeeting(
    `${meetingDate.value}T${meetingTime.value}:00`,
  ).toISOString();

  const payload: AcceptListingRequestPayload = {
    seller_phone: sellerPhone.value.trim(),
    campus_location_id: Number(campusLocationId.value),
    seller_message: sellerMessage.value.trim(),
    meeting_at: meetingAt,
  };

  acceptMutation.mutate(
    {
      requestId: request.id,
      payload,
    },
    {
      onSuccess: () => {
        if (session !== authSession.value.version) return;
        toast.success("Request accepted and meeting scheduled.");

        showScheduleModal.value = false;
        selectedRequest.value = null;

        void refetch();
      },
      onError: () => {
        if (session !== authSession.value.version) return;
        toast.error("The request could not be accepted and scheduled.");
      },
    },
  );
}

// Release schedule
async function releaseSchedule(request: ListingRequest) {
  const session = authSession.value.version;
  const action = {
    listingId: request.listing.id,
    payload: {
      listing_request_id: request.id,
      expected_state_version: request.state_version,
    },
  };
  const confirmed = await requestConfirmation({
    title: "Release meeting schedule?",
    message:
      "Are you sure the meeting was unsuccessful and you want to release this schedule?",
    confirmLabel: "Release schedule",
  });
  if (!confirmed || session !== authSession.value.version) return;

  releaseMutation.mutate(action, {
    onSuccess: () => {
      if (session !== authSession.value.version) return;
      window.alert("Schedule released successfully.");
      void refetch();
    },
    onError: (error) => {
      if (session !== authSession.value.version || isBrowseReservationConflict(error)) return;
      window.alert("Failed to release schedule. Please try again.");
    },
  });
}

// Complete listing
async function markAsDone(request: ListingRequest) {
  const session = authSession.value.version;
  const action = {
    listingId: request.listing.id,
    payload: {
      listing_request_id: request.id,
      expected_state_version: request.state_version,
    },
  };
  const confirmed = await requestConfirmation({
    title: "Mark listing as sold?",
    message:
      "Confirm that the transaction is completed and this item has been sold?",
    confirmLabel: "Mark as sold",
  });
  if (!confirmed || session !== authSession.value.version) return;

  completeMutation.mutate(action, {
    onSuccess: () => {
      if (session !== authSession.value.version) return;
      window.alert("Listing marked as completed.");
      void refetch();
    },
    onError: (error) => {
      if (session !== authSession.value.version || isBrowseReservationConflict(error)) return;
      window.alert("Failed to complete listing. Please try again.");
    },
  });
}
</script>

<template>
  <main class="seller-requests-page">
    <!-- PAGE HEADER -->
    <PageHero
      :title="heading"
      title-id="seller-requests-heading"
      :description="`Review ${entryLabel}s for listing #${listingId}.`"
      :icon="Inbox"
    />

    <!-- BACK BUTTON -->
    <div class="back-action">
      <RouterLink
        :to="{ name: 'seller-requests-list' }"
        custom
        v-slot="{ navigate }"
      >
        <BaseButton type="button" variant="outline" size="sm" @click="navigate">
          <ArrowLeft :size="16" aria-hidden="true" />
          Back to My Listings
        </BaseButton>
      </RouterLink>
    </div>

    <!-- INCOMING REQUESTS -->
    <BaseCard
      as="section"
      padded
      class="requests-panel"
      aria-labelledby="incoming-requests-title"
    >
      <!-- PANEL HEADER -->
      <header class="panel-heading">
        <div class="heading-icon" aria-hidden="true">
          <Inbox :size="20" />
        </div>

        <div class="heading-copy">
          <h2 id="incoming-requests-title">{{ heading }}</h2>

          <p v-if="sentOffers">Offers you sent using listing #{{ listingId }}.</p>
          <p v-else-if="offerView">Offers received for listing #{{ listingId }}.</p>
          <p v-else>Requests sent by students for listing #{{ listingId }}.</p>
        </div>

        <div class="request-heading-actions">
          <label v-if="offerView" class="status-filter">
            <span>Search</span>
            <input v-model="offerSearch" type="search" placeholder="Search offers..." />
          </label>
          <label class="status-filter">
            <span>Status</span>
            <select v-model="statusFilter">
              <option value="">All statuses</option>
              <option value="pending">Pending</option>
              <option value="accepted">Accepted</option>
              <option value="rejected">Rejected</option>
              <option value="cancelled">Cancelled</option>
              <option v-if="offerView" value="completed">Completed</option>
            </select>
          </label>
          <span class="request-count">
            <strong>{{ requestList.length }}</strong>
            {{ requestList.length === 1 ? entryLabel : entryLabel + "s" }}
          </span>
        </div>
      </header>

      <!-- LOADING -->
      <BaseEmptyState
        v-if="isLoading"
        :title="`Loading ${entryLabel}s...`"
        :description="`Please wait while we load the ${entryLabel}s.`"
      >
        <template #icon>
          <Inbox :size="34" />
        </template>
      </BaseEmptyState>

      <!-- ERROR -->
      <BaseEmptyState
        v-else-if="isError"
        :title="offerView ? 'Offers could not be loaded' : 'Requests could not be loaded'"
        :description="errorMessage || 'Please try again in a moment.'"
      >
        <template #icon>
          <Inbox :size="34" />
        </template>

        <template #action>
          <BaseButton size="sm" @click="refetch()"> Try Again </BaseButton>
        </template>
      </BaseEmptyState>

      <!-- EMPTY -->
      <BaseEmptyState
        v-else-if="!requestList.length"
        :title="
          statusFilter ? `No ${statusFilter} ${entryLabel}s` : `No ${entryLabel}s yet`
        "
        :description="
          offerView
            ? (statusFilter || offerSearch ? 'No offers match these filters.' : 'There are no offers for this listing yet.')
            : (statusFilter ? 'No requests for this status were found. Choose another status to see more.' : 'Requests from students for this listing will appear here.')
        "
      >
        <template #icon>
          <Inbox :size="34" />
        </template>
        <template v-if="statusFilter || offerSearch" #action>
          <BaseButton variant="outline" size="sm" @click="statusFilter = ''; offerSearch = ''">
            {{ offerView ? "Clear filters" : "Show all requests" }}
          </BaseButton>
        </template>
      </BaseEmptyState>

      <!-- REQUEST TABLE -->
      <div v-else class="table-wrapper">
        <table class="requests-table">
          <thead>
            <tr>
              <th>No.</th>
              <th>{{ sentOffers ? "Recipient" : offerView ? "Provider" : "Buyer" }}</th>
              <th>Message</th>
              <th>Request Date</th>
              <th>Status</th>
              <th>Action</th>
            </tr>
          </thead>

          <tbody>
            <tr
              v-for="(request, index) in requestList"
              :id="`request-row-${request.id}`"
              :key="request.id"
              :class="{ 'request-row-selected': requestSearch === request.id || linkedTransactionId === request.id }"
            >
              <td class="number-cell">
                {{ index + 1 }}
              </td>

              <td class="buyer-name">
                <template v-if="request.intent === 'browse_request'">
                  {{ request.requester?.name || "Unknown student" }}
                </template>
                <template v-else>
                  {{ (sentOffers ? request.recipient.name : request.initiator.name) || "Unknown student" }}
                  <span v-if="offerView" class="request-origin">
                    {{ sentOffers ? request.target_listing.title : request.source_listing?.title }}
                  </span>
                  <span v-else class="request-origin">Matched Request</span>
                </template>
              </td>

              <td class="request-message">
                {{ request.message || "No message" }}
              </td>

              <td class="request-date">
                {{ formatDate(request.created_at) }}
              </td>

              <td>
                <span
                  v-if="request.intent === 'browse_request'"
                  class="status-badge"
                  :class="
                    request.status === 'accepted' &&
                    request.listing.status === 'sold'
                      ? 'status-completed'
                      : statusClass(request.status)
                  "
                >
                  {{
                    request.status === "accepted" &&
                    request.listing.status === "sold"
                      ? "Complete"
                      : request.status
                  }}
                </span>
                <span v-else :class="['status-badge', statusClass(request.status)]">
                  {{ transactionStatusLabel(request) }}
                </span>
              </td>

              <!-- ACTIONS -->
              <td class="action-cell">
                <div v-if="request.intent !== 'browse_request'" class="action-buttons">
                  <button type="button" class="accept-button" @click="openTransaction(request.id)">
                    {{ offerView ? "View Offer" : "View Request" }}
                  </button>
                </div>
                <!-- Pending requests ready for seller action -->
                <div
                  v-else-if="request.status === 'pending' && request.confirmation"
                  class="action-buttons"
                >
                  <button
                    type="button"
                    class="accept-button"
                    :disabled="
                      isSubmitting ||
                      request.listing.status === 'reserved' ||
                      request.listing.status === 'sold'
                    "
                    @click="openScheduleModal(request)"
                  >
                    Accept &amp; Schedule
                  </button>

                  <button
                    type="button"
                    class="reject-button"
                    :disabled="isSubmitting"
                    @click="rejectRequest(request)"
                  >
                    Reject
                  </button>
                </div>

                <!-- Waiting for buyer confirmation -->
                <span
                  v-else-if="request.status === 'pending'"
                  class="confirmation-hint"
                >
                  Waiting for buyer confirmation
                </span>

                <!-- Accepted and reserved listing -->
                <div
                  v-else-if="
                    request.status === 'accepted' &&
                    request.listing.status === 'reserved'
                  "
                  class="schedule-actions"
                >
                  <button
                    type="button"
                    class="release-button"
                    :disabled="isSubmitting"
                    @click="releaseSchedule(request)"
                  >
                    Release Schedule
                  </button>

                  <button
                    type="button"
                    class="complete-button"
                    :disabled="isSubmitting"
                    @click="markAsDone(request)"
                  >
                    Mark as Done
                  </button>
                </div>

                <!-- Other statuses -->
                <span v-else class="no-action"> — </span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <BaseButton
        v-if="offerView && offers.hasNextPage.value"
        type="button"
        variant="outline"
        size="sm"
        :disabled="offers.isFetchingNextPage.value"
        @click="offers.fetchNextPage()"
      >
        {{ offers.isFetchingNextPage.value ? "Loading…" : "Load more offers" }}
      </BaseButton>
    </BaseCard>

    <MatchedRequestDialog
      v-if="linkedTransactionId !== null"
      :key="`${listingId}:${offerView}:${linkedTransactionId}`"
      :transaction-id="linkedTransactionId"
      :listing-id="listingId"
      :intent="offerView ? 'matched_offer' : 'matched_request'"
      :box="sentOffers ? 'outgoing' : 'incoming'"
      @close="closeTransaction"
    />

    <!-- SCHEDULE MODAL -->
    <div
      v-if="showScheduleModal"
      class="modal-overlay"
      @click.self="closeScheduleModal"
    >
      <div
        class="schedule-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="schedule-modal-title"
      >
        <div class="modal-header">
          <div>
            <span class="modal-eyebrow"> CAMPUS MARKETPLACE </span>

            <h2 id="schedule-modal-title">Schedule Meeting</h2>

            <p>
              Arrange a meeting with
              {{ selectedRequest?.requester?.name }}.
            </p>
          </div>

          <button
            type="button"
            class="close-button"
            aria-label="Close modal"
            :disabled="acceptMutation.isPending.value"
            @click="closeScheduleModal"
          >
            &times;
          </button>
        </div>

        <form class="schedule-form" @submit.prevent="submitSchedule">
          <!-- PHONE -->
          <div class="form-group">
            <label for="seller-phone"> Phone Number * </label>

            <input
              id="seller-phone"
              v-model="sellerPhone"
              type="tel"
              maxlength="30"
              placeholder="09xxxxxxxxx"
              required
            />
          </div>

          <!-- CAMPUS LOCATION -->
          <div class="form-group">
            <label for="campus-location"> Campus Location * </label>

            <select
              id="campus-location"
              v-model="campusLocationId"
              required
              :disabled="isLocationsLoading || isLocationsError"
            >
              <option value="" disabled>
                {{
                  isLocationsLoading
                    ? "Loading locations..."
                    : "Select campus location"
                }}
              </option>

              <option
                v-for="location in activeLocations"
                :key="location.id"
                :value="location.id"
              >
                {{ location.display_name }}
              </option>
            </select>

            <p v-if="isLocationsError" class="field-error">
              Failed to load campus locations.
            </p>

            <p
              v-else-if="!isLocationsLoading && activeLocations.length === 0"
              class="field-error"
            >
              No active campus locations available.
            </p>
          </div>

          <!-- SELLER MESSAGE -->
          <div class="form-group">
            <label for="seller-message"> Message to Buyer </label>

            <textarea
              id="seller-message"
              v-model="sellerMessage"
              rows="3"
              maxlength="2000"
              placeholder="Please meet me near the main entrance."
            />
          </div>

          <!-- MEETING DATE -->
          <div class="form-group">
            <label for="meeting-date"> Meeting Date * </label>

            <input
              id="meeting-date"
              v-model="meetingDate"
              type="date"
              :min="today"
              required
            />
          </div>

          <!-- MEETING TIME -->
          <div class="form-group">
            <label for="meeting-time"> Meeting Time * </label>

            <input
              id="meeting-time"
              v-model="meetingTime"
              type="time"
              required
            />
          </div>

          <!-- MODAL ACTIONS -->
          <div class="modal-actions">
            <button
              type="button"
              class="cancel-modal-button"
              :disabled="acceptMutation.isPending.value"
              @click="closeScheduleModal"
            >
              Cancel
            </button>

            <button
              type="submit"
              class="submit-schedule-button"
              :disabled="
                acceptMutation.isPending.value ||
                isLocationsLoading ||
                isLocationsError ||
                activeLocations.length === 0
              "
            >
              {{
                acceptMutation.isPending.value
                  ? "Scheduling..."
                  : "Confirm Schedule"
              }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </main>
</template>

<style scoped>
/* ============================================
   MAIN PAGE
============================================ */

.seller-requests-page {
  display: grid;
  gap: 22px;
  width: 100%;
  max-width: 1100px;
  margin: 0 auto;
  min-width: 0;
}

.back-action {
  display: flex;
  justify-content: flex-start;
}

/* ============================================
   REQUEST PANEL
============================================ */

.requests-panel {
  display: grid;
  gap: 20px;
  min-width: 0;
}

.panel-heading {
  display: flex;
  min-width: 0;
  align-items: center;
  gap: 13px;
}

.heading-icon {
  display: grid;
  width: 46px;
  height: 46px;
  flex: none;
  place-items: center;
  border-radius: 13px;
  background: #f4efff;
  color: #6c2dea;
}

.heading-copy {
  min-width: 0;
}

.heading-copy h2 {
  margin: 0;
  color: #101132;
  font-size: 19px;
  font-weight: 750;
}

.heading-copy p {
  margin: 5px 0 0;
  color: #8b8ba3;
  font-size: 13px;
  line-height: 1.6;
}

.request-count {
  display: inline-flex;
  flex: none;
  align-items: center;
  justify-content: center;
  gap: 5px;
  padding: 8px 12px;
  border: 1px solid #e8e5f2;
  border-radius: 7px;
  background: #f6f4fc;
  color: #77748b;
  font-size: 13px;
  white-space: nowrap;
}

.request-count strong {
  color: #6c2dea;
  font-size: 15px;
}

.request-heading-actions {
  display: flex;
  flex-wrap: wrap;
  min-width: 0;
  align-items: center;
  justify-content: flex-end;
  gap: 10px;
  margin-left: auto;
}

.status-filter {
  display: flex;
  align-items: center;
  gap: 8px;
  color: #77748b;
  font-size: 12px;
  font-weight: 650;
  white-space: nowrap;
}

.status-filter select {
  min-width: 140px;
  min-height: 38px;
  padding: 7px 30px 7px 10px;
  border: 1px solid #ded7f2;
  border-radius: 8px;
  background: #fff;
  color: #101132;
  font: inherit;
  font-weight: 600;
}

.status-filter select:focus-visible {
  outline: 2px solid #6c2dea;
  outline-offset: 2px;
}

.status-filter input {
  width: 150px;
  max-width: 100%;
  min-height: 38px;
  padding: 7px 10px;
  border: 1px solid #ded7f2;
  border-radius: 8px;
  font: inherit;
}

.request-origin {
  display: block;
  color: #6f6f85;
  font-size: 11px;
  overflow-wrap: anywhere;
}

/* ============================================
   TABLE
============================================ */

.table-wrapper {
  width: 100%;
  min-width: 0;
  overflow-x: auto;
  border: 1px solid #e8e7f0;
  border-radius: 13px;
  background: #ffffff;
  box-shadow: 0 4px 15px rgba(16, 17, 50, 0.04);
}

.requests-table {
  width: 100%;
  min-width: 960px;
  border-collapse: collapse;
  text-align: left;
}

.requests-table thead {
  background: #f8f6ff;
}

.requests-table th {
  padding: 15px 16px;
  border-bottom: 1px solid #e8e7f0;
  color: #101132;
  font-size: 12px;
  font-weight: 800;
  text-align: left;
  white-space: nowrap;
  text-transform: uppercase;
}

.requests-table td {
  padding: 17px 16px;
  border-bottom: 1px solid #eeebf5;
  color: #101132;
  font-size: 13px;
  font-weight: 650;
  vertical-align: middle;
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

.requests-table tbody tr.request-row-selected {
  background: #f1ebff;
}

/* ============================================
   TABLE CONTENT
============================================ */

.number-cell {
  width: 55px;
  color: #89869b !important;
  font-weight: 650;
  white-space: nowrap;
}

.buyer-name {
  min-width: 140px;
  color: #101132 !important;
  font-weight: 700;
  white-space: nowrap;
}

.request-message {
  min-width: 180px;
  max-width: 300px;
  color: #77778e !important;
  line-height: 1.7;
  overflow-wrap: anywhere;
}

.request-date {
  min-width: 150px;
  color: #8b8ba3 !important;
  line-height: 1.6;
  white-space: nowrap;
}

/* ============================================
   STATUS BADGES
============================================ */

.status-badge {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 7px 12px;
  border-radius: 20px;
  font-size: 11px;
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
  border: 1px solid #d7c7ff;
  background: #f4efff;
  color: #6c2dea;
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

.status-scheduled {
  border: 1px solid #d7c7ff;
  background: #f4efff;
  color: #6c2dea;
}

.status-completed {
  border: 1px solid #bbf7d0;
  background: #f0fdf4;
  color: #15803d;
}

/* ============================================
   ACTION BUTTONS
============================================ */

.action-cell {
  min-width: 250px;
  width: 250px;
  white-space: nowrap;
}

.action-buttons {
  display: flex;
  flex-wrap: nowrap;
  align-items: center;
  justify-content: flex-start;
  gap: 7px;
  white-space: nowrap;
}

.action-buttons button {
  display: inline-flex;
  flex: 0 0 auto;
  align-items: center;
  justify-content: center;
  min-height: 32px;
  padding: 6px 9px;
  border: 1px solid transparent;
  border-radius: 8px;
  font-family: inherit;
  font-size: 11px;
  font-weight: 700;
  white-space: nowrap;
  cursor: pointer;
  transition:
    background 0.2s ease,
    border-color 0.2s ease,
    color 0.2s ease,
    transform 0.2s ease;
}

.action-buttons button:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}

.accept-button {
  border-color: #6c2dea;
  background: #6c2dea;
  color: #ffffff;
}

.accept-button:hover:not(:disabled) {
  border-color: #5820c9;
  background: #5820c9;
}

.reject-button {
  border-color: #fecaca;
  background: #ffffff;
  color: #dc2626;
}

.reject-button:hover:not(:disabled) {
  border-color: #dc2626;
  background: #fff1f2;
}

/* Reject should look like a real button */
.reject-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 30px;
  padding: 6px 12px;
  border: 1px solid #dc2626 !important;
  border-radius: 6px;
  background: #dc2626;
  color: #ffffff;
  font-size: 11px;
  font-weight: 700;
  cursor: pointer;
  transition: background 0.2s ease;
}

.reject-button:hover:not(:disabled) {
  background: #b91c1c;
  border-color: #b91c1c !important;
}

.reject-button:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}
.confirmation-hint {
  display: block;
  max-width: 245px;
  margin-top: 8px;
  color: #a16207;
  font-size: 10px;
  line-height: 1.5;
  white-space: normal;
}

.no-action {
  color: #a1a1b5;
  font-size: 13px;
}

/* ============================================
   SCHEDULE MODAL
============================================ */

.modal-overlay {
  position: fixed;
  inset: 0;
  z-index: 1000;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 20px;
  background: rgba(16, 17, 50, 0.55);
  overflow-y: auto;
  backdrop-filter: blur(3px);
}

.schedule-modal {
  width: 100%;
  max-width: 560px;
  max-height: 90vh;
  overflow-y: auto;
  padding: 25px;
  border: 1px solid #e8e5f2;
  border-radius: 16px;
  background: #ffffff;
  box-shadow: 0 20px 50px rgba(16, 17, 50, 0.2);

  /* Hide scrollbar */
  scrollbar-width: none;
  -ms-overflow-style: none;
}

.schedule-modal::-webkit-scrollbar {
  display: none;
}

.modal-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 12px;
  margin-bottom: 22px;
}

.modal-eyebrow {
  color: #6c2dea;
  font-size: 10px;
  font-weight: 800;
  letter-spacing: 1px;
}

.modal-header h2 {
  margin: 7px 0 6px;
  color: #101132;
  font-size: 21px;
  font-weight: 750;
}

.modal-header p {
  margin: 0;
  color: #8b8ba3;
  font-size: 13px;
  line-height: 1.6;
}

.close-button {
  display: grid;
  width: 34px;
  height: 34px;
  flex: none;
  place-items: center;
  border: 1px solid #e8e7f0;
  border-radius: 8px;
  background: #ffffff;
  color: #77748b;
  font-size: 25px;
  line-height: 1;
  cursor: pointer;
  transition: all 0.2s ease;
}

.close-button:hover:not(:disabled) {
  border-color: #d7c7ff;
  background: #f4efff;
  color: #6c2dea;
}

.close-button:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

/* ============================================
   SCHEDULE FORM
============================================ */

.schedule-form {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.form-group {
  display: flex;
  flex-direction: column;
  gap: 7px;
}

.form-group label {
  color: #101132;
  font-size: 13px;
  font-weight: 700;
}

.form-group input,
.form-group select,
.form-group textarea {
  box-sizing: border-box;
  width: 100%;
  padding: 11px 12px;
  border: 1px solid #e1dfeb;
  border-radius: 9px;
  outline: none;
  background: #ffffff;
  color: #101132;
  font-family: inherit;
  font-size: 13px;
  transition:
    border-color 0.2s ease,
    box-shadow 0.2s ease;
}

.form-group input::placeholder,
.form-group textarea::placeholder {
  color: #a1a1b5;
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus {
  border-color: #8f50f8;
  box-shadow: 0 0 0 3px rgba(108, 45, 234, 0.1);
}

.form-group input:disabled,
.form-group select:disabled,
.form-group textarea:disabled {
  background: #f6f6fd;
  cursor: not-allowed;
}

.form-group textarea {
  min-height: 85px;
  resize: vertical;
}

.field-error {
  margin: 0;
  color: #dc2626;
  font-size: 12px;
  line-height: 1.5;
}

/* ============================================
   MODAL ACTIONS
============================================ */

.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 8px;
  padding-top: 16px;
  border-top: 1px solid #eeebf5;
}

.modal-actions button {
  min-height: 40px;
  padding: 10px 16px;
  border: 1px solid transparent;
  border-radius: 8px;
  font-family: inherit;
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.2s ease;
}

.cancel-modal-button {
  border-color: #e8e7f0 !important;
  background: #ffffff;
  color: #55546a;
}

.cancel-modal-button:hover:not(:disabled) {
  background: #f6f6fd;
}

.submit-schedule-button {
  border-color: #6c2dea !important;
  background: #6c2dea;
  color: #ffffff;
}

.submit-schedule-button:hover:not(:disabled) {
  border-color: #5820c9 !important;
  background: #5820c9;
}

.modal-actions button:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

/* ============================================
   RESPONSIVE
============================================ */

@media (max-width: 768px) {
  .seller-requests-page {
    gap: 16px;
  }

  .panel-heading {
    flex-wrap: wrap;
  }

  .request-heading-actions {
    width: 100%;
    justify-content: flex-end;
    margin-left: 0;
  }

  .requests-table th,
  .requests-table td {
    padding: 13px 12px;
  }

  .schedule-modal {
    padding: 20px;
  }
}

@media (max-width: 500px) {
  .heading-copy h2 {
    font-size: 17px;
  }

  .heading-copy p {
    font-size: 12px;
  }

  .schedule-modal {
    padding: 18px;
  }

  .modal-actions {
    flex-direction: column-reverse;
  }

  .modal-actions button {
    width: 100%;
  }
}

/* Release and Complete actions */
.schedule-actions {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: nowrap;
}

.schedule-actions button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 30px;
  padding: 6px 10px;
  border: 1px solid transparent;
  border-radius: 6px;
  font-family: inherit;
  font-size: 11px;
  font-weight: 700;
  white-space: nowrap;
  cursor: pointer;
  transition: background 0.2s ease;
}

.release-button {
  border-color: #f59e0b;
  background: #f59e0b;
  color: #ffffff;
}

.release-button:hover:not(:disabled) {
  background: #d97706;
  border-color: #d97706;
}

.complete-button {
  border-color: #16a34a;
  background: #16a34a;
  color: #ffffff;
}

.complete-button:hover:not(:disabled) {
  background: #15803d;
  border-color: #15803d;
}

.schedule-actions button:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

@media (max-width: 768px) {
  .schedule-actions {
    flex-wrap: nowrap;
  }
}
</style>
