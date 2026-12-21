<script setup lang="ts">
import { computed, ref, shallowRef, watch, watchEffect } from "vue";
import { useRouter } from "vue-router";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseModal from "@/components/ui/BaseModal.vue";
import MarketplaceHistoryAction from "./MarketplaceHistoryAction.vue";
import { useToast } from "@/composables/useToast";
import { authSession } from "@/modules/auth/authToken";
import TransactionActionForm from "./TransactionActionForm.vue";
import TransactionDetails from "./TransactionDetails.vue";
import ListingDetailsModal from "./ListingDetailsModal.vue";
import {
  useActOnTransaction,
  useRefreshMarketplaceTransactions,
  useTransactionDetail,
} from "../composables/useMarketplaceTransactions";
import { useMarketplaceListing } from "../composables/useMarketplace";
import type {
  MarketplaceTransaction,
  MatchedIntent,
  PendingTransactionAction,
  TransactionActionPayload,
  TransactionBox,
} from "../types/marketplaceTransactions";
import { transactionError } from "../utils/marketplaceTransactionMessages";
import { isHttpNotFoundError, redirectToNotFound } from "@/router/notFoundHandling";

const props = defineProps<{
  transactionId: number;
  intent: MatchedIntent;
  box: TransactionBox;
  listingId?: number;
  redirectLegacy?: boolean;
  revealProviderActions?: boolean;
}>();
const emit = defineEmits<{ close: []; reveal: [id: number] }>();
const router = useRouter();
const toast = useToast();

const transactionDetail = useTransactionDetail(() => props.transactionId);

// A missing transaction is a real 404; 401/403 and transient failures keep
// their retryable in-dialog error state.
watch(
  [() => transactionDetail.isError.value, () => transactionDetail.error.value],
  ([isError, error]) => {
    if (isError && isHttpNotFoundError(error)) redirectToNotFound(router);
  },
  { immediate: true },
);
const selectedListingId = ref<number | null>(null);
const listingDetails = useMarketplaceListing(() => selectedListingId.value ?? 0);
const listingDetailsError = computed(() => listingDetails.isError.value
  ? "Unable to load listing details. Please try again."
  : "");
const transactionMutation = useActOnTransaction();
const refreshTransactions = useRefreshMarketplaceTransactions();
const transactionAction = shallowRef<{
  name: PendingTransactionAction;
  reviewed: MarketplaceTransaction;
} | null>(null);
const transactionActionError = ref("");
const transactionFeedback = ref<{ text: string; alert: boolean } | null>(null);
const transactionSaving = ref(false);
const transactionActionLabels: Record<PendingTransactionAction, string> = {
  confirm: "Confirm terms",
  accept: "Schedule meeting",
  reject: "Decline",
  cancel: "Cancel transaction",
};
const actionVariants = {
  confirm: "primary", accept: "primary", reject: "danger", cancel: "danger",
} as const;
const currentTransaction = computed(() => {
  const transaction = transactionDetail.data.value;
  if (transactionDetail.isError.value || transaction?.id !== props.transactionId
    || transaction.intent !== props.intent || transaction.viewer_side !== props.box) return;
  const scopedListing = props.box === "outgoing" ? transaction.source_listing?.id : transaction.target_listing.id;
  if (props.listingId !== undefined && props.listingId !== scopedListing) return;
  return transaction;
});
const pendingActions = computed(() => {
  const transaction = currentTransaction.value;
  if (transaction?.status !== "pending") return [];
  return transaction.allowed_actions.filter(
    (action): action is PendingTransactionAction => action !== "release" && action !== "complete",
  );
});
const showSchedule = computed(() => currentTransaction.value?.status === "accepted");
const revealScheduleActions = computed(() => {
  const transaction = currentTransaction.value;
  return props.revealProviderActions && transaction?.status === "accepted"
    && transaction.viewer_role === "provider"
    && (transaction.allowed_actions.includes("release") || transaction.allowed_actions.includes("complete"));
});

watchEffect(() => {
  if (revealScheduleActions.value) emit("reveal", props.transactionId);
}, { flush: "post" });

watch(transactionDetail.data, (transaction) => {
  if (!props.redirectLegacy || !transaction || currentTransaction.value) return;
  if (transaction.intent === "browse_request") return;
  const isOffer = transaction.intent === "matched_offer";
  const sent = transaction.viewer_side === "outgoing";
  const listing = sent ? transaction.source_listing : transaction.target_listing;
  if (!listing) return;
  void router.replace({
    name: "seller-requests-list",
    query: {
      tab: isOffer ? "offers" : "requests",
      direction: isOffer ? (sent ? "sent" : "received") : undefined,
      item: String(listing.id),
      transaction: String(transaction.id),
    },
  });
}, { immediate: true });

