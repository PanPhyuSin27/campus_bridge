<script setup lang="ts">
import { ref, watch } from 'vue'
import { Bell, GraduationCap, Menu } from '@lucide/vue'
import { RouterLink } from 'vue-router'
import BaseButton from '../ui/BaseButton.vue'
import BaseModal from '../ui/BaseModal.vue'
import ProfileDropdown from './ProfileDropdown.vue'
import { authApi, type AuthUser } from '@/modules/auth/api/authApi'
import { authSession } from '@/modules/auth/authToken'
import { useTransactionNotifications } from '@/features/marketplace/composables/useMarketplaceTransactions'
import {
  formatTransactionDate, transactionIntentLabels,
} from '@/features/marketplace/utils/marketplaceTransactionMessages'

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
const inboxOpen = defineModel<boolean>('inboxOpen', { required: true })
const inbox = useTransactionNotifications(() => inboxOpen.value)

watch(authSession, async (session, _, onCleanup) => {
  inboxOpen.value = false
  currentUser.value = null
  if (!session.authenticated) return
  let superseded = false
  onCleanup(() => { superseded = true })
  try {
    const user = await authApi.me()
    if (!superseded) currentUser.value = user
  } catch {
    if (!superseded) currentUser.value = null
  }
}, { immediate: true, flush: 'sync' })

const eventLabels: Record<string, string> = {
  request_created: 'New matched request',
  offer_created: 'New offer',
  buyer_confirmed: 'Buyer confirmed the listing terms',
  scheduled: 'Meeting scheduled',
  completed: 'Completion recorded',
  listing_changed: 'Listing terms changed',
  rejected: 'Transaction declined or closed',
  cancelled: 'Transaction cancelled',
  schedule_released: 'Reservation released',
}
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
      <button
        v-if="currentUser?.role === 'student'"
        class="bell" type="button" title="Open notifications" aria-label="Open notifications"
        :aria-expanded="inboxOpen" aria-haspopup="dialog" @click="inboxOpen = true"
      >
        <Bell :size="21" aria-hidden="true" />
      </button>
      <ProfileDropdown
        :display-name="currentUser?.name"
        :avatar-url="currentUser?.avatar_url ?? ''"
        :role="currentUser?.role"
      />
    </div>
  </header>
  <BaseModal v-if="inboxOpen" :model-value="true" title="Marketplace notifications" manage-focus @close="inboxOpen = false">
    <p v-if="inbox.isPending.value" role="status">Loading notifications…</p>
    <div v-else-if="inbox.isError.value" role="alert">
      Couldn’t load notifications.
      <BaseButton variant="outline" size="sm" @click="inbox.refetch()">Retry</BaseButton>
    </div>
    <p v-else-if="!inbox.data.value?.length">No Marketplace notifications yet.</p>
    <ul v-else class="inbox-list">
      <li v-for="entry in inbox.data.value" :key="entry.id">
        <RouterLink
          :to="{ name: 'my-requests', query: { transaction: String(entry.transaction_id) } }"
          @click="inboxOpen = false"
        >
          <strong>{{ eventLabels[entry.event] ?? 'Transaction updated' }}</strong>
          <span>{{ transactionIntentLabels[entry.intent] }} #{{ entry.transaction_id }}</span>
          <time v-if="entry.created_at" :datetime="entry.created_at">{{ formatTransactionDate(entry.created_at) }}</time>
        </RouterLink>
      </li>
    </ul>
  </BaseModal>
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

.inbox-list {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.inbox-list a {
  display: grid;
  gap: 3px;
  padding: 10px 12px;
  border: 1px solid var(--line);
  border-radius: 9px;
  color: var(--text);
  text-decoration: none;
}

.inbox-list a:hover { background: #fbf9ff; }
.inbox-list a :is(span, time) { color: var(--muted); font-size: 12px; }
.bell:focus-visible, .inbox-list a:focus-visible {
  outline: 2px solid var(--purple);
  outline-offset: 2px;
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
