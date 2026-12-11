import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { useRouter } from 'vue-router'
import { authSession, isAuthSessionCurrent } from '@/modules/auth/authToken'
import {
  markAllNotificationsAsRead,
  markNotificationAsRead,
} from '../api/notification.api'
import { notificationQueryKeys } from '../queries/notificationQueryKeys'
import type { NotificationItem } from '../interfaces/notification.interface'

async function refreshNotificationQueries(
  queryClient: ReturnType<typeof useQueryClient>,
) {
  await queryClient.invalidateQueries({ queryKey: notificationQueryKeys.all })
}

export function useMarkNotificationAsRead() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (notificationId: string) =>
      markNotificationAsRead(notificationId),
    onSuccess: () => refreshNotificationQueries(queryClient),
  })
}

export function useMarkAllNotificationsAsRead() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: markAllNotificationsAsRead,
    onSuccess: () => refreshNotificationQueries(queryClient),
  })
}

export function useOpenNotification() {
  const router = useRouter()
  const markRead = useMarkNotificationAsRead()
  const session = authSession.value.version

  return async (notification: NotificationItem): Promise<void> => {
    if (!authSession.value.authenticated || !isAuthSessionCurrent(session)) return

    if (!notification.read_at) {
      try {
        await markRead.mutateAsync(notification.id)
      } catch {
        return
      }
    }

    if (!isAuthSessionCurrent(session)) return
    const { action_url: actionUrl, event, peer_learning_match_id: matchId } = notification.data
    const path = actionUrl ?? (event === 'peer_learning.mentor_request_received' && matchId
      ? `/peer-learning/mentor?section=incoming&request=${matchId}`
      : undefined)
    if (typeof path !== 'string' || !path.startsWith('/') || path.startsWith('//')) return

    const destination = new URL(path, window.location.origin)
    if (destination.origin !== window.location.origin) return
    const target = destination.pathname + destination.search + destination.hash
    if (!router.resolve(target).matched.some((record) => record.meta.requiresAuth)) return

    await router.push(target)
  }
}
