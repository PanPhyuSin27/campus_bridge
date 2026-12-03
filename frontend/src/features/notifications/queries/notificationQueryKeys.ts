const notificationRootKey = ['notifications'] as const

export const notificationQueryKeys = {
  all: notificationRootKey,
  lists: () => [...notificationRootKey, 'list'] as const,
  list: (perPage: number) =>
    [...notificationRootKey, 'list', perPage] as const,
  unreadCount: () => [...notificationRootKey, 'unread-count'] as const,
}