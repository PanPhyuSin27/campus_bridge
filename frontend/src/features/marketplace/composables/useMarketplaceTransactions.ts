import { useInfiniteQuery, useMutation, useQuery, useQueryClient, type QueryKey } from '@tanstack/vue-query'
import { computed } from 'vue'
import axios from 'axios'
import { authSession } from '@/modules/auth/authToken'
import { marketplaceTransactionsApi } from '../api/marketplaceTransactionsApi'
import { marketplaceKeys } from './useMarketplace'
import type { MatchedCreatePayload, TransactionAction, TransactionActionPayload, TransactionFilters } from '../types/marketplaceTransactions'

const transactionsKey = marketplaceKeys.transactions()
const notificationsKey = marketplaceKeys.transactionNotifications()

function retryRead(failures: number, error: unknown) {
  const status = axios.isAxiosError(error) ? error.response?.status : undefined
  return failures < 1 && (status === undefined || status >= 500)
}

export function useTransactionHistory(filters: () => TransactionFilters) {
  return useInfiniteQuery({
    queryKey: computed(() => [...transactionsKey, authSession.value.version, 'history', filters()] as const),
    queryFn: ({ queryKey: [, , , , params], pageParam, signal }) =>
      marketplaceTransactionsApi.list(params, pageParam, signal),
    initialPageParam: 1,
    getNextPageParam: ({ links, meta }) => links.next ? meta.current_page + 1 : undefined,
    enabled: computed(() => authSession.value.authenticated),
    retry: retryRead,
  })
}

export function useTransactionDetail(id: () => number | null) {
  return useQuery({
    queryKey: computed(() => [...transactionsKey, authSession.value.version, 'detail', id()] as const),
    queryFn: ({ queryKey: [, , , , transactionId], signal }) => marketplaceTransactionsApi.detail(transactionId!, signal),
    enabled: computed(() => authSession.value.authenticated && id() !== null),
    retry: retryRead,
    refetchOnMount: 'always',
  })
}

export function useTransactionNotifications(enabled: () => boolean) {
  return useQuery({
    queryKey: computed(() => [...notificationsKey, authSession.value.version] as const),
    queryFn: ({ signal }) => marketplaceTransactionsApi.notifications(signal),
    enabled: computed(() => authSession.value.authenticated && enabled()),
    retry: retryRead,
  })
}

export function useRefreshMarketplaceTransactions() {
  const client = useQueryClient()
  return (ids: readonly (number | undefined)[]) => {
    const keys: QueryKey[] = [
      marketplaceKeys.matches(), marketplaceKeys.listings(), marketplaceKeys.myListings(),
      marketplaceKeys.myRequests(), transactionsKey, notificationsKey,
    ]
    for (const id of new Set(ids)) {
      if (id !== undefined) keys.push(marketplaceKeys.listing(id), marketplaceKeys.listingRequests(id))
    }
    return Promise.all(keys.map((queryKey) => client.invalidateQueries({ queryKey })))
  }
}

export function useCreateMatchedTransaction() {
  return useMutation({
    mutationFn: ({ payload, key }: { payload: MatchedCreatePayload; key: string }) =>
      marketplaceTransactionsApi.create(payload, key),
    retry: false,
  })
}

export function useActOnTransaction() {
  return useMutation({
    mutationFn: ({ id, action, payload }: { id: number; action: TransactionAction; payload: TransactionActionPayload }) =>
      marketplaceTransactionsApi.act(id, action, payload),
    retry: false,
  })
}
