import axios from 'axios'
import type { MarketplaceHistoryRow, MarketplaceListing } from '../types/marketplace'
import type { TransactionIntent, TransactionStatus } from '../types/marketplaceTransactions'

export const transactionIntentLabels: Record<TransactionIntent, string> = {
  browse_request: 'Browse Request',
  matched_request: 'Matched Request',
  matched_offer: 'Matched Offer',
}

export const marketplaceCompletionConfirmation = {
  title: 'Complete Transaction?',
  message: 'Please confirm that the item has already been handed over. This will complete the transaction and close the associated listing(s).',
  cancelLabel: 'Cancel',
  confirmLabel: 'Mark as Done',
  confirmVariant: 'primary',
} as const

export const historyStatusLabels = {
  pending: 'Pending',
  waiting: 'Waiting',
  accepted: 'Accepted',
  completed: 'Completed',
  rejected: 'Rejected',
  cancelled: 'Cancelled',
} as const

export type HistoryStatus = keyof typeof historyStatusLabels
export type HistoryStatusFilter = Exclude<HistoryStatus, 'waiting'>

export const historyStatusFilterLabels: Record<HistoryStatusFilter, string> = {
  pending: 'Pending',
  accepted: 'Accepted',
  completed: 'Completed',
  rejected: 'Rejected',
  cancelled: 'Cancelled',
}

export function readHistoryStatusFilter(value: unknown): HistoryStatusFilter | '' {
  return typeof value === 'string' && Object.hasOwn(historyStatusFilterLabels, value)
    ? value as HistoryStatusFilter
    : ''
}

export function historyStatusQuery(status: HistoryStatusFilter | ''): TransactionStatus | '' {
  return status
}

export function requestLinkId(value: unknown): number | null {
  if (typeof value !== 'string' || !/^[1-9][0-9]*$/.test(value)) return null
  const id = Number(value)
  return Number.isSafeInteger(id) ? id : null
}

export function needsListingReview(request: MarketplaceHistoryRow, box: 'incoming' | 'outgoing'): boolean {
  // Genuine updated-listing review: a previously confirmed browse request became pending confirmation again after seller edit.
  // Browse creation sets confirmation=true; editTerms flips it to false and keeps request pending.
  if (request.intent === 'browse_request') {
    return box === 'outgoing' && request.status === 'pending' && request.confirmation === false
  }

  // Matched offers start pending with confirmation=false (initial buyer confirmation) and are rejected on listing edits.
  // Matched requests start confirmed and are rejected on listing edits.
  // Existing persisted state has no reliable "edited after confirmation" marker for matched rows.
  return false
}

export function historyStatus(request: MarketplaceHistoryRow): HistoryStatus {
  return request.status === 'pending' && request.intent === 'browse_request' && request.listing?.status === 'reserved'
    ? 'waiting'
    : request.status
}

export function listingManagementRestriction(status: MarketplaceListing['status']): string {
  if (status === 'pending' || status === 'active') return ''
  if (status === 'reserved') return 'Release the reservation before editing or closing this listing.'
  return 'This listing can no longer be edited or closed.'
}

export function parseCampusMeeting(localDateTime: string): Date {
  return new Date(`${localDateTime}+06:30`)
}

export function currentCampusDate(): string {
  return new Date(Date.now() + (6 * 60 + 30) * 60_000).toISOString().slice(0, 10)
}

export function formatTransactionDate(date: string | null | undefined): string {
  const timestamp = date ? Date.parse(date) : NaN
  if (!Number.isFinite(timestamp)) return '—'
  return new Date(timestamp).toLocaleString('en-GB', {
    timeZone: 'Asia/Yangon',
    day: '2-digit', month: 'short', year: 'numeric',
    hour: '2-digit', minute: '2-digit', hour12: true,
  })
}

const conflictMessages: Record<string, string> = {
  active_pair_exists: 'An active request or offer already exists for these listings. Check your request or offer history.',
  direct_request_exists: 'The buyer already has a Browse request for this item. Check Sent Requests.',
  idempotency_key_reused: 'This submission identifier is already in use. Check your request or offer history before starting again.',
  listing_terms_changed: 'The listing terms changed. Review the latest details before confirming again.',
  listing_reserved: 'Another transaction already reserved one of these listings.',
  listing_unavailable: 'One of these listings is no longer available.',
  buyer_confirmation_required: 'The buyer must confirm the terms before you can continue.',
  participant_unavailable: 'A participant is currently unavailable.',
  reservation_inconsistent: 'The reservation could not be verified. Refresh the transaction before continuing.',
  invalid_transition: 'This action is no longer available. Review the current transaction.',
  stale_transaction: 'This transaction changed. Review the current details before confirming another action.',
  precondition_required: 'The transaction needs to be refreshed before you can act.',
}

export function transactionError(error: unknown, creating = false, history = 'Sent Requests', fallback?: string) {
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
        : fallback ?? 'The action outcome is unknown. Check the refreshed transaction before continuing.',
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
    return { uncertain, refresh: false, text: fallback ?? Object.values(data?.errors ?? {}).flat()[0] ?? 'Review the form and try again.' }
  }
  return {
    uncertain,
    refresh: status === 409 || status === 428,
    reviewTerms: data?.code === 'listing_terms_changed',
    text: conflictMessages[data?.code ?? ''] ?? fallback ?? 'The action could not be completed. Refresh and review the current details.',
  }
}
