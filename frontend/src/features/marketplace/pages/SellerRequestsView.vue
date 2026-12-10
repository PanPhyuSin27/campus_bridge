<script setup lang="ts">
import { computed, nextTick, ref, watch, watchEffect } from "vue";
import { ArrowLeft, Hourglass } from "@lucide/vue";
import { RouterLink, useRoute, useRouter } from "vue-router";

import BaseButton from "@/components/ui/BaseButton.vue";
import BaseModal from "@/components/ui/BaseModal.vue";
import MarketplaceHistoryFrame from "../components/MarketplaceHistoryFrame.vue";
import MarketplaceHistoryAction from "../components/MarketplaceHistoryAction.vue";
import MarketplaceHistoryTable from "../components/MarketplaceHistoryTable.vue";
import { useToast } from "@/composables/useToast";
import { requestConfirmation } from "@/composables/useConfirmationDialog";
import { authSession } from "@/modules/auth/authToken";
import { ITEMS_PER_PAGE } from "@/constants/pagination";
import MatchedRequestDialog from "../components/MatchedRequestDialog.vue";
import {
  useActOnTransaction,
  useRefreshMarketplaceTransactions,
  useTransactionHistory,
} from "../composables/useMarketplaceTransactions";
import type { MarketplaceTransaction } from "../types/marketplaceTransactions";
import {
  currentCampusDate,
  historyStatus,
  historyStatusQuery,
  type HistoryStatusFilter,
  marketplaceCompletionConfirmation,
  parseCampusMeeting,
  requestLinkId,
  listingManagementRestriction,
  transactionError,
} from "../utils/marketplaceTransactionMessages";

import {
  useIncomingMarketplaceRequestHistory,
  useUpdateRequestStatus,
  useCampusLocations,
  useAcceptListingRequest,
  useReleaseSchedule,
  useCompleteListing,
  isBrowseReservationConflict,
} from "../composables/useMarketplace";

