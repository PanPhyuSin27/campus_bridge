<script setup lang="ts">
import { computed, nextTick, ref, watch } from "vue";
import { RouterLink, useRoute, useRouter } from "vue-router";
import { useToast } from "@/composables/useToast";
import { useInitialLoadingOverlay } from "@/composables/loadingOverlay";

import { requestConfirmation } from "@/composables/useConfirmationDialog";
import BaseModal from "@/components/ui/BaseModal.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import MarketplaceHistoryFrame from "../components/MarketplaceHistoryFrame.vue";
import MarketplaceHistoryRowActions, { type HistoryRowAction } from "../components/MarketplaceHistoryRowActions.vue";
import MarketplaceHistoryTable from "../components/MarketplaceHistoryTable.vue";
import { authSession } from "@/modules/auth/authToken";
import { MARKETPLACE_ITEMS_PER_PAGE } from "@/constants/pagination";

import {
  useMarketplaceRequestHistory,
  useCancelListingRequest,
  useConfirmListingRequest,
  useMarketplaceListing,
} from "../composables/useMarketplace";

import { useTransactionHistory } from "../composables/useMarketplaceTransactions";

import type {
  ListingRequest,
  MarketplaceListing,
  MarketplaceHistoryRow,
  MarketplaceRequestHistoryFilters,
} from "../types/marketplace";

import ListingDetailsModal from "../components/ListingDetailsModal.vue";
import MatchedRequestDialog from "../components/MatchedRequestDialog.vue";
import { formatTransactionDate, historyStatusQuery, needsListingReview, readHistoryStatusFilter, requestLinkId, transactionError, type HistoryStatusFilter } from "../utils/marketplaceTransactionMessages";
import { isHttpNotFoundError, redirectToNotFound } from "@/router/notFoundHandling";

const route = useRoute();
const router = useRouter();

const statusFilter = ref<HistoryStatusFilter | "">("");
const searchQuery = ref("");
const page = ref(1);

const browseRequestId = computed(() => requestLinkId(route.query.request));
const sourceListingId = computed(() => browseRequestId.value === null ? requestLinkId(route.query.item) : null);
const linkedTransactionId = computed(() => requestLinkId(route.query.transaction));

const requestFilters = computed<MarketplaceRequestHistoryFilters>(() => ({
  status: historyStatusQuery(statusFilter.value),
  search: searchQuery.value.trim(),
}));

const allRequests = useMarketplaceRequestHistory(
  () => null, () => requestFilters.value, () => page.value, () => sourceListingId.value === null,
);
const sourceListingQuery = useMarketplaceListing(() => sourceListingId.value ?? 0);

// A scoped item link points at a real marketplace listing. Distinguish a
// missing listing (404) from an authorization or transient failure, which keep
// the page's existing retryable/error handling.
watch(
  [
    () => sourceListingId.value,
    () => sourceListingQuery.isError.value,
    () => sourceListingQuery.error.value,
    () => sourceListingQuery.isSuccess.value,
    () => sourceListingQuery.isFetching.value,
    () => sourceListingQuery.data.value,
  ],
  ([id, isError, error, isSuccess, isFetching, listing]) => {
    if (id === null) return;
    if (isError) {
      if (isHttpNotFoundError(error)) redirectToNotFound(router);
      return;
    }
    if (isSuccess && !isFetching && listing?.id !== id) redirectToNotFound(router);
  },
  { immediate: true },
);
const itemRequests = useTransactionHistory(
  () => ({
    box: "outgoing",
    intent: "matched_request",
    source_listing_id: sourceListingId.value ?? undefined,
    search: requestFilters.value.search || undefined,
    status: historyStatusQuery(statusFilter.value) || undefined,
  }),
  () => page.value,
  () => sourceListingId.value !== null,
);
const history = computed(() => sourceListingId.value === null ? allRequests : itemRequests);
const requestsResponse = computed(() => history.value.data.value);
const isLoading = computed(() => history.value.isLoading.value);
const isFetching = computed(() => history.value.isFetching.value);
const isError = computed(() => history.value.isError.value);
const refetch = () => history.value.refetch();
useInitialLoadingOverlay(isLoading);

const cancelMutation = useCancelListingRequest();
const confirmRequestMutation = useConfirmListingRequest();
const toast = useToast();

const requests = computed<MarketplaceHistoryRow[]>(() => sourceListingId.value === null
  ? allRequests.data.value?.data ?? []
  : (itemRequests.data.value?.data ?? []).filter((row): row is typeof row & { intent: "matched_request" } => row.intent === "matched_request"));
const totalRequests = computed(() => requestsResponse.value?.meta.total ?? requests.value.length);
const lastPage = computed(() => requestsResponse.value?.meta.last_page ?? 1);

watch(() => requestsResponse.value?.meta.last_page, (pages) => {
  if (pages !== undefined && page.value > pages) page.value = pages;
});

watch([statusFilter, searchQuery], () => {
  page.value = 1;
}, { flush: "sync" });

