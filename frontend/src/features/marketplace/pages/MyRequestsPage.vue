<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue'
import { ClipboardList, RefreshCw } from '@lucide/vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import PageHero from '@/components/layout/PageHero.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import { useToast } from '@/composables/useToast'
import { authSession } from '@/modules/auth/authToken'
import TransactionActionForm from '../components/TransactionActionForm.vue'
import TransactionDetails from '../components/TransactionDetails.vue'
import {
  useActOnTransaction, useRefreshMarketplaceTransactions, useTransactionDetail, useTransactionHistory,
} from '../composables/useMarketplaceTransactions'
import type {
  MarketplaceTransaction, TransactionAction, TransactionActionPayload, TransactionBox, TransactionIntent, TransactionStatus,
} from '../types/marketplaceTransactions'
import { formatTransactionDate, transactionError, transactionIntentLabels, transactionStatusLabel } from '../utils/marketplaceTransactionMessages'

const route = useRoute()
const router = useRouter()
const toast = useToast()
const box = computed<TransactionBox>(() => route.query.box === 'incoming' ? 'incoming' : 'outgoing')
const linkedId = computed(() => {
  const raw = route.query.transaction
  if (typeof raw !== 'string' || !/^[1-9][0-9]*$/.test(raw)) return null
  const id = Number(raw)
  return Number.isSafeInteger(id) ? id : null
})
const status = ref<TransactionStatus | ''>('')
const intent = ref<TransactionIntent | ''>('')
const search = ref('')
const statuses: TransactionStatus[] = ['pending', 'accepted', 'rejected', 'cancelled', 'completed']
const boxes: TransactionBox[] = ['incoming', 'outgoing']
const action = shallowRef<{ name: TransactionAction; reviewed: MarketplaceTransaction } | null>(null)
const feedback = ref<{ text: string; type: 'status' | 'alert' } | null>(null)
const actionError = ref('')
const saving = ref(false)

const history = useTransactionHistory(() => ({
  box: box.value, status: status.value || undefined, intent: intent.value || undefined,
}))
const detail = useTransactionDetail(() => linkedId.value)
const refresh = useRefreshMarketplaceTransactions()
const mutation = useActOnTransaction()
const current = computed(() => !detail.isError.value && detail.data.value?.id === linkedId.value ? detail.data.value : undefined)
const visibleTransaction = computed(() => action.value?.reviewed ?? current.value)
const detailError = computed(() => {
  const outcome = transactionError(detail.error.value)
  return outcome.uncertain ? 'Couldn’t load the transaction. Refresh to try again.' : outcome.text
})

const requests = computed(() => {
  const seen = new Set<number>()
  return (history.data.value?.pages.flatMap((page) => page.data) ?? []).filter((transaction) => {
    if (seen.has(transaction.id)) return false
    seen.add(transaction.id)
    return true
  })
})
const filtered = computed(() => {
  const term = search.value.trim().toLocaleLowerCase()
  return requests.value.filter((item) => [
    item.id, item.source_listing?.title, item.target_listing.title,
    item.initiator.name, item.recipient.name, item.message,
  ].some((value) => String(value ?? '').toLocaleLowerCase().includes(term)))
})

const labels: Record<TransactionAction, string> = {
  confirm: 'Confirm terms',
  accept: 'Schedule meeting',
  reject: 'Decline',
  cancel: 'Cancel transaction',
  release: 'Release reservation',
  complete: 'Record completion',
}

const success: Record<TransactionAction, string> = {
  confirm: 'Terms confirmed. The provider can schedule a meeting.',
  accept: 'Meeting scheduled.',
  reject: 'Transaction declined.',
  cancel: 'Transaction cancelled.',
  release: 'Reservation released.',
  complete: 'Completion recorded.',
}

function counterparty(transaction: MarketplaceTransaction) {
  return (transaction.viewer_side === 'incoming' ? transaction.initiator : transaction.recipient).name || 'Marketplace member'
}

function actionLabel(name: TransactionAction, transaction: MarketplaceTransaction) {
  return name === 'confirm' && transaction.intent === 'matched_offer' ? 'Confirm offer' : labels[name]
}

function changeBox(next: TransactionBox) {
  void router.replace({ query: { box: next } })
}

function closeDetails() {
  if (saving.value) return
  changeBox(current.value?.viewer_side ?? box.value)
}

function viewTransaction(transaction: MarketplaceTransaction) {
  void router.push({ query: { box: transaction.viewer_side, transaction: String(transaction.id) } })
}

function chooseAction(name: TransactionAction) {
  if (!current.value?.allowed_actions.includes(name) || detail.isFetching.value) return
  actionError.value = ''
  feedback.value = null
  action.value = { name, reviewed: current.value }
}

