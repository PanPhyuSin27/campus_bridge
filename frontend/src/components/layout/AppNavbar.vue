<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { Menu } from '@lucide/vue'
import { useRoute } from 'vue-router'
import BaseButton from '../ui/BaseButton.vue'
import ProfileDropdown from './ProfileDropdown.vue'
import { authApi, type AuthUser } from '@/modules/auth/api/authApi'
import NotificationBell from '@/features/notifications/components/NotificationBell.vue'
import { getNavigationIcon } from './navigationIcons'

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
const route = useRoute()
const pageIcon = computed(() => getNavigationIcon(route.name))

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
      <component :is="pageIcon" :size="25" aria-hidden="true" />
      <span>{{ pageTitle }}</span>
    </div>

    <div class="userbar">
      <NotificationBell :user-id="currentUser?.id" />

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
