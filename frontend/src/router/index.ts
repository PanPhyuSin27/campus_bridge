import { createRouter, createWebHistory } from 'vue-router'
import AppLayout from '../layouts/AppLayout.vue'
import { getToken } from '../modules/auth/authToken'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),

  routes: [
    // Authentication
    {
      path: '/login',
      name: 'login',
      component: () => import('../views/auth/LoginView.vue'),
      meta: {
        title: 'Login',
      },
    },

    // Student Application
    {
      path: '/',
      component: AppLayout,
      meta: { requiresAuth: true },
      children: [
        {
          path: '',
          name: 'home',
          component: () => import('../views/student/DashboardView.vue'),
          meta: {
            title: 'Dashboard',
          },
        },
        {
          path: 'peer-learning/requests',
          name: 'peer-learning-requests',
          component: () =>
            import('../features/peer-learning/pages/PeerLearningRequestsPage.vue'),
          meta: { title: 'My Learning Requests' },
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
  ],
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
