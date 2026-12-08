<script setup lang="ts">
import { computed, watch } from 'vue'
import { authSession } from '@/modules/auth/authToken'
import { Bell, Inbox } from '@lucide/vue'
import { useRoute, useRouter } from 'vue-router'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import PageHero from '@/components/layout/PageHero.vue'
import type { NotificationItem } from '../interfaces/notification.interface'
import { useNotifications, useUnreadNotificationCount } from '../queries/useNotifications'
import {
  useMarkAllNotificationsAsRead,
  useMarkNotificationAsRead,
} from '../mutations/useNotificationActions'

const router = useRouter()
const route = useRoute()
const selectedFilter = computed<'all' | 'unread'>({
  get: () => route.query.filter === 'unread' ? 'unread' : 'all',
  set: (filter) => {
    const query = { ...route.query }
    if (filter === 'unread') query.filter = 'unread'
    else delete query.filter
    void router.replace({ query })
  },
})
const notificationsQuery = useNotifications(50)
const unreadCountQuery = useUnreadNotificationCount()
const markReadMutation = useMarkNotificationAsRead()
const markAllReadMutation = useMarkAllNotificationsAsRead()
watch(authSession, () => {
  selectedFilter.value = 'all'
  markReadMutation.reset()
  markAllReadMutation.reset()
}, { flush: 'sync' })

const notifications = computed(() => notificationsQuery.data.value?.data ?? [])
const unreadCount = computed(() => unreadCountQuery.data.value ?? 0)
const totalCount = computed(() => notificationsQuery.data.value?.meta.total ?? 0)
const isMarkingAll = computed(() => markAllReadMutation.isPending.value)
const hasMorePages = computed(
  () => (notificationsQuery.data.value?.meta.last_page ?? 1) > 1,
)
const visibleNotifications = computed(() =>
  selectedFilter.value === 'unread'
    ? notifications.value.filter((notification) => !notification.read_at)
    : notifications.value,
)
const isLoading = computed(() => notificationsQuery.isPending.value)
const hasError = computed(
  () => notificationsQuery.isError.value || unreadCountQuery.isError.value,
)

