<script setup lang="ts">
import { computed, nextTick, ref, watch, watchEffect } from "vue";
import { isAxiosError } from "axios";
import { Hourglass } from "@lucide/vue";
import { onBeforeRouteLeave, useRoute, useRouter } from "vue-router";

import BaseModal from "@/components/ui/BaseModal.vue";
import MarketplaceHistoryFrame from "./MarketplaceHistoryFrame.vue";
import MarketplaceHistoryAction from "./MarketplaceHistoryAction.vue";
import MarketplaceHistoryRowActions, { type HistoryRowAction } from "./MarketplaceHistoryRowActions.vue";
import MarketplaceHistoryTable from "./MarketplaceHistoryTable.vue";
import ListingDetailsModal from "./ListingDetailsModal.vue";
import { useToast } from "@/composables/useToast";
import { requestConfirmation } from "@/composables/useConfirmationDialog";
import { authSession } from "@/modules/auth/authToken";
import { redirectToNotFound } from "@/router/notFoundHandling";
import { MARKETPLACE_ITEMS_PER_PAGE } from "@/constants/pagination";
import MatchedRequestDialog from "./MatchedRequestDialog.vue";
import {
  useActOnTransaction,
  useRefreshMarketplaceTransactions,
  useTransactionHistory,
} from "../composables/useMarketplaceTransactions";
import type { MarketplaceTransaction, MatchedIntent, TransactionBox } from "../types/marketplaceTransactions";
import {
  currentCampusDate,
  historyStatusQuery,
  readHistoryStatusFilter,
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
  useMarketplaceListing,
  isBrowseReservationConflict,
} from "../composables/useMarketplace";

import type {
  ListingRequest,
  AcceptListingRequestPayload,
  MarketplaceHistoryRow,
} from "../types/marketplace";

const props = withDefaults(defineProps<{
  listingId: number | null;
  mode: "incoming-requests" | "sent-offers" | "received-offers";
  embedded?: boolean;
  scopeState?: "ready" | "loading" | "error";
  contextDescription?: string;
}>(), { scopeState: "ready" });
const emit = defineEmits<{ retryScope: [] }>();
const route = useRoute();
const router = useRouter();
const toast = useToast();

const listingId = computed(() => props.listingId);
const selectedListingId = ref<number | null>(null);
const listingDetails = useMarketplaceListing(() => selectedListingId.value ?? 0);
const listingDetailsError = computed(() => listingDetails.isError.value
  ? "Unable to load listing details. Please try again."
  : "");

function openListingDetails(id: number) {
  selectedListingId.value = id;
}

function closeListingDetails(open: boolean) {
  if (!open) selectedListingId.value = null;
}

const usesTransactions = computed(() => props.mode !== "incoming-requests");
const intent = computed<MatchedIntent>(() => usesTransactions.value ? "matched_offer" : "matched_request");
const box = computed<TransactionBox>(() => props.mode === "sent-offers" ? "outgoing" : "incoming");
const headings = {
  "incoming-requests": "Incoming Requests",
  "sent-offers": "Sent Offers",
  "received-offers": "Received Offers",
};
const heading = computed(() => props.embedded && usesTransactions.value ? "Offers" : headings[props.mode]);
const entryLabel = computed(() => intent.value === "matched_offer" ? "offer" : "request");
const scopeReady = computed(() => props.scopeState === "ready"
  && (listingId.value === null || (Number.isSafeInteger(listingId.value) && listingId.value > 0)));
