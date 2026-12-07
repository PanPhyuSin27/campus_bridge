<script setup lang="ts">
<<<<<<< HEAD
import { computed, onMounted, ref, watch } from 'vue'
import { Bell, GraduationCap, Menu, X } from '@lucide/vue'
import BaseButton from '../ui/BaseButton.vue'
import ProfileDropdown from './ProfileDropdown.vue'
import { authApi, type AuthUser } from '@/modules/auth/api/authApi'
import {
  useMarketplaceNotifications,
  useMarketplaceUnreadCount,
  useMarkMarketplaceNotificationAsRead,
} from '@/features/marketplace/composables/useMarketplaceNotifications'
import { useToast } from '@/composables/useToast'
=======
import { onMounted, ref } from 'vue'
import { GraduationCap, Menu } from '@lucide/vue'
import BaseButton from '../ui/BaseButton.vue'
import ProfileDropdown from './ProfileDropdown.vue'
import { authApi, type AuthUser } from '@/modules/auth/api/authApi'
import NotificationBell from '@/features/notifications/components/NotificationBell.vue'
>>>>>>> 4f56b9447a2054fa47cbe52f64f7544deb8a67da

withDefaults(
  defineProps<{
    sidebarOpen?: boolean
    pageTitle: string
  }>(),
  {
    sidebarOpen: false,
  },
)

defineEmits<{
  'toggle-sidebar': []
}>()

const navbarElement = ref<HTMLElement | null>(null)

function focusMenuButton() {
  navbarElement.value
    ?.querySelector<HTMLButtonElement>('.menu-button')
    ?.focus()
}

defineExpose({
  focusMenuButton,
})

const currentUser = ref<AuthUser | null>(null)
const notificationsOpen = ref(false)

const unreadCountQuery = useMarketplaceUnreadCount()
const notificationsQuery = useMarketplaceNotifications()

const toast = useToast()

const seenNotificationIds = new Set<string>()
let hasLoadedNotifications = false

watch(
  () => notificationsQuery.data.value?.data,
  (items) => {
    if (!items) return

    // The first response establishes the baseline.
    // Do not show toasts for notifications that already existed.
    if (!hasLoadedNotifications) {
      items.forEach((notification) => {
        seenNotificationIds.add(notification.id)
      })
      hasLoadedNotifications = true
      return
    }

    for (const notification of items) {
      if (seenNotificationIds.has(notification.id)) continue

      seenNotificationIds.add(notification.id)

      const title = notification.data.title || 'Marketplace notification'
      const message = notification.data.message || 'You have a new notification.'

      toast.info(`${title}: ${message}`, { duration: 5000 })
    }
  },
)

const markAsReadMutation = useMarkMarketplaceNotificationAsRead()

const unreadCount = computed(
  () => unreadCountQuery.data.value?.data.unread_count ?? 0,
)

const notifications = computed(
  () => notificationsQuery.data.value?.data ?? [],
)

function toggleNotifications() {
  notificationsOpen.value = !notificationsOpen.value

  if (notificationsOpen.value) {
    void notificationsQuery.refetch()
  }
}

async function handleNotificationClick(notificationId: string, readAt: string | null) {
  if (!readAt) {
    await markAsReadMutation.mutateAsync(notificationId)
  }
}

onMounted(async () => {
  try {
    currentUser.value = await authApi.me()
  } catch {
    currentUser.value = null
  }
})
</script>

<template>
  <header ref="navbarElement" class="topbar">
    <BaseButton
      class="menu-button"
      variant="ghost"
      size="sm"
      type="button"
      aria-label="Toggle navigation"
      aria-controls="sidebar"
      :aria-expanded="sidebarOpen"
      @click="$emit('toggle-sidebar')"
    >
      <Menu :size="18" aria-hidden="true" />
    </BaseButton>

    <div class="brand-lockup" aria-label="Current page">
      <GraduationCap :size="25" aria-hidden="true" />
      <span>{{ pageTitle }}</span>
    </div>

    <div class="userbar">
<<<<<<< HEAD
      <div class="notification-wrapper">
        <button
          class="bell"
          type="button"
          title="Open notifications"
          aria-label="Open notifications"
          :aria-expanded="notificationsOpen"
          @click="toggleNotifications"
        >
          <Bell :size="21" aria-hidden="true" />
          <span v-if="unreadCount > 0">{{ unreadCount }}</span>
        </button>

        <section
          v-if="notificationsOpen"
          class="notification-dropdown"
          aria-label="Notifications"
        >
          <div class="notification-header">
            <strong>Notifications</strong>

            <div class="notification-header-actions">
              <span v-if="unreadCount > 0">{{ unreadCount }} unread</span>

              <button
                class="notification-close"
                type="button"
                aria-label="Close notifications"
                title="Close notifications"
                @click="notificationsOpen = false"
              >
                <X :size="17" aria-hidden="true" />
              </button>
            </div>
          </div>

          <div v-if="notificationsQuery.isPending.value" class="notification-state">
            Loading notifications...
          </div>

          <div
            v-else-if="notificationsQuery.isError.value"
            class="notification-state"
          >
            Could not load notifications.
          </div>

          <div
            v-else-if="notifications.length === 0"
            class="notification-state"
          >
            No notifications yet.
          </div>

          <button
            v-for="notification in notifications"
            :key="notification.id"
            class="notification-item"
            :class="{ unread: !notification.read_at }"
            type="button"
            @click="handleNotificationClick(notification.id, notification.read_at)"
          >
            <strong>
              {{ notification.data.title || 'Marketplace notification' }}
            </strong>
            <span>
              {{ notification.data.message || 'You have a new notification.' }}
            </span>
            <small>{{ notification.created_at }}</small>
          </button>
        </section>
      </div>

