import { createRouter, createWebHistory } from 'vue-router'
import axios from 'axios'
import { ref, watch } from 'vue'

import AppLayout from '../layouts/AppLayout.vue'
import AdminLayout from '../layouts/AdminLayout.vue'

import { authApi, SESSION_INACTIVE_REASON } from '../modules/auth/api/authApi'
import { authSession, getToken, clearToken, isAuthSessionCurrent } from '../modules/auth/authToken'
import { useToast } from '../composables/useToast'
import { mentorProfileQueryOptions } from '../features/mentor/queries/useMentor'
import { isMentorFeedDenied } from '../features/peer-learning/utils/mentorFeedAccess'
import { peerLearningQueryKeys } from '../features/peer-learning/queries/peerLearningQueryKeys'
import { queryClient } from '../services/queryClient'
import { readHistoryStatusFilter, requestLinkId } from '../features/marketplace/utils/marketplaceTransactionMessages'
import { beginLoadingActivity } from '../composables/loadingOverlay'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  scrollBehavior(to, from, savedPosition) {
    if (to.name !== 'peer-learning-requests' && to.name !== 'learning-needs-feed') return false
    return savedPosition ?? (to.path !== from.path ? { top: 0 } : false)
  },

  routes: [
    // PUBLIC ROUTES
    {
      path: "/login",
      name: "login",
      component: () => import("../views/auth/LoginView.vue"),
      meta: {
        title: "Login",
      },
    },
    {
      path: "/forgot-password",
      name: "forgot-password",
      component: () => import("../auth/views/ForgotPasswordView.vue"),
      meta: {
        requiresAuth: false,
      },
    },

    // STUDENT ROUTES
    {
      path: "/",
      component: AppLayout,
      meta: {
        requiresAuth: true,
      },

      children: [
        {
          path: "",
          redirect: { name: "home" },
        },
        {
          path: 'dashboard',
          name: 'home',
          component: () => import('../views/student/DashboardView.vue'),
          meta: {
            title: 'Dashboard',
          },
        },
        {
          path: 'notifications',
          name: 'notifications',
          component: () =>
            import("../features/notifications/pages/NotificationsPage.vue"),
          meta: {
            title: "Notifications",
          },
        },
        {
          path: "profile",
          name: "profile",
          component: () =>
            import("../features/profile/pages/MyProfilePage.vue"),
          meta: {
            title: "My Profile",
          },
        },
        {
          path: "notifications/marketplace",
          name: "marketplace-notifications",
          component: () =>
            import("../features/marketplace/pages/MarketplaceNotificationsPage.vue"),
          meta: {
            title: "Marketplace Notifications",
          },
        },

        // PEER LEARNING ROUTES
        {
          path: "peer-learning/requests",
          name: "peer-learning-requests",
          component: () =>
            import("../features/peer-learning/pages/PeerLearningRequestsPage.vue"),
          meta: {
            title: 'My Learning Needs',
          },
        },
        {
          path: "peer-learning/bookings",
          name: "peer-learning-bookings",
          component: () =>
            import("../features/peer-learning/pages/MyMentoringBookingsPage.vue"),
          meta: {
            title: "My Bookings",
          },
        },
        {
          path: "peer-learning/matched-mentors",
          name: "matched-mentors",
          component: () =>
            import("../features/peer-learning/pages/MatchedMentorsPage.vue"),
          meta: {
            title: "Sent Learning Requests",
          },
        },
        {
          path: "peer-learning/feed",
          name: "learning-needs-feed",
          component: () =>
            import("../features/peer-learning/pages/LearningNeedsFeedPage.vue"),
          meta: {
            title: 'Learner Feed',
            requiresActiveMentorProfile: true,
          },
        },
        {
          path: "peer-learning/mentors",
          name: "find-mentors",
          component: () =>
            import("../features/mentor-discovery/pages/FindMentorsPage.vue"),
          meta: {
            title: "Find Mentors",
          },
        },
        {
          path: "peer-learning/mentor",
          name: "mentor-center",
          component: () =>
            import("../features/mentor/pages/MentorCenterPage.vue"),
          meta: {
            title: "Mentor Space",
          },
        },

        // STUDY MATERIAL ROUTES
        {
          path: "study-materials",
          name: "study-materials",
          component: () =>
            import("../features/study-materials/pages/StudyMaterialsPage.vue"),
          meta: {
            title: "Explore Materials",
          },
        },
        {
          path: "study-materials/my-uploads",
          name: "my-uploads",
          component: () =>
            import("../features/study-materials/pages/MyUploadsPage.vue"),
          meta: {
            title: "My Materials",
          },
        },
        {
          path: "study-materials/bookmarks",
          name: "bookmarked-materials",
          component: () =>
            import("../features/study-materials/pages/BookmarkedMaterialsPage.vue"),
          meta: {
            title: "Saved Materials",
          },
        },
        {
          path: "peer-learning/published-posts",
          name: "published-mentor-posts",
          component: () =>
            import("../features/mentor-discovery/pages/PublishedMentorPostsPage.vue"),
          meta: {
            title: "Mentor Feed",
          },
        },

        // MARKETPLACE ROUTES
        {
          path: 'marketplace',
          name: 'marketplace',
          component: () =>
            import('../features/marketplace/pages/MarketplacePage.vue'),
          meta: {
            title: 'Explore Marketplace',
            requiresAuth: true,
          },
        },
        {
          path: 'marketplace/matched-items',
          name: 'marketplace-matched-items',
          component: () =>
            import("../features/marketplace/pages/MatchedItemsPage.vue"),
          meta: {
            title: "Find Matches",
            requiresAuth: true,
          },
        },
        {
          path: "marketplace/:id",
          name: "marketplace-detail",
          component: () =>
            import("../features/marketplace/pages/MarketplaceDetailPage.vue"),
          meta: {
            title: "Listing Details",
            requiresAuth: true,
          },
        },

        // MY LISTINGS PAGE
        {
          path: "seller/requests",
          name: "seller-requests-list",
          component: () =>
            import("../features/marketplace/pages/SellerRequestsPage.vue"),
          meta: {
            title: "My Posts",
            requiresAuth: true,
          },
        },

        // INCOMING REQUESTS PAGE
        {
          path: "marketplace/my-listings/:id/requests",
          name: "seller-requests",
          component: () =>
            import("../features/marketplace/pages/SellerRequestsView.vue"),
          meta: {
            title: "My Posts",
            requiresAuth: true,
          },
        },
        {
          path: "my-requests",
          name: "my-requests",
          component: () =>
            import("../features/marketplace/pages/MyRequestsPage.vue"),
          meta: {
            title: "Sent Requests",
          },
        },
        {
          path: "marketplace/create",
          name: "marketplace-create",
          component: () =>
            import("../features/marketplace/pages/CreateListingView.vue"),
          meta: {
            title: "Create Listing",
            requiresAuth: true,
          },
        },
        {
          path: "marketplace/saved",
          name: "saved-listings",
          component: () =>
            import("../features/marketplace/pages/SavedListingsPage.vue"),
          meta: {
            title: "Saved Posts",
            requiresAuth: true,
          },
        },
        {
          path: "/marketplace/:id/edit",
          name: "marketplace-edit",
          component: () =>
            import("../features/marketplace/pages/EditListingPage.vue"),
          meta: {
            requiresAuth: true,
          },
        },

        // AI AGENT ROUTE
        {
          path: "ai-assistant",
          name: "ai-assistant",
          component: () => import("../features/ai-agent/pages/AIChatPage.vue"),
          meta: {
            title: "AI Learning Assistant",
          },
        },
      ],
    },

    // ADMIN ROUTES
    {
      path: "/admin",
      component: AdminLayout,
      meta: {
        requiresAuth: true,
        requiresAdmin: true,
      },

      children: [
        {
          path: "",
          redirect: { name: "admin-dashboard" },
        },
        {
          path: 'profile',
          name: 'admin-profile',
          component: () =>
            import('../features/profile/pages/MyProfilePage.vue'),
          meta: {
            title: 'My Profile',
          },
        },
        {
          path: 'dashboard',
          name: 'admin-dashboard',
          component: () =>
            import('../features/admin/pages/AdminDashboardView.vue'),
          meta: {
            title: 'Admin Dashboard',
          },
        },
        {
          path: 'notifications',
          name: 'admin-notifications',
          component: () =>
            import("../features/notifications/pages/NotificationsPage.vue"),
          meta: {
            title: "Notifications",
          },
        },
        {
          path: "students",
          name: "admin-students",
          component: () =>
            import("../features/admin/pages/AdminStudentsView.vue"),
          meta: {
            title: "Student Management",
          },
        },
        {
          path: "marketplace-categories",
          name: "admin-marketplace-categories",
          component: () =>
            import("../features/admin/marketplace-category/pages/MarketplaceCategoriesView.vue"),
          meta: {
            title: "Marketplace Categories",
          },
        },
        {
          path: "academics",
          name: "admin-academics",
          component: () =>
            import("../features/admin/pages/AdminAcademicManagementView.vue"),
          meta: {
            title: "Academic Management",
          },
        },

        // ADMIN ACADEMIC MODULE ROUTES
        {
          path: "academic",
          children: [
            {
              path: "academic-years",
              name: "admin-academic-years",
              component: () =>
                import("../features/academic/pages/AcademicYearsView.vue"),
              meta: {
                title: "Academic Years",
              },
            },
            {
              path: "year-levels",
              name: "admin-year-levels",
              component: () =>
                import("../features/academic/pages/YearLevelsView.vue"),
              meta: {
                title: "Year Levels",
              },
            },
            {
              path: "semesters",
              name: "admin-semesters",
              component: () =>
                import("../features/academic/pages/SemestersView.vue"),
              meta: {
                title: "Semesters",
              },
            },
            {
              path: "majors",
              name: "admin-majors",
              component: () =>
                import("@/features/academic/pages/MajorsView.vue"),
              meta: {
                title: "Majors",
              },
            },
            {
              path: "subjects",
              name: "admin-subjects",
              component: () =>
                import("@/features/academic/pages/SubjectsView.vue"),
              meta: {
                title: "Subjects",
              },
            },
            {
              path: "subject-offerings",
              name: "admin-subject-offerings",
              component: () =>
                import("../features/academic/pages/SubjectOfferingsView.vue"),
              meta: {
                title: "Subject Offerings",
              },
            },
            {
              path: "student-enrollments",
              name: "admin-student-enrollments",
              component: () =>
                import("@/features/academic/pages/StudentEnrollmentsView.vue"),
              meta: {
                title: "Student Enrollments",
              },
            },
            {
              path: "campus-locations",
              name: "admin-campus-locations",
              component: () =>
                import("../features/admin/campus-location/pages/CampusLocationView.vue"),
              meta: {
                title: "Approved Locations",
              },
            },
          ],
        },
      ],
    },

    // UNKNOWN ROUTES
    {
      path: "/:pathMatch(.*)*",
      redirect: "/",
    },
  ],
});

