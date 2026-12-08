
<script setup lang="ts">
import { computed, watch } from 'vue'
import { useQueryClient } from '@tanstack/vue-query'
import type { Component } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import {
  Bell,
  BookOpen,
  Bookmark,
  Building2,
  Calendar,
  FileText,
  Flag,
  GraduationCap,
  Handshake,
  Heart,
  House,
  Inbox,
  LayoutDashboard,
  LogOut,
  MapPin,
  Package,
  PackageSearch,
  Search,
  ShieldAlert,
  ShoppingCart,
  Sparkles,
  Upload,
  UserRound,
  Users,
  UserRoundPlus,
  Store,
} from '@lucide/vue'

import { useLogout } from '@/modules/auth/composables/useLogout'
import { authSession } from '@/modules/auth/authToken'
import { useMentorProfile } from '@/features/mentor/queries/useMentor'
import { useUnreadNotificationCount } from '@/features/notifications/queries/useNotifications'
import { peerLearningQueryKeys } from '@/features/peer-learning/queries/peerLearningQueryKeys'

// ==========================================
// PROPS
// ==========================================

const props = withDefaults(
  defineProps<{
    open?: boolean
    variant?: 'student' | 'admin'
  }>(),
  {
    open: false,
    variant: 'student',
  },
)

// ==========================================
// EMITS
// ==========================================

const emit = defineEmits<{
  navigate: []
}>()

// ==========================================
// ROUTER
// ==========================================

const route = useRoute()
const router = useRouter()
const unreadNotificationQuery = useUnreadNotificationCount()

function notificationBadge(): string | undefined {
  const count = unreadNotificationQuery.data.value ?? 0

  if (count <= 0) return undefined

  return count > 99 ? '99+' : String(count)
}

// ==========================================
// ROUTE VALIDATION
// ==========================================

function isRouteAvailable(routeName: string): boolean {
  try {
    router.resolve({
      name: routeName,
    })

    return true
  } catch (error) {
    console.error(
      'SIDEBAR ROUTE ERROR:',
      routeName,
      error,
    )

    return false
  }
}

// ==========================================
// AUTHENTICATION — LOGOUT
// ==========================================

const {
  mutate: logout,
  isPending: isLoggingOut,
  isError: logoutFailed,
} = useLogout()

function handleLogout() {
  if (isLoggingOut.value) {
    return
  }

  logout()
}

function handleNavigation() {
  emit('navigate')
}

// ==========================================
// NAVIGATION TYPES
// ==========================================

type NavigationItem = {
  icon: Component
  label: string
  routeName?: string
  badge?: string
}

type NavigationGroup = {
  label: string
  items: NavigationItem[]
}

// ==========================================
// STUDENT NAVIGATION
// ==========================================

