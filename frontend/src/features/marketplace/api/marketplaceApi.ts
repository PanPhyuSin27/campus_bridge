import { http } from "../../../services/http";
import {
  marketplaceMatchDetailsSchema,
  marketplaceMatchResponseSchema,
  type MarketplaceMatchDetails,
  type MarketplaceMatchResponse,
} from "../types/marketplaceMatches";
import { MARKETPLACE_ITEMS_PER_PAGE } from "@/constants/pagination";

import type {
  MarketplaceListing,
  MarketplaceListingsResponse,
  ListingRequest,
  ListingRequestForm,
  ListingRequestResponse,
  ListingRequestsResponse,
  ListingRequestStatus,
  ListingReservationRevision,
  UpdateListingRequestStatusPayload,
  CampusLocationsResponse,
  AcceptListingRequestPayload,
  ConfirmListingRequestPayload,
  MarketplaceRequestHistoryFilters,
  MarketplaceRequestHistoryPage,
} from "../types/marketplace";

export interface MarketplaceListingFilters {
  page?: number;
  search?: string;
  category_id?: number | string;
  listing_type?: string;
  status?: string;
  exclude_closed?: boolean;
  user_id?: number;
}

export const marketplaceApi = {
  async getMatchingItems(page: number, limit: number, signal?: AbortSignal): Promise<MarketplaceMatchResponse> {
    const response = await http.get<unknown>("/marketplace/matches/items", { params: { page, limit }, signal });
    return marketplaceMatchResponseSchema.parse(response.data);
  },

  async getMatchingWantedPosts(page: number, limit: number, signal?: AbortSignal): Promise<MarketplaceMatchResponse> {
    const response = await http.get<unknown>("/marketplace/matches/wanted", { params: { page, limit }, signal });
    return marketplaceMatchResponseSchema.parse(response.data);
  },

  async getMatchesForListing(id: number, limit: number, signal?: AbortSignal): Promise<MarketplaceMatchResponse> {
    const response = await http.get<unknown>(`/marketplace/matches/listings/${id}`, { params: { limit }, signal });
    return marketplaceMatchResponseSchema.parse(response.data);
  },

  async getMatchedListingDetails(id: number, signal?: AbortSignal): Promise<MarketplaceMatchDetails> {
    const response = await http.get<unknown>(`/marketplace/listings/${id}`, { signal });
    return marketplaceMatchDetailsSchema.parse(response.data).data;
  },

  // ============================================
  // Browse all listings
  // GET /marketplace/listings
  // ============================================

  async getListings(
    filters: MarketplaceListingFilters = {},
  ): Promise<MarketplaceListingsResponse> {
    const params = {
      page: filters.page ?? 1,
      per_page: MARKETPLACE_ITEMS_PER_PAGE,
      ...(filters.search?.trim()
        ? { search: filters.search.trim() }
        : {}),
      ...(filters.category_id
        ? { category_id: filters.category_id }
        : {}),
      ...(filters.listing_type
        ? { listing_type: filters.listing_type }
        : {}),
      ...(filters.status
        ? { status: filters.status }
        : {}),
      ...(filters.user_id
        ? { user_id: filters.user_id }
        : {}),
    };

    const response = await http.get<MarketplaceListingsResponse>(
      "/marketplace/listings",
      { params },
    );

    return response.data;
  },

  // ============================================
  // View listing detail
  // GET /marketplace/listings/{id}
  // ============================================

  async getListing(id: number): Promise<MarketplaceListing> {
    const response = await http.get<{ data: MarketplaceListing }>(
      `/marketplace/listings/${id}`,
    );

    return response.data.data;
  },

  // ============================================
  // Send listing request
  // POST /marketplace/listings/{id}/requests
  // ============================================

  async sendRequest(
    listingId: number,
    payload: ListingRequestForm,
  ): Promise<ListingRequest> {
    const response = await http.post<ListingRequestResponse>(
      `/marketplace/listings/${listingId}/requests`,
      payload,
    );

    return response.data.data;
  },

  // ============================================
  // View requests for a listing (Seller)
  // GET /marketplace/listings/{id}/requests
  // ============================================

  async getListingRequests(
    listingId: number,
    status?: ListingRequestStatus,
    search?: string,
  ): Promise<ListingRequestsResponse> {
    const searchTerm = search?.trim();
    const response = await http.get<ListingRequestsResponse>(
      `/marketplace/listings/${listingId}/requests`,
      {
        params: {
          ...(status ? { status } : {}),
          ...(searchTerm ? { search: searchTerm } : {}),
        },
      },
    );

    return response.data;
  },

  // ============================================
  // Accept or Reject request (Seller)
  // PATCH /marketplace/requests/{id}/status
  // ============================================

  async updateRequestStatus(
    requestId: number,
    payload: UpdateListingRequestStatusPayload,
  ): Promise<ListingRequest> {
    const response = await http.patch<ListingRequestResponse>(
      `/marketplace/requests/${requestId}/status`,
      payload,
    );

    return response.data.data;
  },

  // ============================================
  // Cancel own request (Student)
  // PATCH /marketplace/requests/{id}/cancel
  // ============================================

  async cancelRequest(requestId: number) {
    const response = await http.patch<{
      message: string;
      data: ListingRequest;
    }>(`/marketplace/requests/${requestId}/cancel`);

    return response.data;
  },


  // ============================================
  // View my requests (Student)
  // GET /marketplace/my-requests
  // ============================================

  async getMyRequests(filters: {
    status?: ListingRequestStatus | "";
    search?: string;
  } = {}): Promise<ListingRequestsResponse> {
    const search = filters.search?.trim();

    const params = {
      ...(filters.status ? { status: filters.status } : {}),
      ...(search ? { search } : {}),
    };

    const response = await http.get<ListingRequestsResponse>(
      "/marketplace/my-requests",
      { params },
    );

    return response.data;
  },

  async getRequestHistory(
    listingId: number | null,
    filters: MarketplaceRequestHistoryFilters,
    signal: AbortSignal,
    page: number,
    box?: "incoming",
  ): Promise<MarketplaceRequestHistoryPage> {
    const path = listingId === null ? "/marketplace/my-requests" : `/marketplace/listings/${listingId}/requests`;
    const response = await http.get<MarketplaceRequestHistoryPage>(path, {
      params: {
        box: listingId === null ? box : undefined,
        include_matched: 1,
        status: filters.status || undefined,
        search: filters.search?.trim() || undefined,
        request_id: filters.requestId ?? undefined,
        page,
        per_page: MARKETPLACE_ITEMS_PER_PAGE,
      },
      signal,
    });

    return response.data;
  },

  async getMyListings(
    filters: MarketplaceListingFilters = {},
    signal?: AbortSignal,
    perPage = MARKETPLACE_ITEMS_PER_PAGE,
  ): Promise<MarketplaceListingsResponse> {
    const params = {
      page: filters.page ?? 1,
      per_page: perPage,
      ...(filters.exclude_closed ? { exclude_closed: 1 } : {}),
      ...(filters.search?.trim()
        ? { search: filters.search.trim() }
        : {}),
      ...(filters.category_id
        ? { category_id: filters.category_id }
        : {}),
      ...(filters.listing_type
        ? { listing_type: filters.listing_type }
        : {}),
      ...(filters.status
        ? { status: filters.status }
        : {}),
    };

    const response = await http.get<MarketplaceListingsResponse>(
      "/marketplace/my-listings",
      { params, signal },
    );

    return response.data;
  },

  // Get active campus locations
  async getCampusLocations(): Promise<CampusLocationsResponse> {
    const response = await http.get<CampusLocationsResponse>(
      "/campus/locations/active",
    );

    return response.data;
  },

  // Accept request and schedule meeting
  async acceptRequest(
    requestId: number,
    payload: AcceptListingRequestPayload,
  ): Promise<ListingRequest> {
    const response = await http.post<ListingRequestResponse>(
      `/marketplace/requests/${requestId}/accept`,
      payload,
    );

    return response.data.data;
  },

  // Release scheduled meeting
  async releaseSchedule(listingId: number, payload: ListingReservationRevision) {
    const response = await http.patch<ListingRequestResponse>(
      `/marketplace/listings/${listingId}/release-schedule`,
      payload,
    );

    return response.data;
  },

  // Mark listing as done
  async completeListing(listingId: number, payload: ListingReservationRevision) {
    const response = await http.patch<{
      message: string;
      data: {
        id: number;
        title: string;
        status: string;
      };
    }>(`/marketplace/listings/${listingId}/complete`, payload);

    return response.data;
  },

  // Get marketplace categories
  async getCategories() {
    const response = await http.get("/marketplace/categories");
    return response.data;
  },

  // Create marketplace listing
  async createListing(formData: FormData) {
    const response = await http.post("/marketplace/listings", formData);

    return response.data;
  },

  // ============================================
  // Save Marketplace Listing
  // POST /marketplace/listings/{id}/save
  // ============================================

  async saveListing(listingId: number): Promise<{ message: string }> {
    const response = await http.post<{ message: string }>(
      `/marketplace/listings/${listingId}/save`,
    );

    return response.data;
  },

  // ============================================
  // Unsave Marketplace Listing
  // DELETE /marketplace/listings/{id}/save
  // ============================================

  async unsaveListing(listingId: number): Promise<{ message: string }> {
    const response = await http.delete<{ message: string }>(
      `/marketplace/listings/${listingId}/save`,
    );

    return response.data;
  },

    // ============================================
    // Get Saved Listings
    // GET /marketplace/saved-listings
    // ============================================

    async getSavedListings(
      filters: MarketplaceListingFilters = {},
    ): Promise<MarketplaceListingsResponse> {
      const params = {
        page: filters.page ?? 1,
        per_page: MARKETPLACE_ITEMS_PER_PAGE,
        ...(filters.search?.trim()
          ? { search: filters.search.trim() }
          : {}),
        ...(filters.category_id
          ? { category_id: filters.category_id }
          : {}),
        ...(filters.listing_type
          ? { listing_type: filters.listing_type }
          : {}),
      };

      const response = await http.get<MarketplaceListingsResponse>(
        "/marketplace/saved-listings",
        { params },
      );

      return response.data;
    },

  // ============================================
  // Buyer: Confirm Updated Listing
  // PATCH /marketplace/requests/{id}/confirm
  // ============================================

  async confirmListingRequest(
    requestId: number,
    payload: ConfirmListingRequestPayload,
  ): Promise<ListingRequest> {
    const response = await http.patch<ListingRequestResponse>(
      `/marketplace/requests/${requestId}/confirm`,
      payload,
    );

    return response.data.data;
  },

  // ============================================
  // Update Marketplace Listing (Seller)
  // PUT /marketplace/listings/{id}
  // ============================================

  async updateListing(listingId: number, formData: FormData) {
    formData.append("_method", "PUT");

    const response = await http.post(
      `/marketplace/listings/${listingId}`,
      formData,
    );

    return response.data;
  },

  async deleteListing(listingId: number): Promise<void> {
    await http.delete("/marketplace/listings/" + listingId);
  },
};
