import { createRouter, createWebHistory } from 'vue-router'
import { useAuth } from '@/stores/auth'
import { useWorkspace } from '@/stores/workspace'
import { destination } from './guard'
import { ApiError } from '@/services/api'
const account = () => import('@/pages/AccountPage.vue')
const workspace = () => import('@/pages/WorkspacePage.vue')
const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', component: () => import('@/pages/StatusPage.vue'), meta: { public: true } },
    ...[
      'login',
      'register',
      'verify-email',
      'forgot-password',
      'reset-password',
      'settings/profile',
      'invitations/accept',
      '403',
    ].map((p) => ({ path: '/' + p, component: account })),
    ...[
      'onboarding',
      'workspaces',
      'workspaces/new',
      'w/:workspace',
      'w/:workspace/settings',
      'w/:workspace/settings/members',
      'w/:workspace/settings/invitations',
    ].map((p) => ({ path: '/' + p, component: workspace })),
    {
      path: '/:pathMatch(.*)*',
      component: () => import('@/pages/NotFound.vue'),
      meta: { public: true },
    },
  ],
})
router.beforeEach(async (to) => {
  const auth = useAuth(),
    studio = useWorkspace()
  if (to.meta.public) {
    studio.clear()
    return true
  }
  if (!auth.ready)
    try {
      await auth.restore()
    } catch {
      auth.clear()
      return to.path === '/login' ? true : '/login'
    }
  const next = destination(to.path, auth.user)
  if (next !== true) return next
  if (!to.params.workspace) {
    studio.clear()
    return true
  }
  try {
    await studio.select(String(to.params.workspace))
    if (to.path.endsWith('/members') || to.path.endsWith('/invitations')) {
      if (!studio.current?.permissions.includes('workspace.members.manage')) return '/403'
    } else if (
      to.path.endsWith('/settings') &&
      !studio.current?.permissions.includes('workspace.update')
    )
      return '/403'
    return true
  } catch (e) {
    if (e instanceof ApiError && [401, 419].includes(e.status)) {
      auth.clear()
      return '/login'
    }
    return '/403'
  }
})
export default router
