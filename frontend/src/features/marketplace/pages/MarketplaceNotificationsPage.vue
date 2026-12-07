
<script setup lang="ts">
import { computed } from 'vue'
import {
  useMarketplaceNotifications,
  useMarkMarketplaceNotificationAsRead,
  useMarkAllMarketplaceNotificationsAsRead,
} from '../composables/useMarketplaceNotifications'

const notificationsQuery = useMarketplaceNotifications()

const markReadMutation = useMarkMarketplaceNotificationAsRead()
const markAllMutation = useMarkAllMarketplaceNotificationsAsRead()

const notifications = computed(
  () => notificationsQuery.data.value?.data ?? [],
)

const unreadCount = computed(
  () => notifications.value.filter((item) => !item.read_at).length,
)

function handleNotificationClick(notificationId: string) {
  const notification = notifications.value.find(
    (item) => item.id === notificationId,
  )

  if (!notification || notification.read_at) {
    return
  }

  markReadMutation.mutate(notificationId)
}

function handleMarkAllAsRead() {
  if (unreadCount.value === 0 || markAllMutation.isPending.value) {
    return
  }

  markAllMutation.mutate()
}

function formatDate(date: string): string {
  const parsedDate = new Date(date)

  if (Number.isNaN(parsedDate.getTime())) {
    return ''
  }

  return parsedDate.toLocaleString()
}
</script>

<template>
  <div class="notifications-page">
    <header class="page-header">
      <div>
        <p class="eyebrow">MARKETPLACE</p>
        <h1>Notifications</h1>
        <p class="page-description">
          Stay updated with your marketplace activities.
        </p>
      </div>

      <button
        v-if="unreadCount > 0"
        type="button"
        class="mark-all-button"
        :disabled="markAllMutation.isPending.value"
        @click="handleMarkAllAsRead"
      >
        {{
          markAllMutation.isPending.value
            ? 'Updating...'
            : 'Mark all as read'
        }}
      </button>
    </header>

    <section class="notification-card">
      <div class="notification-summary">
        <span>All notifications</span>
        <span class="unread-count">
          {{ unreadCount }} unread
        </span>
      </div>

      <div
        v-if="notificationsQuery.isLoading.value"
        class="state-message"
      >
        Loading notifications...
      </div>

      <div
        v-else-if="notificationsQuery.isError.value"
        class="state-message error-message"
      >
        Could not load notifications. Please try again.
        <button
          type="button"
          class="retry-button"
          @click="notificationsQuery.refetch()"
        >
          Retry
        </button>
      </div>

      <div
        v-else-if="notifications.length === 0"
        class="state-message"
      >
        <span class="empty-icon">🔔</span>
        <h3>No notifications yet</h3>
        <p>New marketplace notifications will appear here.</p>
      </div>

      <div v-else class="notification-list">
        <button
          v-for="notification in notifications"
          :key="notification.id"
          type="button"
          class="notification-item"
          :class="{ unread: !notification.read_at }"
          @click="handleNotificationClick(notification.id)"
        >
          <span class="notification-icon">
            🔔
          </span>

          <span class="notification-content">
            <strong>
              {{ notification.data.title || 'Marketplace notification' }}
            </strong>

            <span class="notification-message">
              {{
                notification.data.message ||
                'You have a new marketplace notification.'
              }}
            </span>

            <span class="notification-date">
              {{ formatDate(notification.created_at) }}
            </span>
          </span>

          <span
            v-if="!notification.read_at"
            class="unread-dot"
            aria-label="Unread"
          />
        </button>
      </div>
    </section>
  </div>
</template>

<style scoped>
.notifications-page {
  width: 100%;
  max-width: 1100px;
  margin: 0 auto;
  padding: 28px;
  color: #101132;
}

.page-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 20px;
  margin-bottom: 28px;
}

.eyebrow {
  margin: 0 0 8px;
  color: #8233f4;
  font-size: 11px;
  font-weight: 800;
  letter-spacing: 0.14em;
}

.page-header h1 {
  margin: 0;
  font-size: 28px;
  font-weight: 800;
}

.page-description {
  margin: 8px 0 0;
  color: #77778d;
  font-size: 14px;
}

.mark-all-button,
.retry-button {
  padding: 10px 16px;
  border: 0;
  border-radius: 9px;
  background: #8233f4;
  color: #fff;
  font-weight: 600;
  cursor: pointer;
}

.mark-all-button:disabled {
  opacity: 0.6;
  cursor: wait;
}

.notification-card {
  overflow: hidden;
  border: 1px solid #e9e8f2;
  border-radius: 14px;
  background: #fff;
}

.notification-summary {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 18px 22px;
  border-bottom: 1px solid #eeeef4;
  font-size: 14px;
  font-weight: 700;
}

.unread-count {
  color: #8233f4;
  font-size: 12px;
}

.notification-list {
  display: flex;
  flex-direction: column;
}

.notification-item {
  display: flex;
  align-items: flex-start;
  gap: 15px;
  width: 100%;
  padding: 20px 22px;
  border: 0;
  border-bottom: 1px solid #f0eff5;
  background: #fff;
  color: inherit;
  text-align: left;
  cursor: pointer;
}

.notification-item:last-child {
  border-bottom: 0;
}

.notification-item:hover {
  background: #faf9ff;
}

.notification-item.unread {
  background: #f8f5ff;
}

.notification-icon {
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  width: 42px;
  height: 42px;
  border-radius: 12px;
  background: #eee6ff;
  font-size: 18px;
}

.notification-content {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: 6px;
  min-width: 0;
}

.notification-content strong {
  font-size: 14px;
}

.notification-message {
  color: #77778d;
  font-size: 13px;
  line-height: 1.5;
}

.notification-date {
  color: #9999aa;
  font-size: 11px;
}

.unread-dot {
  flex-shrink: 0;
  width: 9px;
  height: 9px;
  margin-top: 6px;
  border-radius: 50%;
  background: #8233f4;
}

.state-message {
  padding: 55px 20px;
  color: #77778d;
  text-align: center;
  font-size: 14px;
}

.empty-icon {
  display: block;
  margin-bottom: 12px;
  font-size: 32px;
}

.state-message h3 {
  margin: 0 0 8px;
  color: #101132;
}

.state-message p {
  margin: 0;
}

.error-message {
  color: #b42318;
}

.retry-button {
  display: block;
  margin: 15px auto 0;
}

@media (max-width: 600px) {
  .notifications-page {
    padding: 18px 14px;
  }

  .page-header {
    align-items: flex-start;
    flex-direction: column;
  }

  .page-header h1 {
    font-size: 24px;
  }

  .notification-item {
    padding: 16px;
  }
}
</style>
