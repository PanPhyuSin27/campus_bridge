import axios from 'axios'

export type LaravelValidationErrors = Record<string, string | string[]>

export function getMentorValidationErrors(error: unknown): LaravelValidationErrors | null {
  if (!axios.isAxiosError(error)) return null
  if (error.response?.status !== 422) return null

  const data = error.response.data as { errors?: unknown } | undefined
  const errors = data?.errors
  if (!errors || typeof errors !== 'object' || Array.isArray(errors)) return null

  return errors as LaravelValidationErrors
}

export function getMentorApiError(error: unknown, action: string): string {
  if (!axios.isAxiosError(error)) return `Could not ${action}. Please try again.`
  if (!error.response) return 'Could not reach the server. Check that the backend is running.'

  const status = error.response.status
  if (status === 401) return 'Please sign in again before using Mentor Center.'
  if (status === 403) return 'This action requires an active student account.'
  if (status === 404) return 'The mentor profile or post could not be found.'
  if (status === 409) {
    // Conflict responses carry the specific reason (for example an archive
    // blocked by active learners, or a paused post refusing acceptance). Show
    // that safe sentence instead of flattening every conflict into one generic
    // message, which would leave the mentor with nothing actionable.
    const conflictMessage = safeConflictMessage(error.response.data)
    return conflictMessage ?? 'The requested mentor action conflicts with the current state.'
  }
  if (status >= 500) return 'Something went wrong on the server. Please try again.'

  const data = error.response.data as {
    message?: string
    errors?: Record<string, string | string[]>
  }

  if (status === 422 && data.errors) {
    const messages = Object.values(data.errors)
      .flat()
      .filter((message): message is string => typeof message === 'string')
    if (messages.length) return messages.join(' ')
  }

  if (data.message && !looksLikeRawDatabaseError(data.message)) {
    return data.message
  }

  return `Could not ${action} (HTTP ${status}).`
}

/**
 * Extracts the backend's own conflict text, but only when it is a short,
 * human-readable sentence. Anything long or structured (stack traces, HTML
 * error pages, SQL fragments) is discarded so no internal detail leaks.
 */
function safeConflictMessage(data: unknown): string | null {
  if (!data || typeof data !== 'object' || !('message' in data)) return null

  const message = (data as { message?: unknown }).message
  if (typeof message !== 'string') return null

  const trimmed = message.trim()
  if (!trimmed || trimmed.length > 240) return null
  if (/[\r\n\t]/.test(trimmed)) return null
  if (/<(?:!doctype|html|body|pre|div|span)\b/i.test(trimmed)) return null
  if (/\bSQLSTATE\b|Exception\b|\.php(?::\d+)?/i.test(trimmed)) return null

  return trimmed
}

function looksLikeRawDatabaseError(message: string): boolean {
  return /SQLSTATE|unknown column|base table or view|syntax error|constraint fails/i.test(message)
}
