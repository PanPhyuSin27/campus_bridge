import { createRouter, createWebHistory } from 'vue-router'
import axios from 'axios'

import AppLayout from '../layouts/AppLayout.vue'
import { authApi } from '../modules/auth/api/authApi'
import { getToken, clearToken } from '../modules/auth/authToken'
import { academicRoutes } from './routes/academic.routes'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),

  routes: [
    // Public Login Route
    {
      path: '/login',
      name: 'login',
      component: () => import('../views/auth/LoginView.vue'),
      meta: {
        title: 'Login',
      },
    },

    // Protected Application Routes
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

        ...academicRoutes,
        
        {
          path: 'peer-learning/requests',
          name: 'peer-learning-requests',
          component: () =>
            import('../features/peer-learning/pages/PeerLearningRequestsPage.vue'),
          meta: { title: 'My Learning Requests' },
        },
      ],
    },

    // Unknown URLs
    {
      path: '/:pathMatch(.*)*',
      redirect: { name: 'home' },
    },
  ],
})

// Global Authentication Guard
router.beforeEach(async (to) => {
  const requiresAuth = to.matched.some(
    (record) => record.meta.requiresAuth === true,
  )

  // Allow public routes
  if (!requiresAuth) {
    return true
  }

  const token = getToken()

  // No token → Redirect to /login
  if (!token) {
    return {
      path: '/login',
      replace: true,
    }
  }

  try {
    // Validate token with Laravel
    const user = await authApi.me()

    // Block suspended or inactive users
    if (user.status !== 'active') {
      clearToken()

      return {
        path: '/login',
        replace: true,
      }
    }

    // Valid token and active account
    return true
  } catch (error) {
    if (
      axios.isAxiosError(error) &&
      [401, 403].includes(error.response?.status ?? 0)
    ) {
      clearToken()
    }

    return {
      path: '/login',
      replace: true,
    }
  }
})

export default router