function applyLinkedFilters() {
  const { search, status, page: linkedPage } = route.query;
  searchQuery.value = typeof search === "string" ? search.trim().slice(0, 255) : "";
  statusFilter.value = readHistoryStatusFilter(status);
  page.value = requestLinkId(linkedPage) ?? 1;
}

// The original history remains the default. Item links reuse the authorized Wanted-source filter.
watch([() => route.query.item, () => route.query.search, () => route.query.status, () => route.query.page],
  applyLinkedFilters, { immediate: true });

function clearLinkedFilters() {
  const { item, search, status, page: linkedPage, ...query } = route.query;
  if (item !== undefined || search !== undefined || status !== undefined || linkedPage !== undefined) {
    void router.replace({ query, hash: route.hash });
  }
}

function closeBrowseLink() {
  if (browseRequestId.value !== null) removeQueryParameter("request");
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
    if (route.query.item || route.query.search || route.query.status || route.query.page) applyLinkedFilters();
    return;
  }
  statusFilter.value = "";
  searchQuery.value = "";
  page.value = 1;
  if (authSession.value.authenticated) void refetch();
}, { immediate: true });

watch([browseRequestId, requests, isFetching, lastPage], async ([id, currentRequests, fetching, pages]) => {
  if (id === null || fetching) return;
  const request = currentRequests.find((entry) => entry.id === id && entry.intent === "browse_request");
  if (!request) {
    if (history.value.isError.value) return;
    const meta = requestsResponse.value?.meta;
    if (!meta || meta.current_page !== page.value) return;
    if (page.value < pages) {
      page.value += 1;
      return;
    }
    redirectToNotFound(router);
    return;
  }
  if (request.intent !== "browse_request" || lastOpenedBrowseRequestId.value === id || !request.listing) return;

  lastOpenedBrowseRequestId.value = id;
  if (canViewBrowseSchedule(request)) {
    openScheduleModal(request);
  } else if (request.status === "pending") {
    openListingDetails(
      request.listing,
      request,
      !request.confirmation,
    );
  } else {
    await nextTick();
    if (browseRequestId.value === id && lastOpenedBrowseRequestId.value === id) {
      document.getElementById(`my-browse-request-${id}`)?.scrollIntoView({ block: "center", inline: "nearest" });
    }
  }
}, { immediate: true });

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
  page.value = 1;
  cancelMutation.reset();
  confirmRequestMutation.reset();
  if (browseRequestId.value !== null || linkedTransactionId.value !== null) {
    const { request, transaction, ...query } = route.query;
    void router.replace({ query });
  }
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

function canViewBrowseSchedule(request: ListingRequest) {
  return request.status === "accepted" || (request.status === "completed" && Boolean(request.meeting_at));
}

async function cancelRequest(request: ListingRequest) {
  if (request.status !== "pending" || cancelMutation.isPending.value || confirmRequestMutation.isPending.value) return;

  const session = authSession.value.version;
  const confirmed = await requestConfirmation({
    title: "Cancel marketplace request?",
    message: `Are you sure you want to cancel your request for "${request.listing.title}"?`,
    confirmLabel: "Cancel request",
    cancelLabel: "Keep request",
  });
  if (!confirmed || cancelMutation.isPending.value || confirmRequestMutation.isPending.value || session !== authSession.value.version) return;

  cancelMutation.mutate(request.id, {
    onSuccess: () => {
      if (session !== authSession.value.version) return;
      showListingDetails.value = false;
      selectedListing.value = null;
      selectedRequest.value = null;
      showRequestActions.value = false;

      toast.success("Marketplace request cancelled.");
      closeBrowseLink();
    },
    onError: (error) => {
      if (session !== authSession.value.version) return;
      const feedback = transactionError(error, false, undefined, "Unable to cancel the request. Please try again.");
      toast.error(feedback.text);
      if (feedback.refresh) void refetch();
    },
  });
}

function handleConfirmRequest(requestId: number, expectedStateVersion: number) {
  if (cancelMutation.isPending.value || confirmRequestMutation.isPending.value) return;
  const session = authSession.value.version;
  confirmRequestMutation.mutate({
    requestId,
    payload: { expected_state_version: expectedStateVersion },
  }, {
    onSuccess: () => {
      if (session !== authSession.value.version) return;
      showListingDetails.value = false;
      selectedListing.value = null;
      selectedRequest.value = null;
      showRequestActions.value = false;

      toast.success("Updated listing confirmed.");
      closeBrowseLink();
    },
    onError: (error) => {
      if (session !== authSession.value.version) return;
      const feedback = transactionError(error, false, undefined, "Unable to confirm the updated listing. Please try again.");
      toast.error(feedback.text);
      if (feedback.refresh) void refetch();
    },
  });
}

