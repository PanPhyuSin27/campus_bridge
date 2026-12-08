import { http } from '@/services/http'
import type { NotificationsPage } from '../interfaces/notification.interface'

interface UnreadCountResponse {
  data: {
    unread_count: number
  }
}

interface MarkAllReadResponse {
  message: string
  updated_count: number
}

export async function fetchNotifications(
  page: number,
  perPage: number,
  signal?: AbortSignal,
): Promise<NotificationsPage> {
  const response = await http.get<NotificationsPage>('/notifications', {
    params: { page, per_page: perPage },
    signal,
  })

  return response.data
}

export async function fetchUnreadNotificationCount(signal?: AbortSignal): Promise<number> {
  const response = await http.get<UnreadCountResponse>(
    '/notifications/unread-count',
    { signal },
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