=======
      <NotificationBell :user-id="currentUser?.id" />
>>>>>>> 4f56b9447a2054fa47cbe52f64f7544deb8a67da
      <ProfileDropdown
        :display-name="currentUser?.name"
        :avatar-url="currentUser?.avatar_url ?? ''"
        :role="currentUser?.role"
      />
    </div>
  </header>
</template>

<style scoped>
.topbar {
  position: sticky;
  z-index: 9;
  top: 0;
  display: flex;
  align-items: center;
  justify-content: flex-start;
  gap: 18px;
  height: var(--navbar-height);
  padding: var(--navbar-padding);
  border-bottom: 1px solid rgb(229 227 245 / 58%);
  background: rgb(247 247 253 / 86%);
  box-shadow: none;
  backdrop-filter: blur(14px);
}

.topbar .menu-button {
  display: none;
}

.brand-lockup {
  display: flex;
  align-items: center;
  gap: 9px;
  min-width: 0;
  margin-right: auto;
  color: #202344;
  font-size: 18px;
  font-weight: 850;
  letter-spacing: -.5px;
  white-space: nowrap;
}

.brand-lockup span {
  overflow: hidden;
  text-overflow: ellipsis;
}

.brand-lockup svg {
  flex: none;
  color: #914df5;
}

.userbar {
  display: flex;
  align-items: center;
  gap: 13px;
  margin-left: auto;
  white-space: nowrap;
}

<<<<<<< HEAD
.notification-wrapper {
  position: relative;
}

.bell {
  position: relative;
  display: grid;
  flex: none;
  place-items: center;
  width: 40px;
  height: 40px;
  padding: 7px 10px;
  border: 0;
  border-radius: var(--notification-radius);
  background: #f3efff;
  font-size: 21px;
  cursor: pointer;
}

.bell span {
  position: absolute;
  top: -5px;
  right: -4px;
  padding: 0 6px;
  border-radius: 10px;
  background: #ff405c;
  color: #fff;
  font-size: 10px;
}

.notification-dropdown {
  position: absolute;
  top: calc(100% + 10px);
  right: 0;
  z-index: 20;
  width: min(360px, calc(100vw - 24px));
  max-height: 420px;
  overflow-y: auto;
  border: 1px solid #e5e3f5;
  border-radius: 12px;
  background: #fff;
  box-shadow: 0 12px 32px rgb(16 17 50 / 14%);
  white-space: normal;
}

.notification-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 12px 14px 12px 16px;
  border-bottom: 1px solid #eeeaf8;
  color: #202344;
}

.notification-header strong {
  font-size: 14px;
  font-weight: 700;
}

.notification-header-actions {
  display: flex;
  align-items: center;
  gap: 10px;
}

.notification-header-actions span {
  color: #77758d;
  font-size: 12px;
}

.notification-close {
  display: grid;
  flex: none;
  place-items: center;
  width: 30px;
  height: 30px;
  padding: 0;
  border: 1px solid transparent;
  border-radius: 8px;
  background: transparent;
  color: #77758d;
  cursor: pointer;
  transition:
    background 0.2s ease,
    color 0.2s ease,
    border-color 0.2s ease;
}

.notification-close:hover {
  border-color: #e9e0ff;
  background: #f3efff;
  color: #7138e5;
}

.notification-close:focus-visible {
  outline: 2px solid #914df5;
  outline-offset: 2px;
}

.notification-state {
  padding: 20px 16px;
  color: #77758d;
  font-size: 13px;
  text-align: center;
}

.notification-item {
  display: flex;
  width: 100%;
  flex-direction: column;
  gap: 5px;
  padding: 13px 16px;
  border: 0;
  border-bottom: 1px solid #f0eef8;
  background: #fff;
  color: #202344;
  text-align: left;
  cursor: pointer;
}

.notification-item:hover {
  background: #f8f6ff;
}

.notification-item.unread {
  background: #f5f1ff;
}

.notification-item strong {
  font-size: 13px;
}

.notification-item span {
  color: #66647c;
  font-size: 12px;
  line-height: 1.4;
}

.notification-item small {
  color: #8a879e;
  font-size: 11px;
}

=======
>>>>>>> 4f56b9447a2054fa47cbe52f64f7544deb8a67da
@media (max-width: 760px) {
  .topbar {
    height: auto;
    min-height: 62px;
    padding: 0 13px;
  }

  .topbar .menu-button {
    display: inline-flex;
  }

  .brand-lockup {
    flex: 1;
    margin-right: 0;
    font-size: 16px;
  }

  .userbar {
    gap: 8px;
  }
}
</style>
