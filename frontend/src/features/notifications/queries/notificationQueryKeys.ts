import type { NotificationFilter } from '../interfaces/notification.interface'

const notificationRootKey = ['notifications'] as const
const accountKey = (sessionVersion: number) => [...notificationRootKey, 'account', sessionVersion] as const

export const notificationQueryKeys = {
  all: notificationRootKey,
  account: accountKey,
  list: (sessionVersion: number, page: number, perPage: number, filter: NotificationFilter) =>
    [...accountKey(sessionVersion), 'list', page, perPage, filter] as const,
  unreadCount: (sessionVersion: number) =>
    [...accountKey(sessionVersion), 'unread-count'] as const,
}
