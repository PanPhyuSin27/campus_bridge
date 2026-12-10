import type { MarketplaceTransaction } from "./marketplaceTransactions";

export interface MarketplaceUser {
  id: number;
  name: string;
}

export interface MarketplaceCategory {
  id: number;
  name: string;
}

export interface MarketplaceImage {
  id: number;
  url: string;
  sort_order: number;
}

export interface MarketplaceBrowseTermsSnapshot {
  id: number;
  version: number;
  title: string;
  description: string | null;
  listing_type: MarketplaceListing["listing_type"];
  price: string | null;
  category_id: number;
  category: MarketplaceCategory | null;
  condition: MarketplaceListing["condition"];
  images: Array<{ id: number; url: string | null; sort_order: number }>;
}

export interface MarketplaceTermsSnapshot {
  browse?: MarketplaceBrowseTermsSnapshot;
  source?: Record<string, unknown>;
  target?: Record<string, unknown>;
}

export type ListingRequestStatus =
  | "pending"
  | "accepted"
  | "completed"
  | "rejected"
  | "cancelled";

export interface CampusLocation {
  id: number;
  name: string;
  building: string | null;
  display_name: string | null;
  is_active: boolean;
}

// Listing information included in a request
export interface ListingRequestListing {
  images?: MarketplaceImage[];
  id: number;
  title: string;
  price: string | null;
  terms_version?: number;
  listing_type: "sale" | "donation" | "wanted";
  status:
    | "pending"
    | "active"
    | "reserved"
    | "sold"
    | "closed"
    | "rejected";
}

export interface ListingRequestRequester {
  id: number;
  name: string;
}

export interface ListingRequest {
  id: number;
  state_version: number;
  terms_snapshot?: MarketplaceTermsSnapshot | null;

  // Changed to full MarketplaceListing
  listing: MarketplaceListing;

  requester: ListingRequestRequester | null;
  message: string | null;
  status: ListingRequestStatus;

  // Buyer confirmation
  confirmation: boolean;

  // Seller schedule information
  seller_phone: string | null;
  seller_message: string | null;
  meeting_at: string | null;
  campus_location: CampusLocation | null;

  created_at: string;
  updated_at: string;
}

export interface ListingRequestResponse {
  data: ListingRequest;
}

export interface ListingRequestsResponse {
  data: ListingRequest[];
  links?: {
    first: string | null;
    last: string | null;
    prev: string | null;
    next: string | null;
  };
  meta?: PaginationMeta;
}

export type MarketplaceRequestHistoryRow =
  | (ListingRequest & { intent: "browse_request" })
  | (MarketplaceTransaction & { intent: "matched_request" });

export type MarketplaceHistoryRow =
  | MarketplaceRequestHistoryRow
  | (MarketplaceTransaction & { intent: "matched_offer" });

export interface MarketplaceRequestHistoryPage {
  data: MarketplaceRequestHistoryRow[];
  links: {
    first: string | null;
    last: string | null;
    prev: string | null;
    next: string | null;
  };
  meta: PaginationMeta;
}

export interface MarketplaceRequestHistoryFilters {
  status?: ListingRequestStatus | "waiting" | "";
  search?: string;
  requestId?: number | null;
}

export interface ListingRequestForm {
  message?: string;
}

export interface CreateListingRequestPayload {
  message?: string;
}

export interface ListingRequestRevision {
  expected_state_version: number;
}

export interface ConfirmListingRequestPayload {
  expected_state_version: number;
}

export interface ListingReservationRevision extends ListingRequestRevision {
  listing_request_id: number;
}

export interface UpdateListingRequestStatusPayload {
  status: "rejected";
  seller_message?: string;
}

export interface AcceptListingRequestPayload {
  seller_phone: string;
  campus_location_id: number;
  seller_message: string;
  meeting_at: string;
}

export interface ScheduleDetails {
  seller_phone: string | null;
  seller_message: string | null;
  meeting_at: string | null;
  campus_location: CampusLocation | null;
}

export interface MarketplaceListing {
  has_legacy_requests?: boolean;
  id: number;
  title: string;
  description: string;
  listing_type: "sale" | "donation" | "wanted";
  price: string | null;
  condition: string;
  status: string;
  user: MarketplaceUser;
  category: MarketplaceCategory;
  images: MarketplaceImage[];
  created_at: string;
  updated_at: string;
}

export interface PaginationMeta {
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}

export interface MarketplaceListingsResponse {
  data: MarketplaceListing[];
  links: {
    first: string | null;
    last: string | null;
    prev: string | null;
    next: string | null;
  };
  meta: PaginationMeta;
}

export interface CampusLocationsResponse {
  data: CampusLocation[];
}

export type CreateListingPayload = {
  category_id: number;
  title: string;
  description?: string;
  listing_type: "sale" | "donation" | "wanted";
  price?: number | null;
  condition?: "new" | "like_new" | "good" | "fair" | "poor" | null;
  images: File[];
};
