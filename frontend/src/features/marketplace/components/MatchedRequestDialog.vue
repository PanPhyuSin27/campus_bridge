<script setup lang="ts">
import { computed, ref, shallowRef, watch } from "vue";
import { useRouter } from "vue-router";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseModal from "@/components/ui/BaseModal.vue";
import { useToast } from "@/composables/useToast";
import { authSession } from "@/modules/auth/authToken";
import TransactionActionForm from "./TransactionActionForm.vue";
import TransactionDetails from "./TransactionDetails.vue";
import {
  useActOnTransaction,
  useRefreshMarketplaceTransactions,
  useTransactionDetail,
} from "../composables/useMarketplaceTransactions";
import type {
  MarketplaceTransaction,
  MatchedIntent,
  TransactionAction,
  TransactionActionPayload,
  TransactionBox,
} from "../types/marketplaceTransactions";
import { transactionError } from "../utils/marketplaceTransactionMessages";

const props = defineProps<{
  transactionId: number;
  intent: MatchedIntent;
  box: TransactionBox;
  listingId?: number;
  redirectLegacy?: boolean;
}>();
const emit = defineEmits<{ close: [] }>();
const router = useRouter();
const toast = useToast();

const transactionDetail = useTransactionDetail(() => props.transactionId);
const transactionMutation = useActOnTransaction();
const refreshTransactions = useRefreshMarketplaceTransactions();
const transactionAction = shallowRef<{
  name: TransactionAction;
  reviewed: MarketplaceTransaction;
} | null>(null);
const transactionActionError = ref("");
const transactionFeedback = ref<{ text: string; alert: boolean } | null>(null);
const transactionSaving = ref(false);
const transactionActionLabels: Partial<Record<TransactionAction, string>> = {
  confirm: "Confirm terms",
  accept: "Schedule meeting",
  reject: "Decline",
  cancel: "Cancel transaction",
  release: "Release reservation",
  complete: "Record completion",
};
const currentTransaction = computed(() => {
  const transaction = transactionDetail.data.value;
  if (transactionDetail.isError.value || transaction?.id !== props.transactionId
    || transaction.intent !== props.intent || transaction.viewer_side !== props.box) return;
  const scopedListing = props.box === "outgoing" ? transaction.source_listing?.id : transaction.target_listing.id;
  if (props.listingId !== undefined && props.listingId !== scopedListing) return;
  return transaction;
});

watch(transactionDetail.data, (transaction) => {
  if (!props.redirectLegacy || !transaction || currentTransaction.value) return;
  if (transaction.intent === "browse_request") return;
  const isOffer = transaction.intent === "matched_offer";
  const sent = transaction.viewer_side === "outgoing";
  const listing = sent ? transaction.source_listing : transaction.target_listing;
  if (!listing) return;
  void router.replace({
    name: "seller-requests",
    params: { id: listing.id },
    query: {
      ...(isOffer ? { view: sent ? "sent-offers" : "received-offers" } : {}),
      transaction: String(transaction.id),
    },
  });
}, { immediate: true });

watch(authSession, () => emit("close"), { flush: "sync" });

function updateTransactionModal(open: boolean) {
  if (!open && !transactionSaving.value) emit("close");
}

function beginTransactionAction(name: TransactionAction) {
  const transaction = currentTransaction.value;
  if (!transaction?.allowed_actions.includes(name) || transactionDetail.isFetching.value) return;
  transactionActionError.value = "";
  transactionFeedback.value = null;
  transactionAction.value = { name, reviewed: transaction };
}

async function submitTransactionAction(payload: TransactionActionPayload) {
  const selection = transactionAction.value;
  if (!selection || transactionSaving.value) return;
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
    transactionFeedback.value = { text: "Transaction updated.", alert: false };
    toast.success("Transaction updated.");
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
    if (session === authSession.value.version) transactionSaving.value = false;
  }
}
</script>

<template>
  <BaseModal
    :model-value="true"
    :title="intent === 'matched_offer' ? 'Matched offer' : 'Matched request'"
    subtitle="Review this transaction and its current actions."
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
        v-if="transactionAction"
        :transaction="transactionAction.reviewed"
        :action="transactionAction.name"
        :saving="transactionSaving"
        :error="transactionActionError"
        @back="transactionAction = null"
        @submit="submitTransactionAction"
      />
      <template v-else>
        <TransactionDetails :transaction="currentTransaction" />
        <p
          v-if="transactionFeedback"
          :role="transactionFeedback.alert ? 'alert' : 'status'"
          class="transaction-feedback"
        >
          {{ transactionFeedback.text }}
        </p>
        <p v-if="!currentTransaction.allowed_actions.length" class="transaction-feedback">
          No actions are available for this transaction.
        </p>
        <div v-else class="transaction-actions">
          <BaseButton
            v-for="actionName in currentTransaction.allowed_actions"
            :key="actionName"
            variant="outline"
            size="sm"
            :disabled="transactionDetail.isFetching.value"
            @click="beginTransactionAction(actionName)"
          >
            {{ transactionActionLabels[actionName] || actionName }}
          </BaseButton>
        </div>
      </template>
    </template>
    <p v-else role="alert">This transaction is unavailable in this view.</p>
  </BaseModal>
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