import type {
  ListingRequest,
  AcceptListingRequestPayload,
  MarketplaceHistoryRow,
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
const statusFilter = ref<HistoryStatusFilter | "">("");
const searchQuery = ref("");
const page = ref(1);
const linkedRequestId = computed(() => requestLinkId(route.query.request));
const linkedTransactionId = computed(() => requestLinkId(route.query.transaction));
const providerTransactionId = ref<number | null>(null);
const providerTransactionRevealed = ref(false);

watch([listingId, offerView, linkedRequestId], () => {
  statusFilter.value = "";
  searchQuery.value = "";
  page.value = 1;
}, { flush: "sync" });

watch([statusFilter, searchQuery], () => {
  page.value = 1;
}, { flush: "sync" });

const requests = useIncomingMarketplaceRequestHistory(
  () => listingId.value,
  () => ({
    status: historyStatusQuery(statusFilter.value),
    search: searchQuery.value.trim(),
  }),
  () => page.value,
  () => offerView.value === null,
);
const offers = useTransactionHistory(
  () => ({
    intent: "matched_offer",
    status: historyStatusQuery(statusFilter.value) || undefined,
    search: searchQuery.value.trim() || undefined,
    ...(sentOffers.value
      ? { box: "outgoing", source_listing_id: listingId.value }
      : { box: "incoming", target_listing_id: listingId.value }),
  }),
  () => page.value,
  () => offerView.value !== null && Number.isSafeInteger(listingId.value) && listingId.value > 0,
);

const currentHistory = computed(() => offerView.value ? offers : requests);
const isLoading = computed(() => currentHistory.value.isLoading.value);
const isError = computed(() => currentHistory.value.isError.value);
const refetch = () => currentHistory.value.refetch();
const requestList = computed(() => {
  if (offerView.value) {
    return (offers.data.value?.data ?? []).filter(
      (row): row is MarketplaceTransaction & { intent: "matched_offer" } => row.intent === "matched_offer",
    );
  }
  return requests.data.value?.data ?? [];
});
const totalRecords = computed(() => currentHistory.value.data.value?.meta.total ?? requestList.value.length);
const lastPage = computed(() => currentHistory.value.data.value?.meta.last_page ?? 1);

watch(() => currentHistory.value.data.value?.meta.last_page, (pages) => {
  if (pages !== undefined && page.value > pages) page.value = pages;
});

const requestRevealed = ref(false);

watch([listingId, offerView, linkedRequestId, linkedTransactionId], () => {
  requestRevealed.value = false;
  providerTransactionId.value = null;
  providerTransactionRevealed.value = false;
}, { flush: "sync" });

const pendingRequestId = computed(() => (
  offerView.value === null && linkedTransactionId.value === null && !requestRevealed.value
  && !statusFilter.value && !searchQuery.value.trim() ? linkedRequestId.value : null
));
const visibleLinkedRequestId = computed(() => {
  const id = pendingRequestId.value;
  return id !== null && requestList.value.some((row) => row.intent === "browse_request" && row.id === id)
    ? id : null;
});

watchEffect(() => {
  if (pendingRequestId.value !== null && visibleLinkedRequestId.value === null
    && page.value < lastPage.value && !requests.isFetching.value && !requests.isError.value) {
    page.value += 1;
  }
});

watch([listingId, visibleLinkedRequestId], async ([, id], _, onCleanup) => {
  if (id === null) return;
  let current = true;
  onCleanup(() => { current = false; });
  await nextTick();
  if (!current) return;
  const row = document.getElementById(`browse-request-${id}`);
  if (!row) return;

  requestRevealed.value = true;
  row.scrollIntoView({ block: "center", inline: "nearest" });
}, { immediate: true });

const visibleProviderTransactionId = computed(() => {
  const id = providerTransactionId.value;
  return id !== null && requestList.value.some((row) => row.intent !== "browse_request" && row.id === id
    && (canActOnSchedule(row, "release") || canActOnSchedule(row, "complete")))
    ? id : null;
});

watchEffect(() => {
  const history = currentHistory.value;
  if (!waitingOffers.value && providerTransactionId.value !== null && !providerTransactionRevealed.value && visibleProviderTransactionId.value === null
    && page.value < lastPage.value && !history.isFetching.value && !history.isError.value) {
    page.value += 1;
  }
});

watch(visibleProviderTransactionId, (id) => {
  if (id === null || providerTransactionRevealed.value) return;
  providerTransactionRevealed.value = true;
  document.querySelector(`#transaction-${id} .history-actions button`)
    ?.scrollIntoView({ block: "center", inline: "nearest" });
}, { flush: "post" });

function revealProviderTransaction(id: number) {
  statusFilter.value = "";
  searchQuery.value = "";
  page.value = 1;
  providerTransactionId.value = id;
  if (visibleProviderTransactionId.value === null) void refetch();
}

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
const transactionMutation = useActOnTransaction();
const refreshTransactions = useRefreshMarketplaceTransactions();
type ScheduleAction = "release" | "complete";
const pendingScheduleAction = ref<{ id: number; action: ScheduleAction } | null>(null);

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

const today = ref(currentCampusDate());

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
  transactionMutation.reset();
  pendingScheduleAction.value = null;
  statusFilter.value = "";
  searchQuery.value = "";
  if (linkedRequestId.value !== null || linkedTransactionId.value !== null) {
    const { request, transaction, ...query } = route.query;
    void router.replace({ query });
  }
}, { flush: "sync" });

const isSubmitting = computed(
  () =>
    acceptMutation.isPending.value ||
    statusMutation.isPending.value ||
    pendingScheduleAction.value !== null,
);

function canActOnSchedule(request: MarketplaceHistoryRow, action: ScheduleAction): boolean {
  if (request.status !== "accepted") return false;
  if (request.intent === "browse_request") return request.listing.status === "reserved";
  return request.viewer_role === "provider" && request.allowed_actions.includes(action);
}

function completionRestriction(request: MarketplaceHistoryRow): string {
  if (request.intent !== "browse_request") return "";
  if (!request.confirmation) return "The buyer must confirm before completion.";
  const meetingAt = request.meeting_at ? Date.parse(request.meeting_at) : NaN;
  if (!Number.isFinite(meetingAt)) return "A meeting must be scheduled before completion.";
  return "";
}

function showActionError(error: unknown, fallback: string) {
  const feedback = transactionError(error, false, undefined, fallback);
  toast.error(feedback.text);
  if (feedback.refresh) void refetch();
}

function openScheduleModal(request: ListingRequest) {
  if (!request.confirmation) {
    toast.error(
      "The buyer must confirm the updated listing before you can schedule a meeting.",
    );
    return;
  }

  if (listingManagementRestriction(request.listing.status)) {
    toast.error("This listing is no longer available.");
    return;
  }

  today.value = currentCampusDate();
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

async function rejectRequest(request: ListingRequest) {
  if (isSubmitting.value) return;
  const session = authSession.value.version;
  const confirmed = await requestConfirmation({
    title: "Reject marketplace request?",
    message: `Are you sure you want to reject the request from ${request.requester?.name || "this buyer"}?`,
    confirmLabel: "Reject request",
  });
  if (!confirmed || isSubmitting.value || session !== authSession.value.version) return;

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
      onError: (error) => {
        if (session !== authSession.value.version) return;
        showActionError(error, "Unable to reject the request. Please try again.");
      },
    },
  );
}