const studentGroups: NavigationGroup[] = [
  {
    label: 'OVERVIEW',
    items: [
      {
        icon: House,
        label: 'Dashboard',
        routeName: 'home',
      },
      {
        icon: Bell,
        label: 'Notifications',
        routeName: 'notifications',
      },
    ],
  },
  {
    label: 'MARKETPLACE',
    items: [
      {
        icon: ShoppingCart,
        label: 'Browse Marketplace',
        routeName: 'marketplace',
      },
      {
        icon: Package,
        label: 'My Listings',
        routeName: 'seller-requests-list',
      },
      {
        icon: PackageSearch,
        label: 'Matched Items',
        routeName: 'marketplace-matched-items',
      },
      {
        icon: Inbox,
        label: 'Item Requests',
        routeName: 'my-requests',
      },
      {
        icon: Heart,
        label: 'Wishlist',
        routeName: 'saved-listings',
      },
    ],
  },
  {
    label: 'STUDY MATERIALS',
    items: [
      {
        icon: BookOpen,
        label: 'Browse Materials',
        routeName: 'study-materials',
      },
      {
        icon: Upload,
        label: 'My Uploads',
        routeName: 'my-uploads',
      },
      {
        icon: Bookmark,
        label: 'Bookmarked Materials',
        routeName: 'bookmarked-materials',
      },
    ],
  },
  {
    label: 'PEER LEARNING',
    items: [
      {
        icon: Search,
        label: 'Learning Needs Feed',
        routeName: 'learning-needs-feed',
      },
      {
        icon: Handshake,
        label: 'Find Mentors',
        routeName: 'find-mentors',
      },
      {
        icon: GraduationCap,
        label: 'Mentor Space',
        routeName: 'mentor-center',
      },
      {
        icon: FileText,
        label: 'My Learning Needs',
        routeName: 'peer-learning-requests',
      },
      {
        icon: Sparkles,
        label: 'Learning Requests',
        routeName: 'matched-mentors',
      },
      {
        icon: Calendar,
        label: 'My Bookings',
        routeName: 'peer-learning-bookings',
      },
    ],
  },
  {
    label: 'MY ACCOUNT',
    items: [
      {
        icon: UserRound,
        label: 'My Profile',
        routeName: 'profile',
      },
    ],
  },
]

// ==========================================
// ADMIN NAVIGATION
// ==========================================

const adminGroup: NavigationGroup = {
  label: 'ADMINISTRATION',
  items: [
    {
      icon: LayoutDashboard,
      label: 'Admin Dashboard',
      routeName: 'admin-dashboard',
    },
    {
      icon: Bell,
      label: 'Notifications',
      routeName: 'admin-notifications',
    },
    {
      icon: Users,
      label: 'Student Management',
      routeName: 'admin-students',
    },
    {
      icon: UserRoundPlus,
      label: 'Student Enrollment',
      routeName: 'admin-student-enrollments',
    },
    {
      icon: Store,
      label: 'Marketplace Categories',
      routeName: 'admin-marketplace-categories',
    },
    {
      icon: Building2,
      label: 'Academic Management',
      routeName: 'admin-academics',
    },
    {
      icon: MapPin,
      label: 'Approved Locations',
      routeName: 'admin-campus-locations',
    },
    {
      icon: ShieldAlert,
      label: 'Reports & Warnings',
    },
  ],
}

// ==========================================
// COMPUTED NAVIGATION
// ==========================================

const profile = useMentorProfile(() => props.variant === 'student')
const queryClient = useQueryClient()
const canViewLearningNeedsFeed = computed(() =>
  authSession.value.authenticated && profile.isSuccess.value && profile.data.value?.is_active === true,
)

watch(
  [
    () => authSession.value.version,
    () => profile.isError.value || profile.data.value?.is_active === false,
  ],
  ([version, denied], [previousVersion]) => {
    if (version !== previousVersion) {
      queryClient.removeQueries({ queryKey: peerLearningQueryKeys.feed(previousVersion) })
    }
    if (denied) {
      queryClient.removeQueries({ queryKey: peerLearningQueryKeys.feed(version) })
    }
  },
)

const navigationGroups = computed(() => {
  if (props.variant === 'admin') return [adminGroup]
  if (canViewLearningNeedsFeed.value) return studentGroups

  return studentGroups.map((group) => ({
    ...group,
    items: group.items.filter((item) => item.routeName !== 'learning-needs-feed'),
  }))
})
const dashboardRouteName = computed(() =>
  props.variant === 'admin' ? 'admin-dashboard' : 'home',
)
</script>

