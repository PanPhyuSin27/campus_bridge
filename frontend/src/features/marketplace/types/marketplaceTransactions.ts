import type { AcceptListingRequestPayload, MarketplaceListing } from './marketplace'

export type MatchedIntent = 'matched_request' | 'matched_offer'
export type TransactionIntent = 'browse_request' | MatchedIntent
export type TransactionBox = 'incoming' | 'outgoing'
export type TransactionStatus = 'pending' | 'accepted' | 'rejected' | 'cancelled' | 'completed'
export type TransactionAction = 'confirm' | 'accept' | 'reject' | 'cancel' | 'release' | 'complete'

export interface TransactionListing {
  id: number
  title: string
  listing_type: MarketplaceListing['listing_type']
  price: string | null
  status: string
  terms_version: number
}

interface Participant {
  id: number
  name: string | null
}

export interface MarketplaceTransaction {
  id: number
  intent: TransactionIntent
  status: TransactionStatus
  state_version: number
  source_listing: TransactionListing | null
  target_listing: TransactionListing
  initiator: Participant
  recipient: Participant
  viewer_side: TransactionBox
  viewer_role: 'buyer' | 'provider'
  pending_stage: 'awaiting_buyer_confirmation' | 'awaiting_schedule' | null
  allowed_actions: TransactionAction[]
  message: string | null
  reason: string | null
  schedule: {
    meeting_at: string | null
    seller_phone: string | null
    seller_message: string | null
    campus_location: { id: number; name: string } | null
  } | null
  created_at: string | null
  completed_at: string | null
}

export interface MatchedCreatePayload {
  intent: MatchedIntent
  source_listing_id: number
  target_listing_id: number
  source_terms_version: number
  target_terms_version: number
  message?: string
}

export interface TransactionFilters {
  box: TransactionBox
  status?: TransactionStatus
  intent?: TransactionIntent
}

export interface TransactionPage {
  data: MarketplaceTransaction[]
  links: { next: string | null }
  meta: { current_page: number }
}

export type TransactionActionPayload = { expected_state_version: number } &
  (Partial<AcceptListingRequestPayload> | {
    source_terms_version: number
    target_terms_version: number
  })

export interface TransactionNotification {
  id: string
  transaction_id: number
  intent: TransactionIntent
  event: string
  created_at: string | null
}
