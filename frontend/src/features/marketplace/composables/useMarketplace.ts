import { useInfiniteQuery, useQuery, useMutation, useQueryClient } from "@tanstack/vue-query";
import { isAxiosError } from "axios";

import { computed, type MaybeRefOrGetter, toValue } from "vue";
import { useToast } from "@/composables/useToast";
import { authSession } from "@/modules/auth/authToken";
import { notificationQueryKeys } from "@/features/notifications/queries/notificationQueryKeys";
import { marketplaceTransactionsApi } from "../api/marketplaceTransactionsApi";

import { marketplaceApi } from "../api/marketplaceApi";

import type {
  ListingRequestForm,
  MarketplaceListing,
  UpdateListingRequestStatusPayload,
  AcceptListingRequestPayload,
  ListingRequestStatus,
  ListingReservationRevision,
  MarketplaceRequestHistoryFilters,
  ConfirmListingRequestPayload,
} from "../types/marketplace";

import type { MarketplaceListingFilters } from "../api/marketplaceApi";

export const marketplaceKeys = {
  all: ["marketplace"] as const,
  matches: () => [...marketplaceKeys.all, "matches"] as const,
  transactions: () => [...marketplaceKeys.all, "transactions"] as const,

  listings: (filters: MarketplaceListingFilters = {}) =>
    [...marketplaceKeys.all, "listings", filters] as const,

  myListings: () => [...marketplaceKeys.all, "my-listings"] as const,

  listing: (id: number) => [...marketplaceKeys.all, "listing", id] as const,

  myRequestsRoot: () => [...marketplaceKeys.all, "my-requests"] as const,

  myRequests: (status?: ListingRequestStatus | "", search?: string) =>
    [
      ...marketplaceKeys.myRequestsRoot(),
      status ?? "",
      search ?? "",
    ] as const,

  listingRequests: (id: number, status?: ListingRequestStatus) =>
    status
      ? ([...marketplaceKeys.all, "listing-requests", id, status] as const)
      : ([...marketplaceKeys.all, "listing-requests", id] as const),

  categories: () => [...marketplaceKeys.all, "categories"] as const,

  campusLocations: () => [...marketplaceKeys.all, "campus-locations"] as const,

  savedListings: () => [...marketplaceKeys.all, "saved-listings"] as const,
};

function invalidateMarketplaceState(queryClient: ReturnType<typeof useQueryClient>) {
  return Promise.all([
    queryClient.invalidateQueries({ queryKey: marketplaceKeys.all }),
    queryClient.invalidateQueries({ queryKey: notificationQueryKeys.all }),
  ]);
}

// ============================================
// Browse All Listings
// ============================================

export function useMarketplaceListings(
  filters: MaybeRefOrGetter<MarketplaceListingFilters> = {},
) {
  const currentFilters = computed(() => toValue(filters));

  return useQuery({
    queryKey: computed(() => marketplaceKeys.listings(currentFilters.value)),

    queryFn: () => marketplaceApi.getListings(currentFilters.value),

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

    enabled: computed(() => Number.isSafeInteger(toValue(id)) && toValue(id) > 0),

    retry: (failureCount, error) => {
      if (isAxiosError(error) && error.response?.status === 404) return false;
      return failureCount < 1;
    },
  });
}

// ============================================
// Seller: My Listings
// ============================================

export function useMyListings(
  filters: MaybeRefOrGetter<MarketplaceListingFilters> = {},
) {
  const currentFilters = computed(() => toValue(filters));

  return useQuery({
    queryKey: computed(() => [
      ...marketplaceKeys.myListings(),
      authSession.value.version,
      currentFilters.value,
    ]),

    queryFn: () => marketplaceApi.getMyListings(currentFilters.value),

    enabled: computed(() => authSession.value.authenticated),

    staleTime: 30_000,
  });
}

