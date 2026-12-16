<script setup lang="ts">
import { computed } from 'vue'
import type { Component } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { LogOut } from '@lucide/vue'

import { useLogout } from '@/modules/auth/composables/useLogout'
import { authSession } from '@/modules/auth/authToken'
import { useMentorProfile } from '@/features/mentor/queries/useMentor'
import { useUnreadNotificationCount } from '@/features/notifications/queries/useNotifications'
import { sidebarIcons } from './navigationIcons'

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

function handleNavigation(event?: MouseEvent) {
  emit('navigate')

  // On compact desktop layouts, :focus-within also expands the sidebar for
  // keyboard users. A pointer click leaves focus on the clicked link, though,
  // which prevents the sidebar from collapsing after the pointer leaves.
  // Keep focus for keyboard activation (detail === 0) and release it for a
  // real pointer click so hover controls the expanded state again.
  if (event && event.detail > 0) {
    (event.currentTarget as HTMLElement | null)?.blur()
  }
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
        icon: sidebarIcons.dashboard,
        label: 'Dashboard',
        routeName: 'home',
      },
      {
        icon: sidebarIcons.notifications,
        label: 'Notifications',
        routeName: 'notifications',
      },
    ],
  },
  {
    label: 'MARKETPLACE',
    items: [
      {
        icon: sidebarIcons.browseMarketplace,
        label: 'Explore Marketplace',
        routeName: 'marketplace',
      },
      {
        icon: sidebarIcons.myListings,
        label: 'My Posts',
        routeName: 'seller-requests-list',
      },
      {
        icon: sidebarIcons.matchedItems,
        label: 'Find Matches',
        routeName: 'marketplace-matched-items',
      },
      {
        icon: sidebarIcons.itemRequests,
        label: 'Sent Requests',
        routeName: 'my-requests',
      },
      {
        icon: sidebarIcons.wishlist,
        label: 'Saved Posts',
        routeName: 'saved-listings',
      },
    ],
  },
  {
    label: 'STUDY MATERIALS',
    items: [
      {
        icon: sidebarIcons.browseMaterials,
        label: 'Explore Materials',
        routeName: 'study-materials',
      },
      {
        icon: sidebarIcons.myUploads,
        label: 'My Materials',
        routeName: 'my-uploads',
      },
      {
        icon: sidebarIcons.bookmarkedMaterials,
        label: 'Saved Materials',
        routeName: 'bookmarked-materials',
      },
    ],
  },
  {
    label: 'PEER LEARNING',
    items: [
      {
        icon: sidebarIcons.learningNeedsFeed,
        label: 'Learner Feed',
        routeName: 'learning-needs-feed',
      },
      {
        icon: sidebarIcons.mentorSpace,
        label: 'Mentor Feed',
        routeName: 'published-mentor-posts',
      },
      {
        icon: sidebarIcons.findMentors,
        label: 'Find Mentors',
        routeName: 'find-mentors',
      },
      {
        icon: sidebarIcons.mentorSpace,
        label: 'Mentor Space',
        routeName: 'mentor-center',
      },
      {
        icon: sidebarIcons.myLearningRequests,
        label: 'My Learning Needs',
        routeName: 'peer-learning-requests',
      },
      {
        icon: sidebarIcons.matchedMentors,
        label: 'Sent Learning Requests',
        routeName: 'matched-mentors',
      },
      {
        icon: sidebarIcons.myBookings,
        label: 'My Bookings',
        routeName: 'peer-learning-bookings',
      },
    ],
  },
  {
    label: 'MY ACCOUNT',
    items: [
      {
        icon: sidebarIcons.myProfile,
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
      icon: sidebarIcons.adminDashboard,
      label: 'Admin Dashboard',
      routeName: 'admin-dashboard',
    },
    {
      icon: sidebarIcons.academicManagement,
      label: 'Academic Management',
      routeName: 'admin-academics',
    },
    {
      icon: sidebarIcons.studentManagement,
      label: 'Student Management',
      routeName: 'admin-students',
    },
    {
      icon: sidebarIcons.studentEnrollment,
      label: 'Student Enrollments',
      routeName: 'admin-student-enrollments',
    },
    {
      icon: sidebarIcons.marketplaceCategories,
      label: 'Marketplace Categories',
      routeName: 'admin-marketplace-categories',
    },
    {
      icon: sidebarIcons.approvedLocations,
      label: 'Campus Locations',
      routeName: 'admin-campus-locations',
    },

  ],
}

// ==========================================
// COMPUTED NAVIGATION
// ==========================================

const profile = useMentorProfile(() => props.variant === 'student')
const canViewLearningNeedsFeed = computed(() =>
  authSession.value.authenticated && profile.isSuccess.value && profile.data.value?.is_active === true,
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
    @keydown.esc="props.open && handleNavigation()"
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
        <component :is="sidebarIcons.brand" :size="24" />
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

@media (max-width: 760px), (max-width: 1100px) and (hover: none) {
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
