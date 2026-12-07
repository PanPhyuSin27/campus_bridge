import { useMutation, useQueryClient } from '@tanstack/vue-query'
import {
  markAllNotificationsAsRead,
  markNotificationAsRead,
} from '../api/notification.api'
import { notificationQueryKeys } from '../queries/notificationQueryKeys'

async function refreshNotificationQueries(
  queryClient: ReturnType<typeof useQueryClient>,
) {
  await Promise.all([
    queryClient.invalidateQueries({
      queryKey: notificationQueryKeys.lists(),
    }),
    queryClient.invalidateQueries({
      queryKey: notificationQueryKeys.unreadCount(),
    }),
  ])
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