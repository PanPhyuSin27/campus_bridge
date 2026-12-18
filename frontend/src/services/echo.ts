import { onScopeDispose, watch } from 'vue'
import { useQueryClient } from '@tanstack/vue-query'
import { authSession, isAuthSessionCurrent } from '@/modules/auth/authToken'
import { notificationQueryKeys } from '@/features/notifications/queries/notificationQueryKeys'
import { connectNotificationSocket } from '@/features/notifications/realtime/notificationSocket'
import { marketplaceKeys } from '@/features/marketplace/composables/useMarketplace'
import { peerLearningQueryKeys } from '@/features/peer-learning/queries/peerLearningQueryKeys'
import { mentorDiscoveryQueryKeys } from '@/features/mentor-discovery/queries/mentorDiscoveryQueryKeys'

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
    let marketplacePending = false
    let peerLearningPending = false
    const isCurrent = () => active && isAuthSessionCurrent(version)

    async function refreshNotifications(
      refreshMarketplace: boolean,
      refreshPeerLearning = false,
    ) {
      if (!isCurrent()) return
      refreshPending = true
      marketplacePending ||= refreshMarketplace
      peerLearningPending ||= refreshPeerLearning
      if (refreshing) return

      refreshing = true
      try {
        while (refreshPending && isCurrent()) {
          // An in-flight read may have started before this notification committed.
          await client.cancelQueries({ ...filters, fetchStatus: 'fetching' })
          if (!isCurrent()) return
          refreshPending = false
          const refreshMarketplaceQueries = marketplacePending
          marketplacePending = false
          const refreshPeerLearningQueries = peerLearningPending
          peerLearningPending = false
          await Promise.all([
            client.invalidateQueries(filters, { cancelRefetch: false }),
            refreshMarketplaceQueries ? client.invalidateQueries({ queryKey: marketplaceKeys.all }) : undefined,
            refreshPeerLearningQueries
              ? Promise.all([
                  client.invalidateQueries({ queryKey: peerLearningQueryKeys.requestLists() }),
                  client.invalidateQueries({ queryKey: mentorDiscoveryQueryKeys.recommendationLists() }),
                ])
              : undefined,
          ])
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
