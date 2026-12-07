import { http } from '@/services/http'
import type {
  MarketplaceTransaction,
  MatchedCreatePayload,
  TransactionAction,
  TransactionActionPayload,
  TransactionFilters,
  TransactionNotification,
  TransactionPage,
} from '../types/marketplaceTransactions'

const path = '/marketplace/transactions'

export const marketplaceTransactionsApi = {
  async create(payload: MatchedCreatePayload, key: string) {
    const { data } = await http.post<{ data: MarketplaceTransaction }>(path, payload, {
      headers: { 'Idempotency-Key': key },
      timeout: 15_000,
    })
    return data.data
  },

  async list(filters: TransactionFilters, page: number, signal: AbortSignal) {
    const { data } = await http.get<TransactionPage>(path, { params: { ...filters, page }, signal })
    return data
  },

  async detail(id: number, signal: AbortSignal) {
    const { data } = await http.get<{ data: MarketplaceTransaction }>(`${path}/${id}`, { signal })
    return data.data
  },

  async act(id: number, action: TransactionAction, payload: TransactionActionPayload) {
    const url = `${path}/${id}/${action}`
    const method = action === 'accept' ? 'post' : 'patch'
    const { data } = await http.request<{ data: MarketplaceTransaction }>({ method, url, data: payload, timeout: 15_000 })
    return data.data
  },

  async notifications(signal: AbortSignal) {
    const { data } = await http.get<{ data: TransactionNotification[] }>('/marketplace/transaction-notifications', { signal })
    return data.data
  },
}
