<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { Bell, GraduationCap, Menu } from '@lucide/vue'
import BaseButton from '../ui/BaseButton.vue'
import ProfileDropdown from './ProfileDropdown.vue'
import { authApi, type AuthUser } from '@/modules/auth/api/authApi'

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

const currentUser = ref<AuthUser | null>(null)

onMounted(async () => {
  try {
    currentUser.value = await authApi.me()
  } catch {
    currentUser.value = null
  }
})
</script>

<template>
  <header class="topbar">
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
      <button class="bell" type="button" title="Open notifications" aria-label="Open notifications">
        <Bell :size="21" aria-hidden="true" />
        <span>3</span>
      </button>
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