const browserHistory = router.options.history;
const savedFilters = browserHistory.state.marketplaceHistoryFilters as {
  path?: string;
  search?: string;
  status?: HistoryStatusFilter | "";
  page?: number;
} | undefined;
const restore = props.embedded && savedFilters?.path === route.fullPath ? savedFilters : undefined;
const linkedRequestId = computed(() => requestLinkId(route.query.request));
const linkedTransactionId = computed(() => requestLinkId(route.query.transaction));
const linkedSearch = computed(() => typeof route.query.search === "string" ? route.query.search.trim().slice(0, 255) : "");
const linkedStatus = computed(() => readHistoryStatusFilter(route.query.status));
const linkedPage = computed(() => linkedRequestId.value === null ? requestLinkId(route.query.page) ?? 1 : 1);
const statusFilter = ref<HistoryStatusFilter | "">(restore?.status ?? linkedStatus.value);
const searchQuery = ref(restore?.search ?? linkedSearch.value);
const page = ref(restore?.page ?? linkedPage.value);
const providerTransactionId = ref<number | null>(null);
const providerTransactionRevealed = ref(false);
onBeforeRouteLeave((to, from) => {
  if (!props.embedded || to.name !== "marketplace-detail" || browserHistory.location !== from.fullPath) return;

  // Keep the filters on the origin entry so the detail page and browser Back restore the same view.
  browserHistory.replace(from.fullPath, {
    marketplaceHistoryFilters: { path: from.fullPath, search: searchQuery.value, status: statusFilter.value, page: page.value },
  });
});

watch([() => props.embedded ? route.query.item : listingId.value, () => props.mode, linkedRequestId], () => {
  if (!props.embedded) {
    statusFilter.value = "";
    searchQuery.value = "";
  }
  page.value = linkedPage.value;
}, { flush: "sync" });

watch([statusFilter, searchQuery], () => {
  page.value = 1;
}, { flush: "sync" });

watch([linkedSearch, linkedStatus, linkedPage], () => {
  searchQuery.value = linkedSearch.value;
  statusFilter.value = linkedStatus.value;
  page.value = linkedPage.value;
});

const requests = useIncomingMarketplaceRequestHistory(
  () => listingId.value,
  () => ({
    status: historyStatusQuery(statusFilter.value),
    search: searchQuery.value.trim(),
  }),
  () => page.value,
  () => scopeReady.value && !usesTransactions.value,
);
const transactions = useTransactionHistory(
  () => ({
    box: box.value,
    intent: intent.value,
    status: historyStatusQuery(statusFilter.value) || undefined,
    search: searchQuery.value.trim() || undefined,
    ...(box.value === "outgoing"
      ? { source_listing_id: listingId.value ?? undefined }
      : { target_listing_id: listingId.value ?? undefined }),
  }),
  () => page.value,
  () => scopeReady.value && usesTransactions.value,
);

const currentHistory = computed(() => usesTransactions.value ? transactions : requests);
const isLoading = computed(() => props.scopeState === "loading" || currentHistory.value.isLoading.value);
const isError = computed(() => props.scopeState === "error" || currentHistory.value.isError.value);
const refetch = () => currentHistory.value.refetch();
const requestList = computed<MarketplaceHistoryRow[]>(() => {
  if (!scopeReady.value) return [];
  if (usesTransactions.value) {
    return (transactions.data.value?.data ?? []).filter(
      (row): row is MarketplaceTransaction & { intent: MatchedIntent } => row.intent === intent.value,
    );
  }
  return requests.data.value?.data ?? [];
});
const totalRecords = computed(() => scopeReady.value
  ? currentHistory.value.data.value?.meta.total ?? requestList.value.length
  : 0);
const lastPage = computed(() => currentHistory.value.data.value?.meta.last_page ?? 1);

function retry() {
  if (props.scopeState === "error") {
    emit("retryScope");
  } else {
    void refetch();
  }
}

function clearLinkedFilters() {
  const { search, status, page: linked, ...query } = route.query;
  if (search !== undefined || status !== undefined || linked !== undefined) {
    void router.replace({ query, hash: route.hash });
  }
}

watch(() => currentHistory.value.data.value?.meta.last_page, (pages) => {
  if (scopeReady.value && pages !== undefined && page.value > pages) page.value = pages;
});

const requestRevealed = ref(false);

watch([listingId, () => props.mode, linkedRequestId, linkedTransactionId], () => {
  requestRevealed.value = false;
  providerTransactionId.value = null;
  providerTransactionRevealed.value = false;
}, { flush: "sync" });

