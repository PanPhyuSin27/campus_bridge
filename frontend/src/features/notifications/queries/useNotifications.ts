import { useQuery } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { authSession } from '@/modules/auth/authToken'
import { ITEMS_PER_PAGE } from '@/constants/pagination'
import {
  fetchNotifications,
  fetchUnreadNotificationCount,
} from '../api/notification.api'
import type { NotificationFilter } from '../interfaces/notification.interface'
import { notificationQueryKeys } from './notificationQueryKeys'

type NotificationQueryOptions = { staleTime?: number }

export function useNotifications(
  perPage = ITEMS_PER_PAGE,
  page: MaybeRefOrGetter<number> = 1,
  { filter = 'all', ...options }: NotificationQueryOptions & {
    filter?: MaybeRefOrGetter<NotificationFilter>
  } = {},
) {
  const sessionVersion = authSession.value.version

  return useQuery({
    queryKey: computed(() => notificationQueryKeys.list(sessionVersion, toValue(page), perPage, toValue(filter))),
    enabled: computed(() => authSession.value.authenticated && authSession.value.version === sessionVersion),
    queryFn: ({ queryKey: [, , , , pageNumber, pageSize, selectedFilter], signal }) =>
      fetchNotifications(pageNumber, pageSize, selectedFilter, signal),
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
