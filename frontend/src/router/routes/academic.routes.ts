import type { RouteRecordRaw } from 'vue-router'

export const academicRoutes: RouteRecordRaw[] = [
  {
    path: 'academic/academic-years',
    name: 'academic-years',
    component: () =>
      import('../../views/admin/academic/AcademicYearsView.vue'),
    meta: {
      title: 'Academic Years',
      requiresAuth: true,
    },
  },
]
