import type { RouteRecordRaw } from 'vue-router'

const projectRoutes: RouteRecordRaw[] = [
  {
    path: 'projects',
    name: 'projects.index',
    component: () => import('./views/ProjectIndexView.vue'),
    meta: { requiresAuth: true, ability: 'view-project' },
  },
  {
    path: 'projects/create',
    name: 'projects.create',
    component: () => import('./views/ProjectCreateView.vue'),
    meta: { requiresAuth: true, ability: 'create-project' },
  },
  {
    path: 'projects/:id/edit',
    name: 'projects.edit',
    component: () => import('./views/ProjectCreateView.vue'),
    meta: { requiresAuth: true, ability: 'edit-project' },
  },
  {
    path: 'projects/:id/view',
    name: 'projects.view',
    component: () => import('./views/ProjectDetailView.vue'),
    meta: { requiresAuth: true, ability: 'view-project' },
  },
]

export default projectRoutes