export function useOwnedItemsForHistory() {
  return useQuery({
    queryKey: computed(() => [...marketplaceKeys.myListings(), authSession.value.version, "history-picker"]),
    enabled: computed(() => authSession.value.authenticated),
    staleTime: 30_000,
    queryFn: async ({ signal }) => {
      const perPage = 100;
      const items = new Map<number, MarketplaceListing>();
      let lastPage = 1;
      for (let page = 1; page <= lastPage; page++) {
        const { data, meta } = await marketplaceApi.getMyListings({ page }, signal, perPage);
        lastPage = meta.last_page;
        for (const listing of data) {
          items.set(listing.id, listing);
        }
      }

      return [...items.values()];
    },
  });
}

// ============================================
// Buyer: My Requests
// ============================================

export function useMyRequests(
  filters: MaybeRefOrGetter<{
    status?: ListingRequestStatus | "";
    search?: string;
  }> = {},
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  const currentFilters = computed(() => toValue(filters));

  return useQuery({
    queryKey: computed(() => [
      ...marketplaceKeys.myRequests(
        currentFilters.value.status,
        currentFilters.value.search,
      ),
      authSession.value.version,
    ]),

    queryFn: () => marketplaceApi.getMyRequests(currentFilters.value),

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
  search?: MaybeRefOrGetter<string>,
) {
  const currentListingId = computed(() => toValue(listingId));

  const currentStatus = computed(() => (status ? toValue(status) : ""));
  const currentSearch = computed(() => (search ? toValue(search) : ""));

  return useQuery({
    queryKey: computed(() =>
      [
        ...marketplaceKeys.listingRequests(
          currentListingId.value,
          currentStatus.value || undefined,
        ),
        currentSearch.value,
        authSession.value.version,
      ],
    ),

    queryFn: () =>
      marketplaceApi.getListingRequests(
        currentListingId.value,
        currentStatus.value || undefined,
        currentSearch.value || undefined,
      ),

    enabled: computed(() => authSession.value.authenticated && currentListingId.value > 0),

    staleTime: 30_000,
  });
}

export function useMarketplaceRequestHistory(
  listingId: () => number | null,
  filters: () => MarketplaceRequestHistoryFilters,
  page: () => number,
  enabled: () => boolean = () => true,
) {
  return useQuery({
    queryKey: computed(() => {
      const id = listingId();
      const context = { id, filters: filters(), page: page(), session: authSession.value.version };
      return id === null
        ? [...marketplaceKeys.myRequestsRoot(), id, "history", context] as const
        : [...marketplaceKeys.all, "listing-requests", id, "history", context] as const;
    }),
    queryFn: ({ queryKey: [, , , , context], signal }) =>
      marketplaceApi.getRequestHistory(context.id, context.filters, signal, context.page),
    enabled: computed(() => {
      const id = listingId();
      return authSession.value.authenticated && enabled() && (id === null || id > 0);
    }),
  });
}

export function useIncomingMarketplaceRequestHistory(
  listingId: () => number | null,
  filters: () => Omit<MarketplaceRequestHistoryFilters, "requestId">,
  page: () => number,
  enabled: () => boolean,
) {
  return useQuery({
    queryKey: computed(() => {
      const id = listingId();
      const context = { id, filters: filters(), page: page(), session: authSession.value.version };
      return id === null
        ? [...marketplaceKeys.myRequestsRoot(), id, "incoming-history", context] as const
        : [...marketplaceKeys.all, "listing-requests", id, "incoming-history", context] as const;
    }),
    queryFn: ({ queryKey: [, , , , context], signal }) =>
      marketplaceApi.getRequestHistory(context.id, context.filters, signal, context.page, "incoming"),
    enabled: computed(() => {
      const id = listingId();
      return authSession.value.authenticated && enabled() && (id === null || id > 0);
    }),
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

      await invalidateMarketplaceState(queryClient);
    },
  });
}

// ============================================
// Seller: Accept or Reject Request

export function useUpdateRequestStatus() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({
      requestId,
      payload,
    }: {
      requestId: number;
      payload: UpdateListingRequestStatusPayload;
    }) => marketplaceApi.updateRequestStatus(requestId, payload),

    onSuccess: async () => {
      await invalidateMarketplaceState(queryClient);
    },
  });
}

