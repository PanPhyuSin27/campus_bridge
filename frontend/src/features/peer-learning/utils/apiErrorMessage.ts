import axios from 'axios'

function responseMessage(data: unknown): string | null {
  if (!data || typeof data !== 'object' || !('message' in data)) return null

  const message = data.message
  return typeof message === 'string' && message.trim() ? message : null
}

/**
 * Extracts the backend's own error text for a forbidden response, but only when
 * it is a short, human-readable sentence. Anything long or structured (stack
 * traces, HTML error pages) is discarded so no internal detail leaks to the UI.
 */
function safeAuthorizationMessage(data: unknown): string | null {
  const message = responseMessage(data)

  if (message === null) return null

  const trimmed = message.trim()

  // Laravel's generic framework fallback is unhelpful; prefer the neutral text.
  if (trimmed === 'This action is unauthorized.') return null

  // Reject anything that looks like a leaked exception, stack trace or markup.
  if (trimmed.length > 200) return null
  if (/[\r\n\t]/.test(trimmed)) return null
  if (/<(?:!doctype|html|body|pre|div|span)\b/i.test(trimmed)) return null
  if (/\bSQLSTATE\b|#\d+\s+\/|Exception\b|\.php(?::\d+)?/i.test(trimmed)) return null

  return trimmed
}

export function getPeerLearningApiErrorMessage(
  error: unknown,
  action: string,
): string {
  if (!axios.isAxiosError(error)) {
    return `Could not ${action}. Please try again.`
  }

  const status = error.response?.status

  if (!error.response) {
    return 'Could not reach the server. Check that the backend is running and try again.'
  }

  if (status === 401) {
    return 'Please sign in again before using Peer Learning.'
  }

  if (status === 403) {
    // A 403 is not always an inactive account: the backend uses it for
    // ownership and business-rule rejections too. Show the server's own safe
    // message when it provides one, otherwise a neutral permission message.
    return safeAuthorizationMessage(error.response.data)
      ?? 'You do not have permission to perform this action.'
  }

  if (status !== undefined && status >= 500) {
    return `The server could not ${action}. Check the Laravel log for details.`
  }

  return responseMessage(error.response.data) ?? `Could not ${action} (HTTP ${status}).`
}