function formatDate(value: string | null): string {
  if (!value) return 'Date unavailable'

  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return 'Date unavailable'

  return new Intl.DateTimeFormat(undefined, {
    timeZone: 'Asia/Yangon',
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(date)
}

function notificationActionUrl(notification: NotificationItem): string | undefined {
  if (
    notification.data.event === 'peer_learning.mentor_request_received'
    && notification.data.peer_learning_match_id
  ) {
    return `/peer-learning/mentor?section=incoming&request=${notification.data.peer_learning_match_id}`
  }

  return notification.data.action_url
}

async function openNotification(notification: NotificationItem): Promise<void> {
  const session = authSession.value.version
  if (!notification.read_at) {
    try {
      await markReadMutation.mutateAsync(notification.id)
    } catch {
      return
    }
  }

  if (session !== authSession.value.version) return
  const actionUrl = notificationActionUrl(notification)
  if (actionUrl?.startsWith('/') && !actionUrl.startsWith('//')) {
    await router.push(actionUrl)
  }
}

async function markAllAsRead(): Promise<void> {
  try {
    await markAllReadMutation.mutateAsync()
  } catch {
    // Keep the list available so the user can retry.
  }
}
</script>

<template>
  <section class="notifications-page" aria-labelledby="notifications-title">
    <PageHero
      title="Notifications"
      title-id="notifications-title"
      description="Stay up to date with requests and activity across CampusBridge."
      :icon="Bell"
    />

    <BaseCard as="section" padded class="notifications-panel" aria-label="Your notifications">
      <header class="notifications-toolbar">
        <div class="notifications-summary">
          <div>
            <h2>Recent activity</h2>
            <p>
              {{ unreadCount }} unread
              <span aria-hidden="true">·</span>
              {{ totalCount }} total
            </p>
          </div>
        </div>

        <div class="toolbar-actions">
          <div class="filter-tabs" role="group" aria-label="Filter notifications">
            <button
              type="button"
              :class="{ active: selectedFilter === 'all' }"
              @click="selectedFilter = 'all'"
            >
              All
            </button>
            <button
              type="button"
              :class="{ active: selectedFilter === 'unread' }"
              @click="selectedFilter = 'unread'"
            >
              Unread
            </button>
          </div>

          <BaseButton
            variant="outline"
            size="sm"
            :disabled="unreadCount === 0 || isMarkingAll"
            @click="markAllAsRead"
          >
            Mark all as read
          </BaseButton>
        </div>
      </header>

      <div v-if="isLoading" class="state-message" role="status">
        Loading notifications…
      </div>

      <div v-else-if="hasError" class="state-message state-message--error" role="alert">
        <p>Notifications could not be loaded.</p>
        <BaseButton variant="outline" size="sm" @click="notificationsQuery.refetch()">
          Try again
        </BaseButton>
      </div>

      <BaseEmptyState
        v-else-if="visibleNotifications.length === 0"
        :title="selectedFilter === 'unread' ? 'No unread notifications' : 'No notifications yet'"
        :description="selectedFilter === 'unread'
          ? 'You have read all your recent notifications.'
          : 'New peer-learning activity will appear here.'"
      >
        <template #icon><Inbox :size="38" /></template>
      </BaseEmptyState>

      <ul v-else class="notification-list">
        <li v-for="notification in visibleNotifications" :key="notification.id">
          <button
            type="button"
            class="notification-row"
            :class="{ 'notification-row--unread': !notification.read_at }"
            @click="openNotification(notification)"
          >
            <span class="notification-icon" aria-hidden="true">
              <Bell :size="18" />
            </span>

            <span class="notification-content">
              <span class="notification-title">
                {{ notification.data.title || 'CampusBridge update' }}
              </span>
              <span class="notification-message">
                {{ notification.data.message || 'You have a new notification.' }}
              </span>
              <time v-if="notification.created_at" :datetime="notification.created_at">
                {{ formatDate(notification.created_at) }}
              </time>
            </span>

            <span v-if="!notification.read_at" class="unread-indicator">
              Unread
            </span>
          </button>
        </li>
      </ul>

      <p v-if="hasMorePages" class="list-note">
        Showing the 50 most recent notifications.
      </p>
    </BaseCard>
  </section>
</template>

<style scoped>
.notifications-page {
  display: grid;
  gap: 17px;
  color: var(--text);
}

.notifications-panel {
  display: grid;
  gap: 16px;
}

.notifications-toolbar,
.notifications-summary,
.toolbar-actions {
  display: flex;
  align-items: center;
}

.notifications-toolbar {
  justify-content: space-between;
  gap: 16px;
  padding-bottom: 15px;
  border-bottom: 1px solid #eeeaf6;
}

.notifications-summary {
  min-width: 0;
  gap: 12px;
}

.summary-icon,
.notification-icon {
  display: grid;
  flex: none;
  place-items: center;
  border-radius: 11px;
  background: #f2edff;
  color: #7137e6;
}

.summary-icon {
  width: 42px;
  height: 42px;
}

.notifications-summary h2 {
  margin: 0;
  color: #202344;
  font-size: 17px;
}

.notifications-summary p {
  display: flex;
  gap: 7px;
  margin: 4px 0 0;
  color: #77758f;
  font-size: 12px;
}

.toolbar-actions {
  flex: none;
  gap: 10px;
}

.filter-tabs {
  display: flex;
  gap: 3px;
  padding: 3px;
  border: 1px solid #e7e1f3;
  border-radius: 10px;
  background: #faf9fd;
}

.filter-tabs button {
  min-height: 30px;
  padding: 0 11px;
  border: 0;
  border-radius: 7px;
  background: transparent;
  color: #716d85;
  font: inherit;
  font-size: 12px;
  font-weight: 650;
  cursor: pointer;
}

.filter-tabs button.active {
  background: #eee7ff;
  color: #6427d4;
}

.notification-list {
  display: grid;
  gap: 9px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.notification-row {
  display: flex;
  width: 100%;
  align-items: flex-start;
  gap: 13px;
  padding: 14px;
  border: 1px solid #eeebf5;
  border-radius: 12px;
  background: #fff;
  color: inherit;
  text-align: left;
  cursor: pointer;
  transition: border-color 0.15s ease, background 0.15s ease;
}

.notification-row:hover,
.notification-row--unread {
  border-color: #dcd0fb;
  background: #fbf9ff;
}

.notification-row:focus-visible {
  outline: 2px solid #6c2dea;
  outline-offset: 2px;
}

.notification-icon {
  width: 36px;
  height: 36px;
}

.notification-content {
  display: grid;
  min-width: 0;
  flex: 1;
  gap: 5px;
}

.notification-title {
  color: #202344;
  font-size: 14px;
  font-weight: 750;
}

.notification-message {
  color: #68657d;
  font-size: 13px;
  line-height: 1.5;
  overflow-wrap: anywhere;
}

.notification-content time {
  margin-top: 2px;
  color: #89859b;
  font-size: 11px;
}

.unread-indicator {
  flex: none;
  padding: 4px 8px;
  border-radius: 20px;
  background: #f0eaff;
  color: #6330cd;
  font-size: 10px;
  font-weight: 750;
}

.state-message {
  display: flex;
  min-height: 110px;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 10px;
  color: #77758f;
  font-size: 13px;
  text-align: center;
}

.state-message p {
  margin: 0;
}

.state-message--error {
  color: #c92f49;
}

.list-note {
  margin: 0;
  color: #89859b;
  font-size: 12px;
  text-align: center;
}

@media (max-width: 680px) {
  .notifications-toolbar {
    align-items: flex-start;
    flex-direction: column;
  }

  .toolbar-actions {
    width: 100%;
    flex-wrap: wrap;
    justify-content: space-between;
  }

  .notification-row {
    gap: 9px;
    padding: 11px;
  }

  .notification-icon {
    width: 32px;
    height: 32px;
  }

  .unread-indicator {
    padding: 3px 6px;
  }
}
</style>