const pendingRequestId = computed(() => (
  scopeReady.value && !usesTransactions.value && linkedTransactionId.value === null && !requestRevealed.value ? linkedRequestId.value : null
));
const visibleLinkedRequestId = computed(() => {
  const id = pendingRequestId.value;
  return id !== null && requestList.value.some((row) => row.intent === "browse_request" && row.id === id)
    ? id : null;
});

watchEffect(() => {
  if (pendingRequestId.value === null || visibleLinkedRequestId.value !== null) return;

  const meta = requests.data.value?.meta;
  if (!meta || requests.isError.value || requests.isFetching.value) return;
  if (meta.current_page !== page.value) return;

  if (page.value < lastPage.value) {
    page.value += 1;
    return;
  }

  // The complete authorized history was scanned and the requested request is
  // not present anywhere in it.
  redirectToNotFound(router);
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
  if (providerTransactionId.value !== null && !providerTransactionRevealed.value && visibleProviderTransactionId.value === null
    && history.data.value?.meta.current_page === page.value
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
  void router.replace({ query, hash: route.hash });
}

function openTransaction(id: number) {
  const { request, ...query } = route.query;
  void router.push({ query: { ...query, transaction: String(id) }, hash: route.hash });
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

watch([listingId, () => props.mode], () => {
  showScheduleModal.value = false;
  selectedRequest.value = null;
}, { flush: "sync" });

const sellerPhone = ref("");
const campusLocationId = ref<number | "">("");
const sellerMessage = ref("");
const meetingDate = ref("");
const meetingTime = ref("");
const scheduleFieldErrors = ref({ phone: "", location: "", date: "", time: "", form: "" });

function clearScheduleErrors() {
  scheduleFieldErrors.value = { phone: "", location: "", date: "", time: "", form: "" };
}

const today = ref(currentCampusDate());

watch(authSession, () => {
  showScheduleModal.value = false;
  selectedRequest.value = null;
  sellerPhone.value = "";
  campusLocationId.value = "";
  sellerMessage.value = "";
  meetingDate.value = "";
  meetingTime.value = "";
  clearScheduleErrors();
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
  clearScheduleErrors();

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
        seller_message: "Your request has been rejected by the seller.",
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
  clearScheduleErrors();

  if (!request.confirmation) {
    toast.error(
      "The buyer must confirm the updated listing before scheduling.",
    );
    return;
  }

  if (!sellerPhone.value.trim()) scheduleFieldErrors.value.phone = "Phone number is required.";
  else if (!/^[0-9+\-\s()]{7,30}$/.test(sellerPhone.value.trim())) {
    scheduleFieldErrors.value.phone = "Please enter a valid phone number.";
  }
  if (!campusLocationId.value) scheduleFieldErrors.value.location = "Please select a campus location.";
  if (!meetingDate.value) scheduleFieldErrors.value.date = "Meeting date is required.";
  if (!meetingTime.value) scheduleFieldErrors.value.time = "Meeting time is required.";
  if (Object.values(scheduleFieldErrors.value).some(Boolean)) {
    return;
  }

  const meeting = parseCampusMeeting(`${meetingDate.value}T${meetingTime.value}:00`);
  if (!Number.isFinite(meeting.getTime()) || meeting.getTime() <= Date.now()) {
    scheduleFieldErrors.value.time = "Choose a future meeting time in Myanmar time.";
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

        const response = isAxiosError<{
          errors?: Record<string, string[] | string>;
          message?: string;
        }>(error)
          ? error.response?.data
          : undefined;

        if (response?.errors) {
          const fieldMap: Record<
            string,
            keyof typeof scheduleFieldErrors.value
          > = {
            seller_phone: "phone",
            campus_location_id: "location",
            meeting_at: "date",
          };

          const unassigned: string[] = [];

          for (const [key, rawMessages] of Object.entries(response.errors)) {
            const field = fieldMap[key];
            const message = Array.isArray(rawMessages)
              ? rawMessages[0]
              : rawMessages;

            if (field !== undefined && message !== undefined) {
              scheduleFieldErrors.value[field] = message;
            } else if (message) {
              unassigned.push(message);
            }
          }

          if (unassigned.length) {
            scheduleFieldErrors.value.form = unassigned.join(" ");
          }
        } else {
          showActionError(
            error,
            "Unable to schedule the meeting. Review the form and try again.",
          );
        }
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

function rowActions(request: MarketplaceHistoryRow): HistoryRowAction[] {
  const canRelease = canActOnSchedule(request, "release");
  const canComplete = canActOnSchedule(request, "complete");
  const restricted = canComplete ? completionRestriction(request) : "";

  if (canRelease || canComplete) {
    const release: HistoryRowAction = {
      id: "release",
      label: pendingScheduleAction.value?.id === request.id && pendingScheduleAction.value.action === "release"
        ? "Releasing…" : "Release Schedule",
      variant: "warning",
      disabled: isSubmitting.value,
      run: () => { void actOnSchedule(request, "release"); },
    };
    const complete: HistoryRowAction = {
      id: "complete",
      label: pendingScheduleAction.value?.id === request.id && pendingScheduleAction.value.action === "complete"
        ? "Completing…" : "Mark as Done",
      variant: "green",
      disabled: isSubmitting.value || Boolean(restricted),
      describedBy: restricted ? `completion-hint-${request.id}` : undefined,
      run: () => { void actOnSchedule(request, "complete"); },
    };
    return [...(canRelease ? [release] : []), ...(canComplete ? [complete] : [])];
  }

  if (request.intent !== "browse_request") {
    return [{
      id: "details",
      label: request.status === "accepted" ? "View Schedule" : entryLabel.value === "offer" ? "View Offer" : "View Request",
      view: true,
      run: () => openTransaction(request.id),
    }];
  }

  if (request.status === "pending" && request.confirmation) {
    const accept: HistoryRowAction = {
      id: "accept",
      label: "Accept & Schedule",
      variant: "primary",
      disabled: isSubmitting.value || Boolean(listingManagementRestriction(request.listing.status)),
      run: () => openScheduleModal(request),
    };
    const reject: HistoryRowAction = {
      id: "reject",
      label: statusMutation.isPending.value && statusMutation.variables.value?.requestId === request.id ? "Rejecting…" : "Reject",
      variant: "danger",
      disabled: isSubmitting.value,
      run: () => { void rejectRequest(request); },
    };
    return [accept, reject];
  }

  return [];
}
</script>

<template>
  <MarketplaceHistoryFrame
    v-model:search="searchQuery"
    v-model:status="statusFilter"
    :title="heading"
    :description="embedded ? contextDescription ?? '' : `Review ${entryLabel}s for listing #${listingId}.`"
    :compact="embedded"
    :entry="entryLabel"
    :count="totalRecords"
    :visible-count="requestList.length"
    :current-page="currentHistory.data.value?.meta.current_page ?? page"
    :last-page="lastPage"
    :per-page="currentHistory.data.value?.meta.per_page ?? MARKETPLACE_ITEMS_PER_PAGE"
    :loading="isLoading"
    :busy="currentHistory.isFetching.value"
    :failed="isError"
    :empty-description="embedded ? `New ${entryLabel}s for the selected items will appear here.` : `New ${entryLabel}s for this listing will appear here.`"
    @retry="retry"
    @clear-scope="clearLinkedFilters"
    @page="page = $event"
  >
    <template #navigation>
      <slot name="navigation" />
    </template>
    <template v-if="$slots.filters" #filters>
      <slot name="filters" />
    </template>

    <MarketplaceHistoryTable
      :rows="requestList"
      :pagination="currentHistory.data.value?.meta"
      :box="box"
      :show-related-listing="embedded"
      browse-row-prefix="browse-request"
      @view-listing="openListingDetails"
    >
      <template #actions="{ request }">
        <MarketplaceHistoryRowActions :actions="rowActions(request)">
          <span
            v-if="request.intent === 'browse_request' && request.status === 'pending' && !request.confirmation"
            class="seller-confirmation-hourglass"
            role="img"
            aria-label="Waiting for requester to confirm the updated listing"
            title="Waiting for requester to confirm the updated listing"
          >
            <Hourglass :size="19" aria-hidden="true" />
          </span>
          <span v-else class="action-hint action-hint--empty">—</span>
        </MarketplaceHistoryRowActions>
        <p
          v-if="(canActOnSchedule(request, 'release') || canActOnSchedule(request, 'complete')) && completionRestriction(request)"
          :id="`completion-hint-${request.id}`"
          class="action-hint"
        >
          {{ completionRestriction(request) }}
        </p>
      </template>
    </MarketplaceHistoryTable>
  </MarketplaceHistoryFrame>

  <MatchedRequestDialog
    v-if="scopeReady && linkedTransactionId !== null && providerTransactionId === null"
    :key="`${listingId}:${mode}:${linkedTransactionId}`"
    :transaction-id="linkedTransactionId"
    :listing-id="listingId ?? undefined"
    :intent="intent"
    :box="box"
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
        <label for="seller-phone"> Phone Number <span class="marketplace-required-mark" aria-hidden="true">*</span> </label>

        <input
          id="seller-phone"
          v-model="sellerPhone"
          type="tel"
          maxlength="30"
          placeholder="09xxxxxxxxx"
          required
          :aria-invalid="Boolean(scheduleFieldErrors.phone)"
          aria-describedby="seller-phone-error"
          @input="scheduleFieldErrors.phone = ''"
        />
        <p v-if="scheduleFieldErrors.phone" id="seller-phone-error" class="field-error" role="alert">{{ scheduleFieldErrors.phone }}</p>
      </div>

      <!-- CAMPUS LOCATION -->
      <div class="form-group">
        <label for="campus-location"> Campus Location <span class="marketplace-required-mark" aria-hidden="true">*</span> </label>

        <select
          id="campus-location"
          v-model="campusLocationId"
          required
          :disabled="isLocationsLoading || isLocationsError"
          :aria-invalid="Boolean(scheduleFieldErrors.location)"
          aria-describedby="campus-location-error"
          @change="scheduleFieldErrors.location = ''"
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

        <p v-if="scheduleFieldErrors.location" id="campus-location-error" class="field-error" role="alert">{{ scheduleFieldErrors.location }}</p>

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
        <label for="meeting-date"> Meeting Date <span class="marketplace-required-mark" aria-hidden="true">*</span> </label>

        <input
          id="meeting-date"
          v-model="meetingDate"
          type="date"
          :min="today"
          required
          :aria-invalid="Boolean(scheduleFieldErrors.date)"
          aria-describedby="meeting-date-error"
          @input="scheduleFieldErrors.date = ''"
        />
        <p v-if="scheduleFieldErrors.date" id="meeting-date-error" class="field-error" role="alert">{{ scheduleFieldErrors.date }}</p>
      </div>

      <!-- MEETING TIME -->
      <div class="form-group">
        <label for="meeting-time"> Meeting Time (Myanmar time) <span class="marketplace-required-mark" aria-hidden="true">*</span> </label>

        <input
          id="meeting-time"
          v-model="meetingTime"
          type="time"
          required
          :aria-invalid="Boolean(scheduleFieldErrors.time)"
          aria-describedby="meeting-time-error"
          @input="scheduleFieldErrors.time = ''"
        />
        <p v-if="scheduleFieldErrors.time" id="meeting-time-error" class="field-error" role="alert">{{ scheduleFieldErrors.time }}</p>
      </div>

      <p v-if="scheduleFieldErrors.form" class="field-error" role="alert">{{ scheduleFieldErrors.form }}</p>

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

  <ListingDetailsModal
    :model-value="selectedListingId !== null"
    :listing="listingDetails.data.value ?? null"
    :loading="listingDetails.isLoading.value"
    :error-message="listingDetailsError"
    :retryable="listingDetails.isError.value"
    read-only
    @update:model-value="closeListingDetails"
    @retry="void listingDetails.refetch()"
  />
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

.form-group label .marketplace-required-mark {
  color: #d94055 !important;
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
