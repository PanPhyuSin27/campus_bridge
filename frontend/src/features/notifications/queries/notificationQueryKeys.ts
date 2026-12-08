const notificationRootKey = ['notifications'] as const

export const notificationQueryKeys = {
  all: notificationRootKey,
  list: (sessionVersion: number, page: number, perPage: number) =>
    [...notificationRootKey, 'account', sessionVersion, 'list', page, perPage] as const,
  unreadCount: (sessionVersion: number) =>
    [...notificationRootKey, 'account', sessionVersion, 'unread-count'] as const,
}