function rowActions(request: MarketplaceHistoryRow): HistoryRowAction[] {
  if (request.intent !== "browse_request") {
    return [{
      id: "details",
      label: request.status === "accepted" ? "View Schedule" : "View Request",
      view: true,
      run: () => openTransaction(request.id),
    }];
  }

  if (canViewBrowseSchedule(request)) {
    return [{ id: "schedule", label: "View Schedule", view: true, run: () => openScheduleModal(request) }];
  }
  if (request.status !== "pending") return [];

  const details: HistoryRowAction = {
    id: "details",
    label: request.confirmation ? "View Item" : "Review Item",
    variant: needsListingReview(request, "outgoing") ? "warning" : "outline",
    disabled: !request.listing,
    view: true,
    details: true,
    run: () => {
      if (request.listing) openListingDetails(request.listing, request, !request.confirmation);
    },
  };
  if (!request.confirmation) return [details];

  return [details, {
    id: "cancel",
    label: cancelMutation.isPending.value && cancelMutation.variables.value === request.id ? "Cancelling…" : "Cancel",
    variant: "danger",
    disabled: cancelMutation.isPending.value || confirmRequestMutation.isPending.value,
    run: () => { void cancelRequest(request); },
  }];
}
</script>

<template>
  <MarketplaceHistoryFrame
    v-model:search="searchQuery"
    v-model:status="statusFilter"
    title="Sent Requests"
    :description="sourceListingId === null ? 'Manage the item requests you have sent.' : 'Matched requests sent from the selected Needed item.'"
    :scoped="sourceListingId !== null"
    @clear-scope="clearLinkedFilters"
    entry="request"
    :count="totalRequests"
    :visible-count="requests.length"
    :current-page="requestsResponse?.meta.current_page ?? page"
    :last-page="lastPage"
    :per-page="requestsResponse?.meta.per_page ?? MARKETPLACE_ITEMS_PER_PAGE"
    :loading="isLoading"
    :busy="isFetching"
    :failed="isError"
    empty-description="You have not sent any item requests yet."
    @retry="refetch()"
    @page="page = $event"
  >
    <template #emptyAction>
      <RouterLink :to="{ name: 'marketplace' }" custom v-slot="{ navigate }">
        <BaseButton @click="navigate">Explore Marketplace</BaseButton>
      </RouterLink>
    </template>

    <MarketplaceHistoryTable
      :rows="requests"
      :pagination="requestsResponse?.meta"
      box="outgoing"
      browse-row-prefix="my-browse-request"
    >
      <template #actions="{ request }">
        <MarketplaceHistoryRowActions :actions="rowActions(request)">
          <span class="action-hint">—</span>
        </MarketplaceHistoryRowActions>
      </template>
    </MarketplaceHistoryTable>
  </MarketplaceHistoryFrame>

  <BaseModal
    v-if="selectedScheduleRequest"
    :model-value="showScheduleModal"
    title="Seller Schedule"
    subtitle="Meeting information"
    manage-focus
    @close="closeScheduleModal"
  >
    <dl class="schedule-details">
      <div v-if="selectedScheduleRequest.listing">
        <dt>Listing</dt>
        <dd>{{ selectedScheduleRequest.listing.title }}</dd>
      </div>
      <div>
        <dt>Seller phone</dt>
        <dd>
          <a v-if="selectedScheduleRequest.seller_phone" :href="`tel:${selectedScheduleRequest.seller_phone}`">
            {{ selectedScheduleRequest.seller_phone }}
          </a>
          <template v-else>Not provided</template>
        </dd>
      </div>
      <div>
        <dt>Meeting location</dt>
        <dd>{{ selectedScheduleRequest.campus_location?.display_name || selectedScheduleRequest.campus_location?.name || "Not provided" }}</dd>
      </div>
      <div>
        <dt>Meeting date and time (Myanmar time)</dt>
        <dd>{{ formatTransactionDate(selectedScheduleRequest.meeting_at) }}</dd>
      </div>
      <div v-if="selectedScheduleRequest.seller_message">
        <dt>Message from seller</dt>
        <dd>{{ selectedScheduleRequest.seller_message }}</dd>
      </div>
    </dl>
    <p v-if="selectedScheduleRequest.status === 'completed'">Transaction completed.</p>
  </BaseModal>

  <ListingDetailsModal
    :model-value="showListingDetails"
    :listing="selectedListing"
    :request="selectedRequest"
    :show-actions="showRequestActions"
    :request-action-pending="confirmRequestMutation.isPending.value || cancelMutation.isPending.value"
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
    :listing-id="sourceListingId ?? undefined"
    :redirect-legacy="sourceListingId === null"
    @close="removeQueryParameter('transaction')"
  />
</template>

<style scoped>
.schedule-details {
  display: grid;
  gap: 14px;
  margin: 0;
}

.schedule-details div {
  padding: 12px;
  border: 1px solid #e8e7f0;
  border-radius: 9px;
}

.schedule-details dt {
  font-weight: 700;
}

.schedule-details dd {
  margin: 4px 0 0;
  color: #625b7c;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
</style>
