import axios from 'axios'
import type { Router } from 'vue-router'
import { NOT_FOUND_LOCATION } from './routeValidation'

/** True only for a real HTTP 404 response from the backend. */
export function isHttpNotFoundError(error: unknown): boolean {
  return axios.isAxiosError(error) && error.response?.status === 404
}

/**
 * Send the current navigation to the full-screen not-found route without
 * stacking repeated redirects if several resources fail together.
 */
export function redirectToNotFound(router: Router): void {
  if (router.currentRoute.value.path === NOT_FOUND_LOCATION.path) return
  void router.replace(NOT_FOUND_LOCATION)
}