watch(authSession, () => {
  selectedListingId.value = null;
  emit("close");
}, { flush: "sync" });

function updateTransactionModal(open: boolean) {
  if (!open && !transactionSaving.value) {
    selectedListingId.value = null;
    emit("close");
  }
}

function openListingDetails(id: number) {
  selectedListingId.value = id;
}

function closeListingDetails(open: boolean) {
  if (!open) selectedListingId.value = null;
}

function beginTransactionAction(name: PendingTransactionAction) {
  const transaction = currentTransaction.value;
  if (!transaction || !pendingActions.value.includes(name) || transactionDetail.isFetching.value || transactionSaving.value) return;
  transactionActionError.value = "";
  transactionFeedback.value = null;
  transactionAction.value = { name, reviewed: transaction };
}

async function submitTransactionAction(payload: TransactionActionPayload) {
  const selection = transactionAction.value;
  if (!selection || !pendingActions.value.includes(selection.name) || transactionSaving.value) return;
  const session = authSession.value.version;
  const ids = [selection.reviewed.source_listing?.id, selection.reviewed.target_listing.id];
  transactionSaving.value = true;
  transactionActionError.value = "";

  try {
    await transactionMutation.mutateAsync({
      id: selection.reviewed.id,
      action: selection.name,
      payload,
    });
    if (session !== authSession.value.version) return;
    transactionAction.value = null;
    const message = "Transaction updated.";
    transactionFeedback.value = { text: message, alert: false };
    toast.success(message);
    await refreshTransactions(ids);
  } catch (cause) {
    if (session !== authSession.value.version) return;
    const outcome = transactionError(cause);
    if (outcome.refresh) {
      transactionAction.value = null;
      transactionFeedback.value = { text: outcome.text, alert: true };
      await refreshTransactions(ids);
    } else {
      transactionActionError.value = outcome.text;
    }
  } finally {
    transactionSaving.value = false;
  }
}
</script>

<template>
  <BaseModal
    v-if="!revealScheduleActions && !(revealProviderActions && transactionDetail.isPending.value)"
    :model-value="true"
    :title="showSchedule ? 'Meeting Schedule' : intent === 'matched_offer' ? 'Matched offer' : 'Matched request'"
    :subtitle="showSchedule ? 'Meeting information' : 'Review this transaction and its current actions.'"
    manage-focus
    :dismissible="!transactionSaving"
    @update:model-value="updateTransactionModal"
  >
    <p v-if="transactionDetail.isPending.value" role="status">
      Loading transaction details…
    </p>
    <div v-else-if="transactionDetail.isError.value" class="transaction-link-error">
      <p role="alert">{{ transactionError(transactionDetail.error.value).text }}</p>
      <BaseButton variant="outline" size="sm" @click="transactionDetail.refetch()">
        Retry
      </BaseButton>
    </div>
    <template v-else-if="currentTransaction">
      <TransactionActionForm
        v-if="transactionAction && currentTransaction.status === 'pending'"
        :transaction="transactionAction.reviewed"
        :action="transactionAction.name"
        :saving="transactionSaving"
        :error="transactionActionError"
        @back="transactionAction = null"
        @submit="submitTransactionAction"
      />
      <template v-else>
        <TransactionDetails
          :transaction="currentTransaction"
          @view-listing="openListingDetails"
        />
        <p
          v-if="transactionFeedback"
          :role="transactionFeedback.alert ? 'alert' : 'status'"
          class="transaction-feedback"
        >
          {{ transactionFeedback.text }}
        </p>
        <p v-if="!showSchedule && !pendingActions.length" class="transaction-feedback">
          No actions are available for this transaction.
        </p>
        <div v-if="pendingActions.length" class="transaction-actions">
          <MarketplaceHistoryAction
            v-for="actionName in pendingActions"
            :key="actionName"
            :variant="actionVariants[actionName]"
            :disabled="transactionDetail.isFetching.value || transactionSaving"
            @click="beginTransactionAction(actionName)"
          >
            {{ transactionActionLabels[actionName] }}
          </MarketplaceHistoryAction>
        </div>
      </template>
    </template>
    <p v-else role="alert">This transaction is unavailable in this view.</p>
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
.transaction-link-error,
.transaction-feedback,
.transaction-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
  margin-top: 14px;
}

.transaction-link-error p,
.transaction-feedback {
  margin-bottom: 0;
}
</style>
