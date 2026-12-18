import axios from 'axios'

export function getMentorDiscoveryApiError(
  error: unknown,
  action: string,
): string {
  if (!axios.isAxiosError(error)) {
    return `Could not ${action}. Please try again.`
  }

  if (!error.response) {
    return 'Could not reach the server. Check that the backend is running and try again.'
  }

  const status = error.response.status

  if (status === 401) {
    return 'Please sign in again before browsing mentors.'
  }

  if (status === 403) {
    return 'An active student account is required to browse mentors.'
  }

  if (status === 404) {
    return 'This mentor profile or post is no longer available.'
  }

  if (status >= 500) {
    return `The server could not ${action}. Check the Laravel log for details.`
  }

  const data = error.response.data as { message?: unknown } | undefined
  if (typeof data?.message === 'string' && data.message.trim()) {
    return data.message
  }

  return `Could not ${action} (HTTP ${status}).`
}

/** The backend's terminal response when a Learning Need is no longer open. */
export function isMentorRecommendationNotOpenError(error: unknown): boolean {
  if (!axios.isAxiosError(error) || error.response?.status !== 409) {
    return false
  }

  const data = error.response.data as { code?: unknown } | undefined
  return data?.code === 'request_not_open'
}
