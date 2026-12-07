import { useQuery } from '@tanstack/vue-query'
import { computed } from 'vue'
import { authSession } from '@/modules/auth/authToken'
import {
  fetchNotifications,
  fetchUnreadNotificationCount,
} from '../api/notification.api'
import { notificationQueryKeys } from './notificationQueryKeys'

export function useNotifications(perPage = 10) {
  return useQuery({
    queryKey: computed(() => [...notificationQueryKeys.list(perPage), authSession.value.version]),
    enabled: computed(() => authSession.value.authenticated),
    queryFn: () => fetchNotifications(perPage),
    refetchInterval: 30_000,
    refetchIntervalInBackground: false,
  })
}

export function useUnreadNotificationCount() {
  return useQuery({
    queryKey: computed(() => [...notificationQueryKeys.unreadCount(), authSession.value.version]),
    enabled: computed(() => authSession.value.authenticated),
    queryFn: fetchUnreadNotificationCount,
    refetchInterval: 30_000,
    refetchIntervalInBackground: false,
  })
}