<template>
  <aside
    id="sidebar"
    class="sidebar"
    :class="{ open: props.open }"
    aria-label="Main navigation"
  >
    <!-- BRAND -->
    <RouterLink
      class="brand"
      :to="{ name: dashboardRouteName }"
      aria-label="CampusBridge dashboard"
      title="Go to dashboard"
      @click="handleNavigation"
    >
      <span class="brand-icon" aria-hidden="true">
        <component :is="GraduationCap" :size="24" />
      </span>
      <span class="brand-name">CampusBridge</span>
    </RouterLink>

    <!-- NAVIGATION -->
    <nav class="sidebar-nav">
      <!-- SCROLLABLE NAVIGATION CONTENT -->
      <div class="navigation-content">
        <section
          v-for="group in navigationGroups"
          :key="group.label"
        >
          <div class="side-label">
            {{ group.label }}
          </div>

          <template
            v-for="item in group.items"
            :key="item.label"
          >
            <!-- ACTIVE NAVIGATION LINK -->
            <RouterLink
              v-if="item.routeName && isRouteAvailable(item.routeName)"
              class="side-nav"
              :class="{
                active: route.name === item.routeName,
              }"
              :to="{ name: item.routeName }"
              :title="item.label"
              :aria-current="
                route.name === item.routeName
                  ? 'page'
                  : undefined
              "
              @click="handleNavigation"
            >
              <span class="icon">
                <component
                  :is="item.icon"
                  :size="18"
                  aria-hidden="true"
                />
              </span>

              <span class="nav-text">{{ item.label }}</span>

              <span
                v-if="item.label === 'Notifications' ? notificationBadge() : item.badge"
                class="sidenum"
              >
                {{ item.label === 'Notifications' ? notificationBadge() : item.badge }}
              </span>
            </RouterLink>

            <!-- STATIC NAVIGATION ITEM -->
            <span
              v-else
              class="side-nav side-nav--static"
              aria-disabled="true"
              :title="item.label"
            >
              <span class="icon">
                <component
                  :is="item.icon"
                  :size="18"
                  aria-hidden="true"
                />
              </span>

              <span class="nav-text">{{ item.label }}</span>

              <span
                v-if="item.label === 'Notifications' ? notificationBadge() : item.badge"
                class="sidenum"
              >
                {{ item.label === 'Notifications' ? notificationBadge() : item.badge }}
              </span>
            </span>
          </template>
        </section>
      </div>

      <!-- LOGOUT SECTION -->
      <div class="sidebar-footer">
        <button
          type="button"
          class="side-nav logout-button"
          :disabled="isLoggingOut"
          :aria-busy="isLoggingOut"
          @click="handleLogout"
        >
          <span class="icon">
            <LogOut
              :size="18"
              aria-hidden="true"
            />
          </span>

          <span class="nav-text">{{ isLoggingOut ? 'Signing out...' : 'Sign out' }}</span>
        </button>

        <!-- LOGOUT ERROR -->
        <p
          v-if="logoutFailed"
          class="logout-error"
          role="alert"
        >
          Could not sign out. Please try again.
        </p>
      </div>
    </nav>
  </aside>
</template>

<style scoped>
/* ==========================================
   SIDEBAR
========================================== */

.sidebar {
  position: fixed;
  z-index: 20;
  top: 0;
  bottom: 0;
  left: 0;

  display: flex;
  flex-direction: column;

  width: var(--sidebar-width);
  overflow: hidden;

  padding: var(--sidebar-padding);

  background: var(--sidebar-gradient);
  color: #fff;
}

/* ==========================================
   BRAND
========================================== */

.brand {
  display: flex;
  align-items: center;
  gap: var(--brand-gap);

  flex-shrink: 0;

  padding: var(--brand-padding);

  color: inherit;
  font-size: 22px;
  font-weight: 850;
  letter-spacing: -0.7px;
  text-decoration: none;
  white-space: nowrap;
}

.brand:focus-visible {
  border-radius: 8px;
  outline: 2px solid #cdb6ff;
  outline-offset: 2px;
}

.brand-icon {
  color: #a96cff;
  font-size: 29px;
}

/* ==========================================
   NAVIGATION CONTAINER
========================================== */

.sidebar-nav {
  display: flex;
  flex: 1;
  flex-direction: column;

  min-height: 0;
  overflow: hidden;
}

