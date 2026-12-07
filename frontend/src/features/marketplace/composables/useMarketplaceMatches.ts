import { useInfiniteQuery, useQuery } from '@tanstack/vue-query'
import axios from 'axios'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { authSession } from '@/modules/auth/authToken'
import { marketplaceApi } from '../api/marketplaceApi'
import type { MarketplaceMatchDirection } from '../types/marketplaceMatches'
import { marketplaceKeys } from './useMarketplace'

const DEFAULT_LIMIT = 12
const FIRST_PAGE = 1

function retryMatchRead(failures: number, error: unknown) {
  const status = axios.isAxiosError(error) ? error.response?.status : undefined
  return failures < 1 && (status === undefined || status >= 500)
}

export function useMarketplaceMatches(
  direction: MaybeRefOrGetter<MarketplaceMatchDirection>,
  limit: MaybeRefOrGetter<number> = DEFAULT_LIMIT,
) {
  return useInfiniteQuery({
    queryKey: computed(() => [
      ...marketplaceKeys.matches(),
      authSession.value.version,
      toValue(direction),
      { page: FIRST_PAGE, limit: toValue(limit) },
    ] as const),
    initialPageParam: FIRST_PAGE,
    queryFn: ({ queryKey: [, , , tab, params], pageParam, signal }) =>
      tab === 'items'
        ? marketplaceApi.getMatchingItems(pageParam, params.limit, signal)
        : marketplaceApi.getMatchingWantedPosts(pageParam, params.limit, signal),
    getNextPageParam: (lastPage) => lastPage.meta.pagination?.next_page ?? undefined,
    enabled: computed(() => authSession.value.authenticated),
    retry: retryMatchRead,
  })
}

export function useMarketplaceMatchesForListing(
  listingId: MaybeRefOrGetter<number | null>,
  limit: MaybeRefOrGetter<number> = DEFAULT_LIMIT,
) {
  return useQuery({
    queryKey: computed(() => [
      ...marketplaceKeys.matches(),
      authSession.value.version,
      'source',
      toValue(listingId) ?? 0,
      { limit: toValue(limit) },
    ] as const),
    queryFn: ({ queryKey: [, , , , id, params], signal }) =>
      marketplaceApi.getMatchesForListing(id, params.limit, signal),
    enabled: computed(() => authSession.value.authenticated && (toValue(listingId) ?? 0) > 0),
    retry: retryMatchRead,
  })
}

export function useMarketplaceMatchDetails(listingId: MaybeRefOrGetter<number | null>) {
  return useQuery({
    queryKey: computed(() => [
      ...marketplaceKeys.matches(),
      authSession.value.version,
      'candidate-details',
      toValue(listingId) ?? 0,
    ] as const),
    queryFn: ({ queryKey: [, , , , id], signal }) =>
      marketplaceApi.getMatchedListingDetails(id, signal),
    enabled: computed(() => authSession.value.authenticated && (toValue(listingId) ?? 0) > 0),
    retry: retryMatchRead,
  })
}
