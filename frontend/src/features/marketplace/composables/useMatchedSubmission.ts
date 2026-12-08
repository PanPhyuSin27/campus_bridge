import { onScopeDispose, ref, shallowRef, watch } from 'vue'
import { useToast } from '@/composables/useToast'
import { authSession } from '@/modules/auth/authToken'
import { marketplaceApi } from '../api/marketplaceApi'
import type { MarketplaceMatchContext, MarketplaceMatchDetails } from '../types/marketplaceMatches'
import type { MatchedCreatePayload, MatchedIntent } from '../types/marketplaceTransactions'
import { transactionError } from '../utils/marketplaceTransactionMessages'
import { useCreateMatchedTransaction, useRefreshMarketplaceTransactions } from './useMarketplaceTransactions'

interface Draft {
  context: MarketplaceMatchContext
  intent: MatchedIntent
}

interface Pair {
  source: MarketplaceMatchDetails
  target: MarketplaceMatchDetails
}

interface Submission {
  draft: Draft
  pair: Pair
  payload: MatchedCreatePayload
  key: string
}

const unresolved = shallowRef<Submission[]>([])
watch(authSession, () => { unresolved.value = [] }, { flush: 'sync' })

function submissionKey(): string {
  if (typeof crypto.randomUUID === 'function') return crypto.randomUUID()

  const bytes = crypto.getRandomValues(new Uint8Array(16))
  bytes[6] = (bytes[6]! & 0x0f) | 0x40
  bytes[8] = (bytes[8]! & 0x3f) | 0x80
  const hex = Array.from(bytes, (value) => value.toString(16).padStart(2, '0')).join('')
  return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-')
}

export function useMatchedSubmission(canCreate: () => boolean) {
  const create = useCreateMatchedTransaction()
  const refresh = useRefreshMarketplaceTransactions()
  const toast = useToast()
  const draft = shallowRef<Draft | null>(null)
  const pair = shallowRef<Pair | null>(null)
  const attempt = shallowRef<Submission | null>(null)
  const message = ref('')
  const error = ref('')
  const loading = ref(false)
  const saving = ref(false)
  const reviewAgain = ref(false)
  let controller: AbortController | undefined

  function close() {
    controller?.abort()
    draft.value = null
    pair.value = null
    attempt.value = null
    message.value = ''
    error.value = ''
    reviewAgain.value = false
    loading.value = false
  }

  watch(authSession, () => {
    close()
    saving.value = false
    create.reset()
  }, { flush: 'sync' })
  onScopeDispose(close)

  async function load() {
    const current = draft.value
    if (!current || loading.value) return

    const request = new AbortController()
    controller = request
    const { sourceListingId, candidateListingId } = current.context
    loading.value = true
    pair.value = null
    try {
      const [source, target] = await Promise.all([
        marketplaceApi.getMatchedListingDetails(sourceListingId, request.signal),
        marketplaceApi.getMatchedListingDetails(candidateListingId, request.signal),
      ])
      if (request.signal.aborted) return
      const available = [source, target].every((listing) => ['pending', 'active'].includes(listing.status))
      const requestDirection = source.listing_type === 'wanted' && target.listing_type !== 'wanted'
      const offerDirection = source.listing_type !== 'wanted' && target.listing_type === 'wanted'
      if (!available || !(current.intent === 'matched_request' ? requestDirection : offerDirection)) {
        error.value = 'These listings are no longer eligible for this transaction.'
        reviewAgain.value = false
        void refresh([sourceListingId, candidateListingId])
        return
      }
      pair.value = { source, target }
      error.value = ''
      reviewAgain.value = false
    } catch {
      if (request.signal.aborted) return
      error.value = 'Couldn’t load both listings. Refresh their details to continue.'
      reviewAgain.value = true
    } finally {
      if (!request.signal.aborted) loading.value = false
    }
  }

  function resume(submission: Submission) {
    if (saving.value) return
    close()
    draft.value = submission.draft
    attempt.value = submission
    pair.value = submission.pair
    message.value = submission.payload.message ?? ''
    const history = submission.draft.intent === 'matched_offer' ? 'Sent Offers' : 'Item Requests'
    error.value = `The earlier submission may have succeeded. Retry with its original details or check ${history}.`
  }

  function open(context: MarketplaceMatchContext, intent: MatchedIntent) {
    if (saving.value || !canCreate()) return
    const previous = unresolved.value.find(({ payload }) =>
      payload.source_listing_id === context.sourceListingId && payload.target_listing_id === context.candidateListingId,
    )
    if (previous) {
      resume(previous)
      return
    }
    close()
    draft.value = { context, intent }
    void load()
  }

  async function submit() {
    const reviewed = pair.value
    const current = draft.value
    if (saving.value || !reviewed || !current || reviewAgain.value) return
    if (!canCreate()) {
      error.value = 'Matched transaction creation is currently unavailable.'
      return
    }

    const existing = attempt.value
    const submission = existing ?? {
      draft: current,
      pair: reviewed,
      key: submissionKey(),
      payload: {
        intent: current.intent,
        source_listing_id: reviewed.source.id,
        target_listing_id: reviewed.target.id,
        source_terms_version: reviewed.source.terms_version,
        target_terms_version: reviewed.target.terms_version,
        message: message.value.trim() || undefined,
      },
    }
    const session = authSession.value.version
    const ids = [reviewed.source.id, reviewed.target.id]
    const discard = () => { unresolved.value = unresolved.value.filter(({ key }) => key !== submission.key) }
    saving.value = true
    // Keep the submitted payload while navigation or a lost response leaves the outcome unknown.
    if (!existing) unresolved.value = [...unresolved.value, submission]
    try {
      const transaction = await create.mutateAsync({ payload: submission.payload, key: submission.key })
      if (session !== authSession.value.version) return
      discard()
      if (draft.value === current) close()
      toast.success(transaction.status !== 'pending'
        ? `Submission found in ${current.intent === 'matched_offer' ? 'Sent Offers' : 'Item Requests'}.`
        : current.intent === 'matched_request' ? 'Matched request sent.' : 'Offer sent. The buyer can now review it.')
      void refresh(ids)
    } catch (cause) {
      if (session !== authSession.value.version) return
      const outcome = transactionError(cause, true, current.intent === 'matched_offer' ? 'Sent Offers' : 'Item Requests')
      if (!outcome.uncertain) discard()
      if (draft.value === current) {
        error.value = outcome.text
        attempt.value = outcome.uncertain ? submission : null
        if (outcome.refresh) {
          pair.value = null
          reviewAgain.value = outcome.reviewTerms === true
        }
      }
      if (outcome.refresh) void refresh(ids)
    } finally {
      if (session === authSession.value.version) saving.value = false
    }
  }

  return { draft, pair, attempt, unresolved, message, error, loading, saving, reviewAgain, open, close, resume, load, submit }
}
