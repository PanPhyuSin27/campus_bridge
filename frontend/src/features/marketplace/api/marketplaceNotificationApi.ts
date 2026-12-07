import { http } from "../../../services/http";

export interface MarketplaceNotification {
  id: string;
  type: string;
  data: {
    title?: string;
    message?: string;
    [key: string]: unknown;
  };
  read_at: string | null;
  created_at: string;
}

export interface MarketplaceNotificationsResponse {
  data: MarketplaceNotification[];
  links?: Record<string, unknown>;
  meta?: Record<string, unknown>;
}

export interface MarketplaceUnreadCountResponse {
  data: {
    unread_count: number;
  };
}

export const marketplaceNotificationApi = {
  async getNotifications(): Promise<MarketplaceNotificationsResponse> {
    const response =
      await http.get<MarketplaceNotificationsResponse>("/notifications");

    return response.data;
  },

  async getUnreadCount(): Promise<MarketplaceUnreadCountResponse> {
    const response =
      await http.get<MarketplaceUnreadCountResponse>(
        "/notifications/unread-count",
      );

    return response.data;
  },

  async markAsRead(notificationId: string): Promise<void> {
    await http.patch(`/notifications/${notificationId}/read`);
  },

  async markAllAsRead(): Promise<void> {
    await http.patch("/notifications/read-all");
  },
};