async function submit(payload: TransactionActionPayload) {
  const selection = action.value
  if (!selection || saving.value) return
  const { name, reviewed } = selection
  const session = authSession.value.version
  const ids = [reviewed.source_listing?.id, reviewed.target_listing.id]
  saving.value = true
  actionError.value = ''
  try {
    await mutation.mutateAsync({ id: reviewed.id, action: name, payload })
    if (session !== authSession.value.version) return
    if (action.value === selection) {
      action.value = null
      feedback.value = { text: success[name], type: 'status' }
    }
    toast.success(success[name])
    await refresh(ids)
  } catch (cause) {
    if (session !== authSession.value.version) return
    const outcome = transactionError(cause)
    if (outcome.refresh) {
      if (action.value === selection) {
        action.value = null
        feedback.value = { text: outcome.text, type: 'alert' }
      }
      await refresh(ids)
    } else if (action.value === selection) {
      actionError.value = outcome.text
    }
  } finally {
    if (session === authSession.value.version) saving.value = false
  }
}

watch(linkedId, () => {
  action.value = null
  feedback.value = null
  actionError.value = ''
})

watch(authSession, () => {
  action.value = null
  saving.value = false
  feedback.value = null
  actionError.value = ''
  search.value = ''
  status.value = ''
  intent.value = ''
  mutation.reset()
  if (linkedId.value !== null) changeBox('outgoing')
}, { flush: 'sync' })
</script>

<template>
  <section class="request-history" aria-labelledby="item-requests-title">
    <PageHero
      title="Item Requests"
      title-id="item-requests-title"
      description="Review Marketplace requests, offers and scheduled handovers."
      :icon="ClipboardList"
    />

    <BaseCard class="history-controls" padded>
      <div class="box-controls" role="group" aria-label="Request direction">
        <BaseButton
          v-for="entry in boxes" :key="entry" size="sm"
          :variant="box === entry ? 'primary' : 'outline'"
          :aria-pressed="box === entry" @click="changeBox(entry)"
        >{{ entry === 'incoming' ? 'Incoming' : 'Outgoing' }}</BaseButton>
      </div>
      <div class="filters">
        <label>
          <span>Search loaded requests</span>
          <input v-model="search" type="search" placeholder="Listing or student name" />
        </label>
        <label>
          <span>Type</span>
          <select v-model="intent">
            <option value="">All types</option>
            <option v-for="(label, value) in transactionIntentLabels" :key="value" :value="value">{{ label }}</option>
          </select>
        </label>
        <label>
          <span>Status</span>
          <select v-model="status">
            <option value="">All statuses</option>
            <option v-for="entry in statuses" :key="entry" :value="entry">{{ entry[0]?.toUpperCase() }}{{ entry.slice(1) }}</option>
          </select>
        </label>
        <BaseButton variant="outline" size="sm" :disabled="history.isFetching.value" @click="history.refetch()">
          <RefreshCw :size="14" aria-hidden="true" /> Refresh
        </BaseButton>
      </div>
    </BaseCard>

    <p v-if="history.isPending.value" role="status">Loading item requests…</p>
    <div v-else-if="history.isError.value && !history.data.value" role="alert" class="history-error">
      Couldn’t load item requests.
      <BaseButton variant="outline" size="sm" @click="history.refetch()">Retry</BaseButton>
    </div>
    <template v-else>
      <p v-if="history.isRefetchError.value" role="alert" class="history-error">The history refresh failed. Open a transaction to check its current status.</p>
      <BaseEmptyState
        v-if="!filtered.length"
        :title="search ? 'No results in loaded requests' : `No ${box} transactions`"
        :description="search ? 'Try a different search or load more requests.' : status || intent ? 'Change the type or status to see more.' : 'New requests and offers will appear here.'"
      >
        <template #icon><ClipboardList :size="24" aria-hidden="true" /></template>
      </BaseEmptyState>
      <BaseCard v-for="transaction in filtered" :key="transaction.id" as="article" padded class="transaction-card">
        <header class="transaction-header">
          <div>
            <h2>{{ transactionIntentLabels[transaction.intent] }} #{{ transaction.id }}</h2>
            <p>{{ transaction.viewer_side === 'incoming' ? 'From' : 'To' }} {{ counterparty(transaction) }} · You are the {{ transaction.viewer_role }}</p>
          </div>
          <span class="transaction-state" :data-state="transaction.status">{{ transactionStatusLabel(transaction) }}</span>
        </header>
        <TransactionDetails :transaction="transaction" />
        <footer class="transaction-footer">
          <time v-if="transaction.created_at" :datetime="transaction.created_at">{{ formatTransactionDate(transaction.created_at) }}</time>
          <BaseButton size="sm" variant="outline" @click="viewTransaction(transaction)">View transaction</BaseButton>
        </footer>
      </BaseCard>
      <div v-if="history.hasNextPage.value" class="history-more">
        <BaseButton variant="outline" :disabled="history.isFetching.value" @click="history.fetchNextPage({ cancelRefetch: false })">
          {{ history.isFetchingNextPage.value ? 'Loading…' : history.isFetchNextPageError.value ? 'Retry loading more' : 'Load more requests' }}
        </BaseButton>
      </div>
    </template>

    <BaseModal
      v-if="linkedId !== null && authSession.authenticated"
      :model-value="true"
      :title="action ? actionLabel(action.name, action.reviewed) : `Transaction #${linkedId}`"
      :dismissible="!saving"
      manage-focus
      @close="closeDetails"
    >
      <div class="transaction-dialog">
        <p v-if="feedback" :role="feedback.type">{{ feedback.text }}</p>
        <p v-if="detail.isFetching.value && !action" role="status">Loading current transaction…</p>
        <div v-else-if="detail.isError.value && !action" role="alert" class="history-error">
          {{ detailError }}
          <BaseButton variant="outline" size="sm" @click="detail.refetch()">Refresh</BaseButton>
        </div>
        <template v-else-if="visibleTransaction">
          <p><strong>{{ transactionIntentLabels[visibleTransaction.intent] }} · {{ transactionStatusLabel(visibleTransaction) }}</strong></p>
          <p>{{ visibleTransaction.viewer_side === 'incoming' ? 'From' : 'To' }} {{ counterparty(visibleTransaction) }} · You are the {{ visibleTransaction.viewer_role }}</p>
          <TransactionDetails :transaction="visibleTransaction" />
          <RouterLink
            v-if="visibleTransaction.intent === 'browse_request' && !action"
            :to="{ name: 'marketplace-detail', params: { id: visibleTransaction.target_listing.id } }"
            class="listing-link"
          >View listing</RouterLink>
          <TransactionActionForm
            v-if="action"
            :transaction="action.reviewed"
            :action="action.name"
            :saving="saving"
            :error="actionError"
            @back="action = null"
            @submit="submit"
          />
          <div v-else class="transaction-buttons">
            <BaseButton
              v-for="name in visibleTransaction.allowed_actions" :key="name" size="sm"
              :variant="name === 'reject' || name === 'cancel' || name === 'release' ? 'outline' : 'primary'"
              :disabled="saving" @click="chooseAction(name)"
            >{{ actionLabel(name, visibleTransaction) }}</BaseButton>
            <BaseButton variant="outline" size="sm" :disabled="saving" @click="detail.refetch()">Refresh details</BaseButton>
          </div>
        </template>
      </div>
    </BaseModal>
  </section>