/* ==========================================
   SCROLLABLE NAVIGATION CONTENT
========================================== */

.navigation-content {
  flex: 1;
  min-height: 0;
  overflow-y: auto;
  overflow-x: hidden;
}

/* ==========================================
   NAVIGATION LABELS
========================================== */

.side-label {
  padding: var(--sidebar-label-padding);

  color: #a99ccc;
  font-size: 10px;
  font-weight: 800;
  letter-spacing: 0.14em;
}

/* ==========================================
   NAVIGATION ITEMS
========================================== */

.side-nav {
  display: flex;
  align-items: center;
  gap: var(--sidebar-nav-gap);

  width: 100%;
  margin: 2px 0;

  padding: var(--sidebar-nav-padding);

  border: 0;
  border-radius: var(--sidebar-nav-radius);

  background: transparent;
  color: #e3dff2;

  text-align: left;
  text-decoration: none;

  transition: 0.15s;
}

.side-nav span.icon {
  display: flex;
  flex: 0 0 24px;
  align-items: center;
  justify-content: center;

  width: 24px;
}

.nav-text {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
}

.side-nav.active,
.side-nav:not(.side-nav--static):hover {
  background: var(--sidebar-active-gradient);
  color: #fff;
}

/* ==========================================
   BADGE
========================================== */

.sidenum {
  margin-left: auto;
  padding: 1px 8px;

  border-radius: 40px;
  background: #a85aff;

  font-size: 11px;
}

/* ==========================================
   SIDEBAR FOOTER
========================================== */

.sidebar-footer {
  flex-shrink: 0;

  margin-top: auto;
  padding-top: 12px;

  border-top: 1px solid rgb(255 255 255 / 12%);
}

/* ==========================================
   LOGOUT BUTTON
========================================== */

.logout-button {
  font: inherit;
  cursor: pointer;
}

.logout-button:hover {
  background: rgb(255 255 255 / 12%);
  color: #fff;
}

.logout-button:disabled {
  opacity: 0.6;
  cursor: wait;
}

/* ==========================================
   LOGOUT ERROR
========================================== */

.logout-error {
  margin: 8px 12px;

  color: #ffd8de;
  font-size: 12px;
}


/* ==========================================
   HIDE SIDEBAR SCROLLBAR
========================================== */

.navigation-content {
  scrollbar-width: none !important;
  -ms-overflow-style: none !important;
}

.navigation-content::-webkit-scrollbar {
  display: none !important;
  width: 0 !important;
  height: 0 !important;
}


/* ==========================================
   RESPONSIVE SIDEBAR
========================================== */

@media (max-width: 760px) {
  .sidebar {
    transform: translateX(-100%);
    transition: transform 0.2s;
  }

  .sidebar.open {
    transform: translateX(0);
  }
}

@media (min-width: 761px) and (max-width: 1100px) and (hover: hover) {
  .sidebar {
    width: 72px;
    transition: width 0.2s ease, box-shadow 0.2s ease;
  }

  .sidebar:hover,
  .sidebar:focus-within {
    width: var(--sidebar-width);
    box-shadow: 8px 0 24px rgb(20 15 42 / 18%);
  }

  .sidebar:not(:hover):not(:focus-within) .brand {
    justify-content: center;
    gap: 0;
    padding-right: 0;
    padding-left: 0;
  }

  .sidebar:not(:hover):not(:focus-within) .brand-name,
  .sidebar:not(:hover):not(:focus-within) .side-label,
  .sidebar:not(:hover):not(:focus-within) .nav-text,
  .sidebar:not(:hover):not(:focus-within) .sidenum {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
    clip-path: inset(50%);
  }

  .sidebar:not(:hover):not(:focus-within) .side-nav {
    justify-content: center;
    gap: 0;
    padding-right: 8px;
    padding-left: 8px;
  }
}
</style>
