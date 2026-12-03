import { useQuery } from '@tanstack/vue-query'
import {
  fetchNotifications,
  fetchUnreadNotificationCount,
} from '../api/notification.api'
import { notificationQueryKeys } from './notificationQueryKeys'

export function useNotifications(perPage = 10) {
  return useQuery({
    queryKey: notificationQueryKeys.list(perPage),
    queryFn: () => fetchNotifications(perPage),
    refetchInterval: 30_000,
    refetchIntervalInBackground: false,
  })
}

export function useUnreadNotificationCount() {
  return useQuery({
    queryKey: notificationQueryKeys.unreadCount(),
    queryFn: fetchUnreadNotificationCount,
    refetchInterval: 30_000,
    refetchIntervalInBackground: false,
  })
}