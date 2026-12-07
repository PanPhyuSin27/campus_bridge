import axios from 'axios'
import type { MarketplaceTransaction, TransactionIntent } from '../types/marketplaceTransactions'

export const transactionIntentLabels: Record<TransactionIntent, string> = {
  browse_request: 'Browse request',
  matched_request: 'Matched request',
  matched_offer: 'Offer',
}

export function requestLinkId(value: unknown): number | null {
  if (typeof value !== 'string' || !/^[1-9][0-9]*$/.test(value)) return null
  const id = Number(value)
  return Number.isSafeInteger(id) ? id : null
}

export function transactionStatusLabel(transaction: MarketplaceTransaction): string {
  if (transaction.status === 'pending') {
    if (transaction.intent === 'browse_request' && transaction.target_listing.status === 'reserved') {
      return 'Waiting for item availability'
    }
    if (transaction.pending_stage === 'awaiting_buyer_confirmation') return 'Awaiting buyer confirmation'
    return 'Awaiting scheduling'
  }
  if (transaction.status === 'accepted') return 'Meeting scheduled'
  return transaction.status[0]!.toUpperCase() + transaction.status.slice(1)
}

export function parseCampusMeeting(localDateTime: string): Date {
  return new Date(`${localDateTime}+06:30`)
}

export function currentCampusDate(): string {
  return new Date(Date.now() + (6 * 60 + 30) * 60_000).toISOString().slice(0, 10)
}

export function formatTransactionDate(date: string): string {
  return new Date(date).toLocaleString('en-GB', {
    timeZone: 'Asia/Yangon',
    day: '2-digit', month: 'short', year: 'numeric',
    hour: '2-digit', minute: '2-digit', hour12: true,
  })
}

const conflictMessages: Record<string, string> = {
  active_pair_exists: 'An active request or offer already exists for these listings. Check Item Requests.',
  direct_request_exists: 'The buyer already has a Browse request for this item. Check Item Requests.',
  idempotency_key_reused: 'This submission identifier is already in use. Check Item Requests before starting again.',
  listing_terms_changed: 'The listing terms changed. Review the latest details before confirming again.',
  listing_reserved: 'Another transaction already reserved one of these listings.',
  listing_unavailable: 'One of these listings is no longer available.',
  buyer_confirmation_required: 'The buyer must confirm the terms before scheduling.',
  meeting_not_reached: 'You can record completion at or after the scheduled meeting.',
  participant_unavailable: 'A participant is currently unavailable.',
  reservation_inconsistent: 'The reservation could not be verified. Refresh the transaction before continuing.',
  invalid_transition: 'This action is no longer available. Review the current transaction.',
  stale_transaction: 'This transaction changed. Review the current details before confirming another action.',
  precondition_required: 'The transaction needs to be refreshed before you can act.',
}

export function transactionError(error: unknown, creating = false, history = 'Item Requests') {
  const response = axios.isAxiosError<{ code?: string; message?: string; errors?: Record<string, string[]> }>(error)
    ? error.response
    : undefined
  const status = response?.status
  const data = response?.data
  const uncertain = status === undefined || status >= 500
  if (uncertain) {
    return {
      uncertain, refresh: !creating,
      text: creating
        ? `The submission outcome is unknown. Retry this same submission or check ${history}.`
        : 'The action outcome is unknown. Check the refreshed transaction before continuing.',
    }
  }
  if (status === 403 || status === 401) return { uncertain, refresh: true, text: 'Your account cannot perform this action.' }
  if (status === 404) {
    return {
      uncertain, refresh: true,
      text: creating ? 'Matched transactions or these listings are no longer available.' : 'This transaction is unavailable.',
    }
  }
  if (status === 422) {
    return { uncertain, refresh: false, text: Object.values(data?.errors ?? {}).flat()[0] ?? 'Review the form and try again.' }
  }
  return {
    uncertain,
    refresh: status === 409 || status === 428,
    reviewTerms: data?.code === 'listing_terms_changed',
    text: conflictMessages[data?.code ?? ''] ?? 'The action could not be completed. Refresh and review the current details.',
  }
}
