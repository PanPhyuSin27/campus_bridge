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

      meta: { requiresAuth: true },
      children: [
        {
          path: '',
          name: 'home',
          component: () =>
            import('../views/student/DashboardView.vue'),
          meta: {
            title: 'Dashboard',
          },
        },
        {
          path: 'dashboard',
          name: 'student-dashboard',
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
        {
          path: 'peer-learning/feed',
          name: 'learning-needs-feed',
          component: () =>
            import('../features/peer-learning/pages/LearningNeedsFeedPage.vue'),
          meta: { title: 'Learning Needs Feed' },
        },
        {
          path: 'study-materials',
          name: 'study-materials',
          component: () =>
            import('../features/study-materials/pages/StudyMaterialsPage.vue'),
          meta: { title: 'Study Materials' },
        },
        {
          path: 'study-materials/my-uploads',
          name: 'my-uploads',
          component: () =>
            import('../features/study-materials/pages/MyUploadsPage.vue'),
          meta: { title: 'My Uploads' },
        },
        {
          path: 'study-materials/bookmarks',
          name: 'bookmarked-materials',
          component: () =>
            import('../features/study-materials/pages/BookmarkedMaterialsPage.vue'),
          meta: { title: 'Bookmarked Materials' },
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

// AUTHENTICATION AND AUTHORIZATION GUARD
router.beforeEach(async (to) => {
  const isLoginPage = to.name === 'login'

  const requiresAuth = to.matched.some(
    (record) => record.meta.requiresAuth === true,
  )

  const isAdminRoute = to.matched.some(
    (record) => record.meta.requiresAdmin === true,
  )

  if (!requiresAuth && !isLoginPage) {
    return true
  }

  const token = getToken()

  if (!token) {
    return isLoginPage
      ? true
      : { name: 'login', replace: true }
  }

  try {
    const user = await authApi.me()

    const validRole =
      user.role === 'admin' || user.role === 'student'

    if (user.status !== 'active' || !validRole) {
      clearToken()

      return isLoginPage
        ? true
        : { name: 'login', replace: true }
    }

    const dashboard =
      user.role === 'admin'
        ? '/admin/dashboard'
        : '/dashboard'

    // Already authenticated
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
  } catch (error) {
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

router.beforeEach((to) => {
  if (to.meta.requiresAuth && !getToken()) {
    return {
      name: 'login',
      query: { redirect: to.fullPath },
    }
  }
})

export default router

