const notificationRootKey = ['notifications'] as const
const accountKey = (sessionVersion: number) => [...notificationRootKey, 'account', sessionVersion] as const

export const notificationQueryKeys = {
  all: notificationRootKey,
  account: accountKey,
  list: (sessionVersion: number, page: number, perPage: number) =>
    [...accountKey(sessionVersion), 'list', page, perPage] as const,
  unreadCount: (sessionVersion: number) =>
    [...accountKey(sessionVersion), 'unread-count'] as const,
}
