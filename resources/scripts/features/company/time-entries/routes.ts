import type { RouteRecordRaw } from 'vue-router'

const timeEntryRoutes: RouteRecordRaw[] = [
  {
    path: 'time',
    name: 'time-entries.index',
    component: () => import('./views/TimeEntryIndexView.vue'),
    meta: { requiresAuth: true, ability: 'view-time-entry' },
  },
]

export default timeEntryRoutes
