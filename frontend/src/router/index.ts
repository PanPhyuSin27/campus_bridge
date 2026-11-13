


import { createRouter, createWebHistory } from 'vue-router'
import axios from 'axios'

import AppLayout from '../layouts/AppLayout.vue'
import AdminLayout from '../layouts/AdminLayout.vue'

import { authApi } from '../modules/auth/api/authApi'
import { getToken, clearToken } from '../modules/auth/authToken'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),

  routes: [
    // =========================================
    // PUBLIC ROUTES
    // =========================================
    {
      path: '/login',
      name: 'login',
      component: () => import('../views/auth/LoginView.vue'),
      meta: {
        title: 'Login',
      },
    },

    // =========================================
    // STUDENT ROUTES
    // =========================================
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
      ],
    },

    // =========================================
    // ADMIN ROUTES
    // =========================================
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
            import('../features/admin/pages/AdminDashboardView.vue'),
          meta: {
            title: 'Admin Dashboard',
          },
        },
        {
          path: 'students',
          name: 'admin-students',
          component: () =>
            import('../features/admin/pages/AdminStudentsView.vue'),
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
        },
      ],
    },

    // =========================================
    // UNKNOWN ROUTES
    // =========================================
    {
      path: '/:pathMatch(.*)*',
      redirect: '/',
    },
  ],
})

// =============================================
// GLOBAL AUTHENTICATION & AUTHORIZATION GUARD
// =============================================

router.beforeEach(async (to) => {
  const isLoginPage = to.name === 'login'

  const requiresAuth = to.matched.some(
    (record) => record.meta.requiresAuth === true,
  )

  const isAdminRoute = to.matched.some(
    (record) => record.meta.requiresAdmin === true,
  )

  // 1. Allow other public routes
  if (!requiresAuth && !isLoginPage) {
    return true
  }

  // 2. Check authentication token
  const token = getToken()

  if (!token) {
    return isLoginPage
      ? true
      : {
          name: 'login',
          replace: true,
        }
  }

  try {
    // 3. Verify authenticated user with backend
    const user = await authApi.me()

    // 4. Check account status and role
    const validRole =
      user.role === 'admin' || user.role === 'student'

    if (user.status !== 'active' || !validRole) {
      clearToken()

      return isLoginPage
        ? true
        : {
            name: 'login',
            replace: true,
          }
    }

    // 5. Determine the correct dashboard
    const dashboard =
      user.role === 'admin'
        ? '/admin/dashboard'
        : '/dashboard'

    // 6. Authenticated users cannot return to login
    if (isLoginPage) {
      return {
        path: dashboard,
        replace: true,
      }
    }

    // 7. Protect admin routes from students
    if (isAdminRoute && user.role !== 'admin') {
      return {
        path: '/dashboard',
        replace: true,
      }
    }

    // 8. Keep admins inside the admin area
    if (user.role === 'admin' && !isAdminRoute) {
      return {
        path: '/admin/dashboard',
        replace: true,
      }
    }

    // 9. Allow navigation
    return true

  } catch (error) {
    // Invalidate token on authentication failure
    if (
      axios.isAxiosError(error) &&
      [401, 403].includes(error.response?.status ?? 0)
    ) {
      clearToken()
    }

    // Prevent redirect loop when login page is requested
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