</template>

<style scoped src="../styles/transactionDialog.css"></style>
<style scoped>
.request-history {
  display: grid;
  min-width: 0;
  width: 100%;
  max-width: 1400px;
  margin: 0 auto;
  gap: 14px;
}
.history-controls { display: flex; flex-wrap: wrap; align-items: end; justify-content: space-between; gap: 12px 20px; }
.box-controls, .filters { display: flex; align-items: end; flex-wrap: wrap; gap: 8px; min-width: 0; }
.filters label { display: grid; gap: 4px; min-width: 0; color: var(--muted); font-size: 12px; font-weight: 700; }
.filters :is(input, select) {
  width: 100%;
  min-width: 0;
  padding: 7px 8px;
  border: 1px solid var(--line);
  border-radius: 7px;
  background: white;
  color: var(--text);
  font: inherit;
}
.transaction-card { display: grid; gap: 12px; }
.transaction-header, .transaction-footer { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 7px 12px; }
.transaction-header h2 { margin: 0; font-size: 16px; }
.transaction-header p { margin: 3px 0 0; color: var(--muted); font-size: 13px; overflow-wrap: anywhere; }
.transaction-state { border-radius: 7px; padding: 4px 8px; background: #f3edff; color: #5d399f; font-size: 12px; font-weight: 700; }
.transaction-state[data-state='rejected'], .transaction-state[data-state='cancelled'] { background: #fff0f2; color: #92283e; }
.transaction-state[data-state='accepted'], .transaction-state[data-state='completed'] { background: #e9f6ed; color: #216044; }
.transaction-footer time { color: var(--muted); font-size: 12px; }
.history-error { color: #92283e; }
.listing-link { justify-self: start; color: var(--purple); text-underline-offset: 3px; }
.history-more { text-align: center; }
@media (max-width: 540px) {
  .history-controls, .transaction-card { padding: 13px; }
  .filters label:first-child { flex-basis: 100%; }
  .filters label { flex: 1 1 100px; }
}
</style>