function submitSchedule() {
  const request = selectedRequest.value;

  if (!request || isSubmitting.value) return;

  if (!request.confirmation) {
    toast.error(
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
    toast.error("Please fill in all required fields.");
    return;
  }

  const meeting = parseCampusMeeting(`${meetingDate.value}T${meetingTime.value}:00`);
  if (!Number.isFinite(meeting.getTime()) || meeting.getTime() <= Date.now()) {
    toast.error("Choose a future meeting time in Myanmar time.");
    return;
  }

  const session = authSession.value.version;

  const payload: AcceptListingRequestPayload = {
    seller_phone: sellerPhone.value.trim(),
    campus_location_id: Number(campusLocationId.value),
    seller_message: sellerMessage.value.trim(),
    meeting_at: meeting.toISOString(),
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
      onError: (error) => {
        if (session !== authSession.value.version) return;
        showActionError(error, "Unable to schedule the meeting. Review the form and try again.");
      },
    },
  );
}

async function actOnSchedule(request: MarketplaceHistoryRow, action: ScheduleAction) {
  const completing = action === "complete";
  if (isSubmitting.value || !canActOnSchedule(request, action) || (completing && completionRestriction(request))) return;

  const session = authSession.value.version;
  const confirmed = await requestConfirmation(completing ? marketplaceCompletionConfirmation : {
    title: "Release meeting schedule?",
    message: request.intent === "browse_request"
      ? "Release the reservation so the listing can accept requests again."
      : "Release the reservations for both listings. Eligible listings will become available again.",
    confirmLabel: "Release schedule",
  });
  if (!confirmed || isSubmitting.value || session !== authSession.value.version) return;

  pendingScheduleAction.value = { id: request.id, action };
  const revision = { expected_state_version: request.state_version };
  const listingIds = request.intent === "browse_request"
    ? [request.listing.id] : [request.source_listing?.id, request.target_listing.id];
  try {
    if (request.intent === "browse_request") {
      const mutation = completing ? completeMutation : releaseMutation;
      await mutation.mutateAsync({ listingId: request.listing.id, payload: { listing_request_id: request.id, ...revision } });
    } else {
      await transactionMutation.mutateAsync({ id: request.id, action, payload: revision });
    }
    if (session !== authSession.value.version) return;
    toast.success(completing ? "Transaction completed successfully." : "Schedule released successfully.");
    if (request.intent !== "browse_request") await refreshTransactions(listingIds);
  } catch (error) {
    if (session !== authSession.value.version) return;
    const fallback = completing ? "Unable to complete the transaction. Please try again." : "Unable to release the schedule. Please try again.";
    if (request.intent === "browse_request") {
      if (!isBrowseReservationConflict(error)) showActionError(error, fallback);
    } else {
      const feedback = transactionError(error, false, undefined, fallback);
      toast.error(feedback.text);
      if (feedback.refresh) await refreshTransactions(listingIds);
    }
  } finally {
    if (session === authSession.value.version) pendingScheduleAction.value = null;
  }
}
</script>