// ============================================
// Buyer: Cancel Own Request
// ============================================

export function useCancelListingRequest() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (requestId: number) => marketplaceApi.cancelRequest(requestId),

    onSuccess: async () => {
      await invalidateMarketplaceState(queryClient);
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

    onSuccess: async () => {
      await invalidateMarketplaceState(queryClient);
    },
  });
}

// ============================================
// Buyer: Confirm Updated Listing
// ============================================

export function useConfirmListingRequest() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({
      requestId,
      payload,
    }: {
      requestId: number;
      payload: ConfirmListingRequestPayload;
    }) => marketplaceApi.confirmListingRequest(requestId, payload),

    onSuccess: async () => {
      // Refresh buyer requests, seller requests,
      // listing details and seller listings.
      await invalidateMarketplaceState(queryClient);
    },
  });
}

// ============================================
// Seller: Release Schedule
// ============================================

export function useReleaseSchedule() {
  return useBrowseReservationAction(marketplaceApi.releaseSchedule);
}

// ============================================
// Seller: Mark Listing as Done
// ============================================

export function useCompleteListing() {
  return useBrowseReservationAction(marketplaceApi.completeListing);
}

export function isBrowseReservationConflict(error: unknown) {
  if (!isAxiosError<{ code?: string }>(error)) return false;
  const { status, data } = error.response ?? {};
  return status === 428 || (
    status === 409 &&
    (data?.code === "stale_transaction" || data?.code === "reservation_inconsistent")
  );
}

function useBrowseReservationAction<T>(
  action: (listingId: number, payload: ListingReservationRevision) => Promise<T>,
) {
  const queryClient = useQueryClient();
  const toast = useToast();

  return useMutation({
    mutationFn: ({ listingId, payload }: { listingId: number; payload: ListingReservationRevision }) =>
      action(listingId, payload),
    retry: false,
    onMutate: () => authSession.value.version,

    onSuccess: async () => {
      await invalidateMarketplaceState(queryClient);
    },
    onError: async (error, { listingId }, session) => {
      if (session !== authSession.value.version || !isBrowseReservationConflict(error)) return;

      toast.error("This request has changed. Please review the latest schedule and try again.");
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: marketplaceKeys.myRequestsRoot() }),
        queryClient.invalidateQueries({ queryKey: marketplaceKeys.listingRequests(listingId) }),
        queryClient.invalidateQueries({ queryKey: marketplaceKeys.listing(listingId) }),
        queryClient.invalidateQueries({ queryKey: marketplaceKeys.myListings() }),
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
      await invalidateMarketplaceState(queryClient);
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

export function useCampusLocations(
  enabled: MaybeRefOrGetter<boolean> = true,
) {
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
  filtersOrEnabled: MaybeRefOrGetter<MarketplaceListingFilters | boolean> = {},
  suppliedFilters: MaybeRefOrGetter<MarketplaceListingFilters> = {},
) {
  const firstValue = computed(() => toValue(filtersOrEnabled));
  const currentFilters = computed<MarketplaceListingFilters>(() => {
    const value = firstValue.value;
    return typeof value === "boolean" ? toValue(suppliedFilters) : value;
  });
  const enabled = computed(() =>
    authSession.value.authenticated &&
    (typeof firstValue.value === "boolean" ? firstValue.value : true),
  );

  return useQuery({
    queryKey: computed(() => [
      ...marketplaceKeys.savedListings(),
      authSession.value.version,
      currentFilters.value,
    ]),

    queryFn: () => marketplaceApi.getSavedListings(currentFilters.value),

    enabled,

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

    onSuccess: async () => {
      await invalidateMarketplaceState(queryClient);
    },
  });
}

export function useDeleteListing() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (listingId: number) => marketplaceApi.deleteListing(listingId),

    onSuccess: async () => {
      await invalidateMarketplaceState(queryClient);
    },
  });
}

export function useWithdrawListing() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (listingId: number) => marketplaceTransactionsApi.withdraw(listingId),
    onSettled: () => invalidateMarketplaceState(queryClient),
  });
}