export const protectedSessionVersion = ref<number>()

<<<<<<< HEAD
/**
 * Login query appended only for the inactivity timeout. Other 401s (bad
 * credentials, revoked tokens) keep the existing redirect without it, so the
 * login page never claims an inactivity expiry that did not happen.
 */
const inactiveLoginQuery = { reason: SESSION_INACTIVE_REASON }

function expiredLoginLocation(fullPath: string) {
  return {
    name: 'login',
    query: { ...inactiveLoginQuery, redirect: fullPath },
    replace: true,
  }
}

/** One redirect per expiry, even if several requests fail together. */
let redirectingAfterExpiry = false

const navigationActivities = new Map<string, Array<() => void>>()

function finishNavigationActivity(fullPath: string): void {
  const activities = navigationActivities.get(fullPath)
  const finishActivity = activities?.pop()
  finishActivity?.()

  if (activities?.length === 0) navigationActivities.delete(fullPath)
=======
type NavigationActivity = {
  finish: () => void
  paths: Set<string>
>>>>>>> origin/develop
}

const navigationActivities = new Map<string, NavigationActivity[]>()

function addNavigationActivityPath(activity: NavigationActivity, fullPath: string): void {
  const activities = navigationActivities.get(fullPath) ?? []
  if (!activities.includes(activity)) activities.push(activity)
  navigationActivities.set(fullPath, activities)
  activity.paths.add(fullPath)
}

function finishNavigationActivity(activity: NavigationActivity): void {
  activity.finish()

  for (const fullPath of activity.paths) {
    const activities = navigationActivities.get(fullPath)
    if (!activities) continue

    const activityIndex = activities.indexOf(activity)
    if (activityIndex !== -1) activities.splice(activityIndex, 1)
    if (activities.length === 0) navigationActivities.delete(fullPath)
  }
}

function finishRouteActivities(fullPath: string, redirectedFrom?: string): void {
  const activity = navigationActivities.get(fullPath)?.at(-1)
    ?? (redirectedFrom ? navigationActivities.get(redirectedFrom)?.at(-1) : undefined)
  if (activity) finishNavigationActivity(activity)
}

router.beforeEach((to) => {
  const redirectedFrom = to.redirectedFrom?.fullPath
  const existingActivity = redirectedFrom
    ? navigationActivities.get(redirectedFrom)?.at(-1)
    : undefined

  if (existingActivity) {
    addNavigationActivityPath(existingActivity, to.fullPath)
    return
  }

  const activity: NavigationActivity = {
    finish: beginLoadingActivity(),
    paths: new Set(),
  }
  addNavigationActivityPath(activity, to.fullPath)
  if (redirectedFrom) addNavigationActivityPath(activity, redirectedFrom)
})

router.afterEach((to, _from, failure) => {
  finishRouteActivities(to.fullPath, to.redirectedFrom?.fullPath)

  if (!failure && to.meta.authorizedSession === authSession.value.version) {
    protectedSessionVersion.value = authSession.value.version
  }
})

router.onError((_error, to) => {
  finishRouteActivities(to.fullPath, to.redirectedFrom?.fullPath)
})

watch(authSession, (session) => {
  const route = router.currentRoute.value
  if (!route.meta.requiresAuth) return

  if (session.authenticated) {
    redirectingAfterExpiry = false
    void router.replace({ path: route.path, query: route.query, hash: route.hash, force: true })
  } else {
    void router.replace(session.expired ? expiredLoginLocation(route.fullPath) : {
      name: 'login',
      replace: true,
    })
  }
})

// GLOBAL AUTHENTICATION AND AUTHORIZATION GUARD
router.beforeEach(async (to) => {
  const { item, request, transaction, status, search, page, view } = to.query
  const validId = (value: unknown) => requestLinkId(value)?.toString()
  const historyQuery = {
    request: validId(request),
    transaction: validId(transaction),
    status: readHistoryStatusFilter(status) || undefined,
    search: typeof search === 'string' ? search.trim().slice(0, 255) || undefined : undefined,
    page: validId(page),
  }
  if (to.name === 'seller-requests' && (view === undefined || view === 'incoming-requests' || view === 'sent-offers' || view === 'received-offers')) {
    const listing = validId(to.params.id)
    if (listing) {
      const direction = view === 'sent-offers' ? 'sent' : view === 'received-offers' ? 'received' : undefined
      return {
        name: 'seller-requests-list',
        query: { tab: direction ? 'offers' : 'requests', direction, item: listing, ...historyQuery },
        hash: to.hash,
      }
    }
  }
  if (to.name === 'seller-requests-list' && to.query.tab === 'requests' && to.query.direction === 'sent') {
    return {
      name: 'my-requests',
      query: { item: validId(item), ...historyQuery },
      hash: to.hash,
    }
  }

  const isLoginPage = to.name === "login";

  const requiresAuth = to.matched.some(
    (record) => record.meta.requiresAuth === true,
  );

  const isAdminRoute = to.matched.some(
    (record) => record.meta.requiresAdmin === true,
  );

  // Allow public routes
  if (!requiresAuth && !isLoginPage) {
    return true;
  }

  const token = getToken();

  // No token
  if (!token) {
    return isLoginPage
      ? true
      : {
          name: "login",
          query: { redirect: to.fullPath },
          replace: true,
        };
  }

  const sessionVersion = authSession.value.version
  try {
    // Validate token with Laravel
    const user = await authApi.me()
    if (!isAuthSessionCurrent(sessionVersion)) return false

    // Validate account status and role
    const validRole = user.role === "admin" || user.role === "student";

    if (user.status !== "active" || !validRole) {
      clearToken();

      return {
        name: "login",
        replace: true,
      };
    }

    // Determine dashboard according to role
    const dashboard = user.role === "admin" ? "/admin/dashboard" : "/dashboard";

    // Already authenticated users cannot access login
    if (isLoginPage) {
      return {
        path: dashboard,
        replace: true,
      };
    }

    // Students cannot access admin routes
    if (isAdminRoute && user.role !== "admin") {
      return {
        path: "/dashboard",
        replace: true,
      };
    }

    // Admins use the admin area
    if (user.role === "admin" && !isAdminRoute) {
      return {
        path: "/admin/dashboard",
        replace: true,
      };
    }

    if (to.meta.requiresActiveMentorProfile) {
      let denied: boolean
      try {
        const profile = await queryClient.fetchQuery({
          ...mentorProfileQueryOptions(sessionVersion),
          staleTime: 0,
        })
        denied = isMentorFeedDenied(profile, null)
      } catch (error) {
        if (axios.isAxiosError(error) && error.response?.status === 401) throw error
        // The feed page renders retry feedback when eligibility could not be checked.
        denied = isMentorFeedDenied(undefined, error)
      }

      if (!isAuthSessionCurrent(sessionVersion)) return false
      if (denied) {
        queryClient.removeQueries({ queryKey: peerLearningQueryKeys.feed(sessionVersion) })
        useToast().warning('Learning Needs Feed is only available to active mentors.')
        return { name: 'peer-learning-requests', replace: true }
      }
    }

    to.meta.authorizedSession = sessionVersion
    return true
  } catch (error: unknown) {
    const status = axios.isAxiosError(error) ? error.response?.status : undefined
    if (!isAuthSessionCurrent(sessionVersion)) {
      if (authSession.value.version === sessionVersion + 1 && authSession.value.expired && status === 401) {
        return isLoginPage ? true : expiredLoginLocation(to.fullPath)
      }
      return false
    }
    if (status === 401 && !isLoginPage && !redirectingAfterExpiry) {
      // A 401 from the API means the token is dead, most often through the
      // 5-hour inactivity timeout. Keep the destination so login returns there.
      redirectingAfterExpiry = true
      clearToken(true)
      return expiredLoginLocation(to.fullPath)
    }
    if (status === 403) clearToken()

    if (isLoginPage) {
      return true;
    }

    return {
      name: "login",
      replace: true,
    };
  }
});

export default router;
