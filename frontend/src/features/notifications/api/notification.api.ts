import { http } from '@/services/http'
import type { NotificationFilter, NotificationsPage } from '../interfaces/notification.interface'

interface MarkAllReadResponse {
  message: string
  updated_count: number
}

export async function fetchNotifications(
  page: number,
  perPage: number,
  filter: NotificationFilter,
  signal?: AbortSignal,
): Promise<NotificationsPage> {
  const response = await http.get<NotificationsPage>('/notifications', {
    params: { page, per_page: perPage, filter: filter === 'unread' ? filter : undefined },
    signal,
  })

  return response.data
}

export async function fetchUnreadNotificationCount(signal?: AbortSignal): Promise<number> {
  const response = await http.get<{ data: { unread_count: number } }>(
    '/notifications/unread-count',
    { signal, timeout: 10_000 },
  )

  return response.data.data.unread_count
}

export async function markNotificationAsRead(
  notificationId: string,
): Promise<void> {
  await http.patch(
    `/notifications/${encodeURIComponent(notificationId)}/read`,
  )
}

export async function markAllNotificationsAsRead(): Promise<MarkAllReadResponse> {
  const response = await http.patch<MarkAllReadResponse>(
    '/notifications/read-all',
  )

  return response.data
}
