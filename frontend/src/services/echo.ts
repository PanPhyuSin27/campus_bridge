import { onScopeDispose, watch } from 'vue'
import { useQueryClient } from '@tanstack/vue-query'
import { authSession, isAuthSessionCurrent } from '@/modules/auth/authToken'
import { notificationQueryKeys } from '@/features/notifications/queries/notificationQueryKeys'
import { connectNotificationSocket } from '@/features/notifications/realtime/notificationSocket'

export function useNotificationRealtime() {
  const client = useQueryClient()
  let dispose: (() => void) | undefined

  function stop() {
    dispose?.()
    dispose = undefined
  }

  watch(authSession, stop, { flush: 'sync' })
  onScopeDispose(stop)

  return (userId: number) => {
    stop()

    const version = authSession.value.version
    const filters = { queryKey: notificationQueryKeys.account(version) }
    let active = true
    let refreshing = false
    let refreshPending = false
    const isCurrent = () => active && isAuthSessionCurrent(version)

    async function refreshNotifications() {
      if (!isCurrent()) return
      refreshPending = true
      if (refreshing) return

      refreshing = true
      try {
        while (refreshPending && isCurrent()) {
          // An in-flight read may have started before this notification committed.
          await client.cancelQueries({ ...filters, fetchStatus: 'fetching' })
          if (!isCurrent()) return
          refreshPending = false
          await client.invalidateQueries(filters, { cancelRefetch: false })
        }
      } finally {
        refreshing = false
      }
    }

    let disconnect: (() => void) | undefined
    try {
      disconnect = connectNotificationSocket(userId, refreshNotifications)
    } catch {
      // The inbox and unread count continue polling if Echo cannot start.
    }

    dispose = () => {
      active = false
      disconnect?.()
    }
  }
}
