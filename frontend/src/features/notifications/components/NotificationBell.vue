<script setup lang="ts">
import { computed, onBeforeUnmount, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQueryClient } from '@tanstack/vue-query'
import { Bell } from '@lucide/vue'
import { useToast } from '@/composables/useToast'
import { useUnreadNotificationCount } from '../queries/useNotifications'
import { notificationQueryKeys } from '../queries/notificationQueryKeys'
import {
  connectNotificationSocket,
  disconnectNotificationSocket,
} from '../realtime/notificationSocket'

const props = defineProps<{
  userId?: number | null
}>()

const route = useRoute()
const router = useRouter()
const queryClient = useQueryClient()
const toast = useToast()
const unreadCountQuery = useUnreadNotificationCount()

const unreadCount = computed(() => unreadCountQuery.data.value ?? 0)
const badgeText = computed(() =>
  unreadCount.value > 99 ? '99+' : String(unreadCount.value),
)
const isNotificationsPage = computed(() =>
  route.name === 'notifications' || route.name === 'admin-notifications',
)
const accessibleLabel = computed(() =>
  unreadCount.value > 0
    ? `Notifications, ${unreadCount.value} unread`
    : 'Notifications',
)

function getIncomingNotificationMessage(payload: unknown): string {
  if (!payload || typeof payload !== 'object') return 'You have a new notification.'

  const notification = payload as Record<string, unknown>
  const data = notification.data && typeof notification.data === 'object'
    ? notification.data as Record<string, unknown>
    : notification

  if (typeof data.message === 'string' && data.message.trim()) return data.message
  if (typeof data.title === 'string' && data.title.trim()) return data.title

  const marketplaceMessages: Record<string, string> = {
    offer_created: 'Someone sent you an item offer.',
    request_created: 'Someone requested one of your marketplace items.',
    listing_changed: 'A marketplace listing in your transaction was updated.',
    buyer_confirmed: 'The buyer confirmed the marketplace arrangement.',
    scheduled: 'A marketplace meeting was scheduled.',
    completed: 'A marketplace transaction was marked complete.',
    schedule_released: 'A marketplace reservation was released.',
    cancelled: 'A marketplace transaction was cancelled.',
    rejected: 'A marketplace request was declined.',
  }

  const event = typeof data.event === 'string' ? data.event : ''
  if (notification.type === 'marketplace_transaction' || event.startsWith('marketplace_transaction')) {
    const marketplaceEvent = event.replace(/^marketplace_transaction[.:]?/, '')

    return marketplaceMessages[marketplaceEvent] ?? 'You have a new marketplace update.'
  }

  return 'You have a new notification.'
}

watch(
  () => props.userId,
  (userId) => {
    disconnectNotificationSocket()

    if (userId === undefined || userId === null) return

    connectNotificationSocket(userId, (payload) => {
      toast.info(getIncomingNotificationMessage(payload), { duration: 5000 })

      void Promise.all([
        queryClient.invalidateQueries({
          queryKey: notificationQueryKeys.lists(),
        }),
        queryClient.invalidateQueries({
          queryKey: notificationQueryKeys.unreadCount(),
        }),
      ])
    })
  },
  { immediate: true },
)

onBeforeUnmount(disconnectNotificationSocket)

function openNotifications(): void {
  const routeName = route.path.startsWith('/admin')
    ? 'admin-notifications'
    : 'notifications'

  void router.push({ name: routeName })
}
</script>

<template>
  <button
    class="notification-bell"
    :class="{ 'notification-bell--active': isNotificationsPage }"
    type="button"
    title="Notifications"
    :aria-label="accessibleLabel"
    :aria-current="isNotificationsPage ? 'page' : undefined"
    @click="openNotifications"
  >
    <Bell :size="20" :stroke-width="1.9" aria-hidden="true" />
    <span v-if="unreadCount > 0" class="unread-badge">
      {{ badgeText }}
    </span>
  </button>
</template>

<style scoped>
.notification-bell {
  position: relative;
  display: grid;
  flex: none;
  place-items: center;
  width: 42px;
  height: 42px;
  padding: 0;
  border: 1px solid #e8e2f2;
  border-radius: 13px;
  background: #fff;
  color: #544878;
  cursor: pointer;
  transition:
    background-color 0.16s ease,
    border-color 0.16s ease,
    box-shadow 0.16s ease,
    color 0.16s ease,
    transform 0.16s ease;
}

.notification-bell:hover {
  transform: translateY(-1px);
  border-color: #cdbaf5;
  background: #f8f5ff;
  color: #6735c5;
  box-shadow: 0 4px 12px rgb(75 48 128 / 10%);
}

.notification-bell--active {
  border-color: #d9cdf7;
  background: #f2edff;
  color: #6735c5;
}

.notification-bell:focus-visible {
  outline: 3px solid rgb(108 45 234 / 28%);
  outline-offset: 2px;
}

.unread-badge {
  position: absolute;
  top: -6px;
  right: -7px;
  display: grid;
  min-width: 20px;
  height: 20px;
  place-items: center;
  padding: 0 5px;
  border: 2px solid #fff;
  border-radius: 999px;
  background: #7137e6;
  color: #fff;
  font-size: 10px;
  font-weight: 750;
  line-height: 1;
  text-align: center;
  box-shadow: 0 1px 4px rgb(40 20 85 / 18%);
}

@media (prefers-reduced-motion: reduce) {
  .notification-bell {
    transition: none;
  }
}
</style>
