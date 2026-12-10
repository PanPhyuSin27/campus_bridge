<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, provide, ref } from 'vue'
import { RouterView, useRoute } from 'vue-router'
import AppNavbar from '../components/layout/AppNavbar.vue'
import AppSidebar from '../components/layout/AppSidebar.vue'
import ConfirmDialog from '../components/ui/ConfirmDialog.vue'
import { useConfirmationDialog } from '../composables/useConfirmationDialog'
import { authApi, type AuthUser } from '@/modules/auth/api/authApi'
import { authSession, isAuthSessionCurrent } from '@/modules/auth/authToken'
import { useNotificationRealtime } from '@/services/echo'
import { profileAvatarUpdateKey } from '@/features/profile/avatarUpdate'

const {
  isOpen: confirmationOpen,
  title: confirmationTitle,
  message: confirmationMessage,
  confirmLabel: confirmationConfirmLabel,
  cancelLabel: confirmationCancelLabel,
  confirmVariant: confirmationConfirmVariant,
  accept: acceptConfirmation,
  cancel: cancelConfirmation,
} = useConfirmationDialog()

const route = useRoute()
const overlayNavigation = '(max-width: 760px), (max-width: 1100px) and (hover: none)'
const pageTitle = computed(() => {
  if (typeof route.meta.title === 'string') return route.meta.title
  if (route.name === 'marketplace-edit') return 'Edit Listing'

  return String(route.name ?? 'CampusBridge')
    .split('-')
    .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
    .join(' ')
})

withDefaults(
  defineProps<{
    variant?: 'student' | 'admin'
  }>(),
  {
    variant: 'student',
  },
)

const sidebarOpen = ref(false)
const isMobile = ref(false)
const currentUser = ref<AuthUser | null>(null)
const avatarChange = ref<{ userId: number; url: string } | null>(null)
const startNotifications = useNotificationRealtime()
const sessionVersion = authSession.value.version
const navbarUser = computed(() => {
  const user = currentUser.value
  const avatar = avatarChange.value
  return user && avatar?.userId === user.id ? { ...user, avatar_url: avatar.url } : user
})

provide(profileAvatarUpdateKey, (userId, url) => {
  if (isAuthSessionCurrent(sessionVersion)) avatarChange.value = { userId, url }
})
let mounted = false
let mobileMediaQuery: MediaQueryList | undefined

const sidebarInert = computed(() => isMobile.value && !sidebarOpen.value)

const navbarRef = ref<{
  focusMenuButton: () => void
} | null>(null)

function closeSidebar() {
  if (!sidebarOpen.value) return

  sidebarOpen.value = false

  void nextTick(() => {
    navbarRef.value?.focusMenuButton()
  })
}

function toggleSidebar() {
  if (sidebarOpen.value) {
    closeSidebar()
  } else {
    sidebarOpen.value = true
    void nextTick(() => {
      document.querySelector<HTMLElement>('#sidebar .brand')?.focus()
    })
  }
}

function updateMobileState(event?: MediaQueryListEvent) {
  isMobile.value = event?.matches ?? mobileMediaQuery?.matches ?? false
  if (!isMobile.value) sidebarOpen.value = false
}

onMounted(async () => {
  mounted = true
  mobileMediaQuery = window.matchMedia(overlayNavigation)
  updateMobileState()
  mobileMediaQuery.addEventListener('change', updateMobileState)

  try {
    const user = await authApi.me()
    if (!mounted || !isAuthSessionCurrent(sessionVersion)) return

    currentUser.value = user
    startNotifications(user.id)
  } catch {
    // The protected route and polling have their own session handling.
  }
})

onBeforeUnmount(() => {
  mounted = false
  mobileMediaQuery?.removeEventListener('change', updateMobileState)
})
</script>

<template>
  <div
    v-if="isMobile && sidebarOpen"
    class="sidebar-scrim"
    aria-hidden="true"
    @click="closeSidebar"
  />
  <AppSidebar
    :variant="variant"
    :open="sidebarOpen"
    :inert="sidebarInert"
    :aria-hidden="sidebarInert"
    @navigate="closeSidebar"
  />
  <div class="shell">
    <AppNavbar
      ref="navbarRef"
      :sidebar-open="sidebarOpen"
      :page-title="pageTitle"
      :current-user="navbarUser"
      @toggle-sidebar="toggleSidebar"
    />
    <main class="content">
      <RouterView />
    </main>
  </div>
  <ConfirmDialog
    :open="confirmationOpen"
    modal
    :title="confirmationTitle"
    :message="confirmationMessage"
    :confirm-label="confirmationConfirmLabel"
    :cancel-label="confirmationCancelLabel"
    :confirm-variant="confirmationConfirmVariant"
    @confirm="acceptConfirmation"
    @cancel="cancelConfirmation"
  />
</template>

<style scoped>
.sidebar-scrim {
  position: fixed;
  inset: 0;
  z-index: 19;
  background: rgb(21 20 56 / 38%);
}
</style>
