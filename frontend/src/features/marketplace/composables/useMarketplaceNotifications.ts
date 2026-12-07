import { useMutation, useQuery, useQueryClient } from "@tanstack/vue-query";

import { marketplaceNotificationApi } from "../api/marketplaceNotificationApi";

export const marketplaceNotificationKeys = {
  all: ["marketplace", "notifications"] as const,

  list: () => [...marketplaceNotificationKeys.all, "list"] as const,

  unreadCount: () =>
    [...marketplaceNotificationKeys.all, "unread-count"] as const,
};

export function useMarketplaceNotifications() {
  return useQuery({
    queryKey: marketplaceNotificationKeys.list(),
    queryFn: () => marketplaceNotificationApi.getNotifications(),
    staleTime: 0,
  });
}

export function useMarketplaceUnreadCount() {
  return useQuery({
    queryKey: marketplaceNotificationKeys.unreadCount(),
    queryFn: () => marketplaceNotificationApi.getUnreadCount(),
    staleTime: 0,
  });
}

export function useMarkMarketplaceNotificationAsRead() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (notificationId: string) =>
      marketplaceNotificationApi.markAsRead(notificationId),

    onSuccess: async () => {
      await Promise.all([
        queryClient.invalidateQueries({
          queryKey: marketplaceNotificationKeys.list(),
        }),
        queryClient.invalidateQueries({
          queryKey: marketplaceNotificationKeys.unreadCount(),
        }),
      ]);
    },
  });
}

export function useMarkAllMarketplaceNotificationsAsRead() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: () => marketplaceNotificationApi.markAllAsRead(),

    onSuccess: async () => {
      await Promise.all([
        queryClient.invalidateQueries({
          queryKey: marketplaceNotificationKeys.list(),
        }),
        queryClient.invalidateQueries({
          queryKey: marketplaceNotificationKeys.unreadCount(),
        }),
      ]);
    },
  });
}
