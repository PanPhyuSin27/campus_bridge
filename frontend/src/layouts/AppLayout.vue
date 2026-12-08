<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { RouterView, useRoute } from 'vue-router'
import AppNavbar from '../components/layout/AppNavbar.vue'
import AppSidebar from '../components/layout/AppSidebar.vue'
import ConfirmDialog from '../components/ui/ConfirmDialog.vue'
import { useConfirmationDialog } from '../composables/useConfirmationDialog'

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
const mobileBreakpoint = '(max-width: 760px)'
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
let mobileMediaQuery: MediaQueryList | undefined

const sidebarInert = computed(() => isMobile.value && !sidebarOpen.value)

const navbarRef = ref<{
  focusMenuButton: () => void
} | null>(null)

function closeSidebar() {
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
  }
}

function updateMobileState(event?: MediaQueryListEvent) {
  isMobile.value = event?.matches ?? mobileMediaQuery?.matches ?? false
  if (!isMobile.value) sidebarOpen.value = false
}

onMounted(() => {
  mobileMediaQuery = window.matchMedia(mobileBreakpoint)
  updateMobileState()
  mobileMediaQuery.addEventListener('change', updateMobileState)
})

onBeforeUnmount(() => {
  mobileMediaQuery?.removeEventListener('change', updateMobileState)
})
</script>

<template>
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
      @toggle-sidebar="toggleSidebar"
    />
    <main class="content">
      <RouterView />
    </main>
  </div>
  <ConfirmDialog
    :open="confirmationOpen"
    :title="confirmationTitle"
    :message="confirmationMessage"
    :confirm-label="confirmationConfirmLabel"
    :cancel-label="confirmationCancelLabel"
    :confirm-variant="confirmationConfirmVariant"
    @confirm="acceptConfirmation"
    @cancel="cancelConfirmation"
  />
</template>
