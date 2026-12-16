
<script setup lang="ts">
import BasePagination from '@/components/ui/BasePagination.vue'
import { ITEMS_PER_PAGE } from '@/constants/pagination'
import { computed, ref, watch } from 'vue'
import {
  useNotifications,
  useUnreadNotificationCount,
} from '@/features/notifications/queries/useNotifications'
import {
  useMarkAllNotificationsAsRead,
  useOpenNotification,
} from '@/features/notifications/mutations/useNotificationActions'

const page = ref(1)
const notificationsQuery = useNotifications(ITEMS_PER_PAGE, page, { staleTime: 0 })
const unreadCountQuery = useUnreadNotificationCount({ staleTime: 0 })
const markAllMutation = useMarkAllNotificationsAsRead()
const openNotification = useOpenNotification()
const notifications = computed(() => notificationsQuery.data.value?.data ?? [])
const lastPage = computed(() => notificationsQuery.data.value?.meta.last_page)
const total = computed(() => notificationsQuery.data.value?.meta.total)
const perPage = computed(() => notificationsQuery.data.value?.meta.per_page ?? ITEMS_PER_PAGE)
const unreadCount = computed(() => unreadCountQuery.data.value)

watch(lastPage, (last) => {
  if (last !== undefined && page.value > last) page.value = Math.max(last, 1)
})

function formatDate(date: string | null): string {
  if (!date) return ''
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
          View notifications across your account, including Marketplace activity.
        </p>
      </div>

      <button
        v-if="unreadCount !== undefined && unreadCount > 0"
        type="button"
        class="mark-all-button"
        :disabled="markAllMutation.isPending.value"
        @click="markAllMutation.mutate()"
      >
        {{
          markAllMutation.isPending.value
            ? 'Updating...'
            : 'Mark all account notifications as read'
        }}
      </button>
    </header>

    <section class="notification-card">
      <div class="notification-summary">
        <span>Account notifications</span>
        <span v-if="unreadCount !== undefined" class="unread-count">
          {{ unreadCount }} unread across your account
        </span>
        <button
          v-else-if="unreadCountQuery.isError.value"
          type="button"
          class="retry-button"
          @click="unreadCountQuery.refetch()"
        >
          Retry unread count
        </button>
      </div>

      <p v-if="markAllMutation.isError.value" class="state-message error-message" role="alert">
        Could not mark notifications as read. Please try again.
      </p>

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
        <p>New account notifications will appear here.</p>
      </div>

      <div v-else class="notification-list">
        <button
          v-for="notification in notifications"
          :key="notification.id"
          type="button"
          class="notification-item"
          :class="{ unread: !notification.read_at }"
          @click="openNotification(notification)"
        >
          <span class="notification-icon">
            🔔
          </span>

          <span class="notification-content">
            <strong>
              {{ notification.data.title || 'Notification' }}
            </strong>

            <span class="notification-message">
              {{
                notification.data.message ||
                'You have a new notification.'
              }}
            </span>

            <span class="notification-date">
              {{ formatDate(notification.created_at) }}
            </span>

            <span v-if="notification.data.action_label && notification.data.action_url">
              {{ notification.data.action_label }}
            </span>
          </span>

          <span
            v-if="!notification.read_at"
            class="unread-dot"
            aria-label="Unread"
          />
        </button>
      </div>
      <BasePagination
        v-if="page > 1 || (lastPage ?? 1) > 1"
        class="pagination"
        label="Notification pages"
        :current-page="page"
        :last-page="lastPage"
        :total="total"
        :per-page="perPage"
        item-label="notifications"
        :busy="notificationsQuery.isPending.value"
        @page="page = $event"
      />
    </section>
  </div>
</template>

<style scoped>
.pagination {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 12px;
  padding: 16px;
}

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
.pagination :deep(.retry-button),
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

.pagination :deep(.retry-button),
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
