import axios from 'axios'
import { ZodError } from 'zod'

export function isMarketplaceMatchAccessError(error: unknown): boolean {
  return axios.isAxiosError(error) && [401, 403].includes(error.response?.status ?? 0)
}

export function marketplaceMatchErrorMessage(error: unknown, details = false): string {
  if (error instanceof ZodError) return 'We received an unexpected response. Please try again.'

  const status = axios.isAxiosError(error) ? error.response?.status : undefined
  if (status === 401) return 'Your session expired. Sign in to continue.'
  if (status === 403) return 'Your account cannot access these Marketplace listings.'
  if (details && status === 404) return 'This listing is no longer available.'
  return details
    ? 'We couldn’t load this listing. Please try again.'
    : 'We couldn’t load your recommendations. Please try again.'
}

export function canRetryMarketplaceMatch(error: unknown): boolean {
  const status = axios.isAxiosError(error) ? error.response?.status : undefined
  return status !== 401 && status !== 403 && status !== 404
}
