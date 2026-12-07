import { useQuery, useMutation, useQueryClient } from "@tanstack/vue-query";

import { computed, type MaybeRefOrGetter, toValue } from "vue";
import { useToast } from "@/composables/useToast";
import { authSession } from "@/modules/auth/authToken";

import { marketplaceTransactionsApi } from "../api/marketplaceTransactionsApi";
import { marketplaceApi, type MarketplaceListingFilters } from "../api/marketplaceApi";
import { notificationQueryKeys } from "@/features/notifications/queries/notificationQueryKeys";

import type {
  ListingRequestForm,
  ListingRequest,
  UpdateListingRequestStatusPayload,
  AcceptListingRequestPayload,
  ListingRequestStatus,
} from "../types/marketplace";

// ============================================
// Query Keys
// ============================================

export const marketplaceKeys = {
  all: ["marketplace"] as const,
  matches: () => [...marketplaceKeys.all, "matches"] as const,
  transactions: () => [...marketplaceKeys.all, "transactions"] as const,

  // Listings
  listings: () => [...marketplaceKeys.all, "listings"] as const,

  myListings: () => [...marketplaceKeys.all, "my-listings"] as const,

  listing: (id: number) => [...marketplaceKeys.all, "listing", id] as const,

  // Listing Requests
  myRequests: (status?: ListingRequestStatus) =>
    status
      ? [...marketplaceKeys.all, "my-requests", status] as const
      : [...marketplaceKeys.all, "my-requests"] as const,

  listingRequests: (id: number, status?: ListingRequestStatus) =>
    status
      ? [...marketplaceKeys.all, "listing-requests", id, status] as const
      : [...marketplaceKeys.all, "listing-requests", id] as const,

  // Other
  categories: () => [...marketplaceKeys.all, "categories"] as const,

  campusLocations: () => [...marketplaceKeys.all, "campus-locations"] as const,

  savedListings: () => [...marketplaceKeys.all, "saved-listings"] as const,
};

// ============================================
// Browse All Listings
// ============================================

export function useMarketplaceListings(filters: MaybeRefOrGetter<MarketplaceListingFilters> = {}) {
  return useQuery({
    queryKey: computed(() => [...marketplaceKeys.listings(), toValue(filters)] as const),

    queryFn: ({ queryKey: [, , params] }) => marketplaceApi.getListings(params),

    staleTime: 30_000,
  });
}

// ============================================
// Listing Detail
// ============================================

export function useMarketplaceListing(id: MaybeRefOrGetter<number>) {
  return useQuery({
    queryKey: computed(() => marketplaceKeys.listing(toValue(id))),

    queryFn: () => marketplaceApi.getListing(toValue(id)),

    enabled: computed(() => toValue(id) > 0),
  });
}

// ============================================
// Seller: My Listings
// ============================================

export function useMyListings(filters: MaybeRefOrGetter<MarketplaceListingFilters> = {}) {
  return useQuery({
    queryKey: computed(() => [...marketplaceKeys.myListings(), authSession.value.version, toValue(filters)] as const),

    queryFn: ({ queryKey: [, , , params] }) => marketplaceApi.getMyListings(params),

    enabled: computed(() => authSession.value.authenticated),
    staleTime: 30_000,
  });
}

// ============================================
// Buyer: My Requests
// ============================================

export function useMyRequests(
  status?: MaybeRefOrGetter<ListingRequestStatus | "">,
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  return useQuery({
    queryKey: computed(() => [
      ...marketplaceKeys.myRequests(status ? toValue(status) || undefined : undefined),
      authSession.value.version,
    ]),

    queryFn: () => marketplaceApi.getMyRequests(
      { status: status ? toValue(status) || undefined : undefined },
    ),
    enabled: computed(() => authSession.value.authenticated && toValue(enabled)),

    staleTime: 30_000,
  });
}

// ============================================
// Seller: Get Requests for a Listing
// ============================================

export function useListingRequests(
  listingId: MaybeRefOrGetter<number>,
  status?: MaybeRefOrGetter<ListingRequestStatus | "">,
) {
  return useQuery({
    queryKey: computed(() => [
      ...marketplaceKeys.listingRequests(toValue(listingId), status ? toValue(status) || undefined : undefined),
      authSession.value.version,
    ]),

    queryFn: () => marketplaceApi.getListingRequests(
      toValue(listingId),
      status ? toValue(status) || undefined : undefined,
    ),

    enabled: computed(() => authSession.value.authenticated && toValue(listingId) > 0),
  });
}

// ============================================
// Buyer: Send Listing Request
// ============================================

export function useSendListingRequest(listingId: number) {
  const queryClient = useQueryClient();
  const toast = useToast();

  return useMutation({
    mutationFn: (payload: ListingRequestForm) =>
      marketplaceApi.sendRequest(listingId, payload),

    onSuccess: async () => {
      toast.success("Marketplace request sent successfully.");

      await Promise.all([
        queryClient.invalidateQueries({
          queryKey: marketplaceKeys.listing(listingId),
        }),

        queryClient.invalidateQueries({
          queryKey: marketplaceKeys.listingRequests(listingId),
        }),

        queryClient.invalidateQueries({
          queryKey: marketplaceKeys.myRequests(),
        }),
        queryClient.invalidateQueries({
          queryKey: marketplaceKeys.matches(),
        }),
        queryClient.invalidateQueries({ queryKey: marketplaceKeys.transactions() }),
        queryClient.invalidateQueries({ queryKey: notificationQueryKeys.all }),
      ]);
    },
  });
}

// ============================================
// Seller: Accept or Reject Request
// ============================================