<template>
  <MarketplaceHistoryFrame
    v-model:search="searchQuery"
    v-model:status="statusFilter"
    :title="heading"
    :description="`Review ${entryLabel}s for listing #${listingId}.`"
    :entry="entryLabel"
    :count="totalRecords"
    :current-page="page"
    :last-page="lastPage"
    :per-page="currentHistory.data.value?.meta.per_page ?? ITEMS_PER_PAGE"
    :loading="isLoading"
    :busy="currentHistory.isFetching.value"
    :failed="isError"
    :empty-description="`New ${entryLabel}s for this listing will appear here.`"
    @retry="refetch()"
    @page="page = $event"
  >
    <template #navigation>
      <div>
        <RouterLink :to="{ name: 'seller-requests-list' }" custom v-slot="{ navigate }">
          <BaseButton variant="outline" size="sm" @click="navigate">
            <ArrowLeft :size="16" aria-hidden="true" />
            Back to My Listings
          </BaseButton>
        </RouterLink>
      </div>
    </template>

    <MarketplaceHistoryTable
      :rows="requestList"
      :box="sentOffers ? 'outgoing' : 'incoming'"
      browse-row-prefix="browse-request"
    >
      <template #actions="{ request }">
        <template v-if="canActOnSchedule(request, 'release') || canActOnSchedule(request, 'complete')">
          <div class="history-actions">
            <MarketplaceHistoryAction
              v-if="canActOnSchedule(request, 'release')"
              variant="warning"
              :disabled="isSubmitting"
              @click="actOnSchedule(request, 'release')"
            >
              {{ pendingScheduleAction?.id === request.id && pendingScheduleAction.action === 'release' ? "Releasing…" : "Release Schedule" }}
            </MarketplaceHistoryAction>
            <MarketplaceHistoryAction
              v-if="canActOnSchedule(request, 'complete')"
              variant="green"
              :disabled="isSubmitting || Boolean(completionRestriction(request))"
              :aria-describedby="completionRestriction(request) ? `completion-hint-${request.id}` : undefined"
              @click="actOnSchedule(request, 'complete')"
            >
              {{ pendingScheduleAction?.id === request.id && pendingScheduleAction.action === 'complete' ? "Completing…" : "Mark as Done" }}
            </MarketplaceHistoryAction>
          </div>
          <p v-if="completionRestriction(request)" :id="`completion-hint-${request.id}`" class="action-hint">
            {{ completionRestriction(request) }}
          </p>
        </template>
        <div v-else-if="request.intent !== 'browse_request'" class="history-actions">
          <MarketplaceHistoryAction view @click="openTransaction(request.id)">
            {{ request.status === "accepted" ? "View Schedule" : offerView ? "View Offer" : "View Request" }}
          </MarketplaceHistoryAction>
        </div>
        <span
          v-else-if="request.status === 'pending' && !request.confirmation"
          class="seller-confirmation-hourglass"
          role="img"
          aria-label="Waiting for requester to confirm the updated listing"
          title="Waiting for requester to confirm the updated listing"
        >
          <Hourglass :size="19" aria-hidden="true" />
        </span>
        <div v-else-if="request.status === 'pending' && request.confirmation" class="history-actions">
          <MarketplaceHistoryAction
            variant="primary"
            :disabled="isSubmitting || Boolean(listingManagementRestriction(request.listing.status))"
            @click="openScheduleModal(request)"
          >
            Accept &amp; Schedule
          </MarketplaceHistoryAction>
          <MarketplaceHistoryAction variant="danger" :disabled="isSubmitting" @click="rejectRequest(request)">
            {{ statusMutation.isPending.value && statusMutation.variables.value?.requestId === request.id ? "Rejecting…" : "Reject" }}
          </MarketplaceHistoryAction>
        </div>
        <span v-else class="action-hint action-hint--empty">—</span>
      </template>
    </MarketplaceHistoryTable>
  </MarketplaceHistoryFrame>

  <MatchedRequestDialog
    v-if="linkedTransactionId !== null && providerTransactionId === null"
    :key="`${listingId}:${offerView}:${linkedTransactionId}`"
    :transaction-id="linkedTransactionId"
    :listing-id="listingId"
    :intent="offerView ? 'matched_offer' : 'matched_request'"
    :box="sentOffers ? 'outgoing' : 'incoming'"
    reveal-provider-actions
    @close="closeTransaction"
    @reveal="revealProviderTransaction"
  />

  <BaseModal
    v-if="selectedRequest"
    :model-value="showScheduleModal"
    title="Schedule Meeting"
    :subtitle="`Arrange a meeting with ${selectedRequest?.requester?.name || 'the buyer'}.`"
    manage-focus
    :dismissible="!acceptMutation.isPending.value"
    @close="closeScheduleModal"
  >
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
        <label for="meeting-time"> Meeting Time (Myanmar time) * </label>

        <input
          id="meeting-time"
          v-model="meetingTime"
          type="time"
          required
        />
      </div>

      <!-- MODAL ACTIONS -->
      <div class="modal-actions">
        <MarketplaceHistoryAction
          type="button"
          variant="outline"
          :disabled="acceptMutation.isPending.value"
          @click="closeScheduleModal"
        >
          Cancel
        </MarketplaceHistoryAction>

        <MarketplaceHistoryAction
          type="submit"
          variant="primary"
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
        </MarketplaceHistoryAction>
      </div>
    </form>
  </BaseModal>
</template>

<style scoped>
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

.seller-confirmation-hourglass {
  display: inline-grid;
  width: 34px;
  height: 34px;
  place-items: center;
  border: 1px solid #f5d58b;
  border-radius: 9px;
  background: #fffbeb;
  color: #b45309;
  cursor: default;
  pointer-events: none;
}

.action-hint--empty {
  display: inline-block;
  width: 100%;
  margin: 0;
  text-align: center;
}

</style>
