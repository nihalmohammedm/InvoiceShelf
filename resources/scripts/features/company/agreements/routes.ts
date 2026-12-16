import type { RouteRecordRaw } from 'vue-router'

const agreementRoutes: RouteRecordRaw[] = [
  {
    path: 'agreements',
    name: 'agreements.index',
    component: () => import('./views/AgreementIndexView.vue'),
    meta: { requiresAuth: true, ability: 'view-agreement' },
  },
  {
    path: 'agreements/create',
    name: 'agreements.create',
    component: () => import('./views/AgreementCreateView.vue'),
    meta: { requiresAuth: true, ability: 'create-agreement' },
  },
  {
    path: 'agreements/templates',
    name: 'agreements.templates',
    component: () => import('./views/AgreementTemplatesView.vue'),
    meta: { requiresAuth: true, ability: 'view-agreement' },
  },
  {
    path: 'agreements/:id/edit',
    name: 'agreements.edit',
    component: () => import('./views/AgreementCreateView.vue'),
    meta: { requiresAuth: true, ability: 'edit-agreement' },
  },
  {
    path: 'agreements/:id/view',
    name: 'agreements.view',
    component: () => import('./views/AgreementDetailView.vue'),
    meta: { requiresAuth: true, ability: 'view-agreement' },
  },
]

export default agreementRoutes
