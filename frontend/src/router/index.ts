
import { createRouter, createWebHistory } from 'vue-router'
import axios from 'axios'

import AppLayout from '../layouts/AppLayout.vue'
import AdminLayout from '../layouts/AdminLayout.vue'

import { authApi } from '../modules/auth/api/authApi'
import { getToken, clearToken } from '../modules/auth/authToken'



const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),

  routes: [
    // PUBLIC ROUTES
    {
      path: '/login',
      name: 'login',
      component: () => import('../views/auth/LoginView.vue'),
      meta: {
        title: 'Login',
      },
    },

    // STUDENT ROUTES
    {
      path: '/',
      component: AppLayout,
      meta: {
        requiresAuth: true,
      },

      children: [
        {
          path: '',
          redirect: { name: 'home' },
        },
        {
          path: 'dashboard',
          name: 'home',
          component: () =>
            import('../views/student/DashboardView.vue'),
          meta: {
            title: 'Dashboard',
          },
        },

        // ACADEMIC ROUTES
        

        // PEER LEARNING ROUTES
        {
          path: 'peer-learning/requests',
          name: 'peer-learning-requests',
          component: () =>
            import(
              '../features/peer-learning/pages/PeerLearningRequestsPage.vue'
            ),
          meta: {
            title: 'My Learning Requests',
          },
        },
        {
          path: 'peer-learning/feed',
          name: 'learning-needs-feed',
          component: () =>
            import(
              '../features/peer-learning/pages/LearningNeedsFeedPage.vue'
            ),
          meta: {
            title: 'Learning Needs Feed',
          },
        },
        {
          path: 'peer-learning/mentors',
          name: 'find-mentors',
          component: () =>
            import(
              '../features/mentor-discovery/pages/FindMentorsPage.vue'
            ),
          meta: {
            title: 'Find Mentors',
          },
        },
        {
          path: 'peer-learning/mentor',
          name: 'mentor-center',
          component: () =>
            import('../features/mentor/pages/MentorCenterPage.vue'),
          meta: {
            title: 'Mentor Center',
          },
        },

        // STUDY MATERIAL ROUTES
        {
          path: 'study-materials',
          name: 'study-materials',
          component: () =>
            import(
              '../features/study-materials/pages/StudyMaterialsPage.vue'
            ),
          meta: {
            title: 'Study Materials',
          },
        },
        {
          path: 'study-materials/my-uploads',
          name: 'my-uploads',
          component: () =>
            import(
              '../features/study-materials/pages/MyUploadsPage.vue'
            ),
          meta: {
            title: 'My Uploads',
          },
        },
        {
          path: 'study-materials/bookmarks',
          name: 'bookmarked-materials',
          component: () =>
            import(
              '../features/study-materials/pages/BookmarkedMaterialsPage.vue'
            ),
          meta: {
            title: 'Bookmarked Materials',
          },
        },
      ],
    },

    // ADMIN ROUTES
    {
      path: '/admin',
      component: AdminLayout,
      meta: {
        requiresAuth: true,
        requiresAdmin: true,
      },

      children: [
        {
          path: '',
          redirect: { name: 'admin-dashboard' },
        },
        {
          path: 'dashboard',
          name: 'admin-dashboard',
          component: () =>
            import(
              '../features/admin/pages/AdminDashboardView.vue'
            ),
          meta: {
            title: 'Admin Dashboard',
          },
        },
        {
          path: 'students',
          name: 'admin-students',
          component: () =>
            import(
              '../features/admin/pages/AdminStudentsView.vue'
            ),
          meta: {
            title: 'Student Management',
          },
        },
        {
          path: 'academics',
          name: 'admin-academics',
          component: () =>
            import(
              '../features/admin/pages/AdminAcademicManagementView.vue'
            ),
          meta: {
            title: 'Academic Management',
          },
        },
      ],
    },

    // UNKNOWN ROUTES
    {
      path: '/:pathMatch(.*)*',
      redirect: '/',
    },
  ],
})

// GLOBAL AUTHENTICATION AND AUTHORIZATION GUARD
router.beforeEach(async (to) => {
  const isLoginPage = to.name === 'login'

  const requiresAuth = to.matched.some(
    (record) => record.meta.requiresAuth === true,
  )

  const isAdminRoute = to.matched.some(
    (record) => record.meta.requiresAdmin === true,
  )

  // Allow public routes
  if (!requiresAuth && !isLoginPage) {
    return true
  }

  const token = getToken()

  // No token
  if (!token) {
    return isLoginPage
      ? true
      : {
          name: 'login',
          query: { redirect: to.fullPath },
          replace: true,
        }
  }

  try {
    // Validate token with Laravel
    const user = await authApi.me()

    // Validate account status and role
    const validRole =
      user.role === 'admin' || user.role === 'student'

    if (user.status !== 'active' || !validRole) {
      clearToken()

      return {
        name: 'login',
        replace: true,
      }
    }

    // Determine dashboard according to role
    const dashboard =
      user.role === 'admin'
        ? '/admin/dashboard'
        : '/dashboard'

    // Already authenticated users cannot access login
    if (isLoginPage) {
      return {
        path: dashboard,
        replace: true,
      }
    }

    // Students cannot access admin routes
    if (isAdminRoute && user.role !== 'admin') {
      return {
        path: '/dashboard',
        replace: true,
      }
    }

    // Admins use the admin area
    if (user.role === 'admin' && !isAdminRoute) {
      return {
        path: '/admin/dashboard',
        replace: true,
      }
    }

    return true
  } catch (error: unknown) {
    if (
      axios.isAxiosError(error) &&
      [401, 403].includes(error.response?.status ?? 0)
    ) {
      clearToken()
    }

    if (isLoginPage) {
      return true
    }

    return {
      name: 'login',
      replace: true,
    }
  }
})

export default router
