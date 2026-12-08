import { useQuery } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { authSession } from '@/modules/auth/authToken'
import {
  fetchNotifications,
  fetchUnreadNotificationCount,
} from '../api/notification.api'
import { notificationQueryKeys } from './notificationQueryKeys'

type NotificationQueryOptions = { staleTime: number }

export function useNotifications(
  perPage = 10,
  page: MaybeRefOrGetter<number> = 1,
  options?: NotificationQueryOptions,
) {
  const sessionVersion = authSession.value.version

  return useQuery({
    queryKey: computed(() => notificationQueryKeys.list(sessionVersion, toValue(page), perPage)),
    enabled: computed(() => authSession.value.authenticated && authSession.value.version === sessionVersion),
    queryFn: ({ queryKey: [, , , , pageNumber, pageSize], signal }) =>
      fetchNotifications(pageNumber, pageSize, signal),
    refetchInterval: 30_000,
    refetchIntervalInBackground: false,
    ...options,
  })
}

export function useUnreadNotificationCount(options?: NotificationQueryOptions) {
  const sessionVersion = authSession.value.version

  return useQuery({
    queryKey: notificationQueryKeys.unreadCount(sessionVersion),
    enabled: computed(() => authSession.value.authenticated && authSession.value.version === sessionVersion),
    queryFn: ({ signal }) => fetchUnreadNotificationCount(signal),
    refetchInterval: 30_000,
    refetchIntervalInBackground: false,
    ...options,
  })
}