export function useUpdateRequestStatus() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({
      requestId,
      status,
      expected_state_version,
      seller_message,
    }: {
      requestId: number;
    } & UpdateListingRequestStatusPayload) => marketplaceApi.updateRequestStatus(requestId, { status, expected_state_version, seller_message }),

    onSettled: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: marketplaceKeys.all }),
        queryClient.invalidateQueries({ queryKey: notificationQueryKeys.all }),
      ]);
    },
  });
}

// ============================================
// Buyer: Cancel Own Request
// ============================================

export function useCancelListingRequest() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (request: Pick<ListingRequest, "id" | "state_version">) =>
      marketplaceApi.cancelRequest(request.id, { expected_state_version: request.state_version }),

    onSettled: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: marketplaceKeys.all }),
        queryClient.invalidateQueries({ queryKey: notificationQueryKeys.all }),
      ]);
    },
  });
}

// ============================================
// Seller: Accept Request and Schedule
// ============================================

export function useAcceptListingRequest() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({
      requestId,
      payload,
    }: {
      requestId: number;
      payload: AcceptListingRequestPayload;
    }) => marketplaceApi.acceptRequest(requestId, payload),

    onSettled: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: marketplaceKeys.all }),
        queryClient.invalidateQueries({ queryKey: notificationQueryKeys.all }),
      ]);
    },
  });
}

// ============================================
// Buyer: Confirm Updated Listing
// ============================================

export function useConfirmListingRequest() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (request: Pick<ListingRequest, "id" | "state_version">) =>
      marketplaceApi.confirmListingRequest(request.id, { expected_state_version: request.state_version }),

    onSettled: async () => {
      // Refresh buyer requests, seller requests,
      // listing details and seller listings.
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: marketplaceKeys.all }),
        queryClient.invalidateQueries({ queryKey: notificationQueryKeys.all }),
      ]);
    },
  });
}

// ============================================
// Seller: Release Schedule
// ============================================

export function useReleaseSchedule() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (request: ListingRequest) => marketplaceApi.releaseSchedule(request.listing.id, {
      listing_request_id: request.id,
      expected_state_version: request.state_version,
    }),

    onSettled: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: marketplaceKeys.all }),
        queryClient.invalidateQueries({ queryKey: notificationQueryKeys.all }),
      ]);
    },
  });
}

// ============================================
// Seller: Mark Listing as Done
// ============================================

export function useCompleteListing() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (request: ListingRequest) => marketplaceApi.completeListing(request.listing.id, {
      listing_request_id: request.id,
      expected_state_version: request.state_version,
    }),

    onSettled: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: marketplaceKeys.all }),
        queryClient.invalidateQueries({ queryKey: notificationQueryKeys.all }),
      ]);
    },
  });
}

// ============================================
// Create Listing
// ============================================

export function useCreateListing() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (formData: FormData) => marketplaceApi.createListing(formData),

    onSuccess: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: marketplaceKeys.all }),
        queryClient.invalidateQueries({ queryKey: notificationQueryKeys.all }),
      ]);
    },
  });
}

// ============================================
// Marketplace Categories
// ============================================

export function useMarketplaceCategories() {
  return useQuery({
    queryKey: marketplaceKeys.categories(),

    queryFn: () => marketplaceApi.getCategories(),
  });
}

// ============================================
// Campus Locations
// ============================================

export function useCampusLocations(enabled: MaybeRefOrGetter<boolean> = true) {
  return useQuery({
    queryKey: marketplaceKeys.campusLocations(),

    queryFn: () => marketplaceApi.getCampusLocations(),
    enabled: computed(() => toValue(enabled)),

    staleTime: 5 * 60 * 1000,
  });
}

// ============================================
// Saved Listings
// ============================================

export function useSavedListings(
  enabled: MaybeRefOrGetter<boolean> = true,
  filters: MaybeRefOrGetter<MarketplaceListingFilters> = {},
) {
  return useQuery({
    queryKey: computed(() => [...marketplaceKeys.savedListings(), authSession.value.version, toValue(filters)] as const),

    queryFn: ({ queryKey: [, , , params] }) => marketplaceApi.getSavedListings(params),
    enabled: computed(() => authSession.value.authenticated && toValue(enabled)),

    staleTime: 30_000,
  });
}

// ============================================
// Save Listing
// ============================================

export function useSaveListing() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (listingId: number) => marketplaceApi.saveListing(listingId),

    onSuccess: async () => {
      await queryClient.invalidateQueries({
        queryKey: marketplaceKeys.savedListings(),
      });
    },
  });
}

// ============================================
// Unsave Listing
// ============================================

export function useUnsaveListing() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (listingId: number) => marketplaceApi.unsaveListing(listingId),

    onSuccess: async () => {
      await queryClient.invalidateQueries({
        queryKey: marketplaceKeys.savedListings(),
      });
    },
  });
}
export function useUpdateListing() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({
      listingId,
      formData,
    }: {
      listingId: number;
      formData: FormData;
    }) => marketplaceApi.updateListing(listingId, formData),

    onSuccess: async (_data, variables) => {
      await Promise.all([
        queryClient.invalidateQueries({
          queryKey: marketplaceKeys.all,
        }),
        queryClient.invalidateQueries({
          queryKey: marketplaceKeys.listing(variables.listingId),
        }),
      ]);
    },
  });
}

export function useDeleteListing() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (listingId: number) => marketplaceApi.deleteListing(listingId),
    onSuccess: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: marketplaceKeys.all }),
        queryClient.invalidateQueries({ queryKey: notificationQueryKeys.all }),
      ]);
    },
  });
}

export function useWithdrawListing() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: marketplaceTransactionsApi.withdraw,
    onSettled: () => Promise.all([
      queryClient.invalidateQueries({ queryKey: marketplaceKeys.all }),
      queryClient.invalidateQueries({ queryKey: notificationQueryKeys.all }),
    ]),
  });
}
