import { createRouter, createWebHistory } from 'vue-router'
import { useAuth } from '@/stores/auth'
import { useWorkspace } from '@/stores/workspace'
import { destination } from './guard'
import { ApiError } from '@/services/api'

const authPage = () => import('@/pages/auth/AuthPage.vue')
const onboardingPage = () => import('@/pages/workspace/OnboardingPage.vue')
const overviewPage = () => import('@/pages/workspace/WorkspaceOverviewPage.vue')
const workspaceSettingsPage = () => import('@/pages/workspace/WorkspaceSettingsPage.vue')
const membersPage = () => import('@/pages/workspace/MembersPage.vue')
const invitationsPage = () => import('@/pages/workspace/InvitationsPage.vue')
const profileSettingsPage = () => import('@/pages/settings/ProfileSettingsPage.vue')
const appearanceSettingsPage = () => import('@/pages/settings/AppearanceSettingsPage.vue')
const forbiddenPage = () => import('@/pages/errors/ForbiddenPage.vue')
const projectsPortfolioPage = () => import('@/pages/projects/ProjectsPortfolioPage.vue')
const projectCreatePage = () => import('@/pages/projects/ProjectCreatePage.vue')
const projectOverviewPage = () => import('@/pages/projects/ProjectOverviewPage.vue')
const projectPhasesPage = () => import('@/pages/projects/ProjectPhasesPage.vue')
const projectMilestonesPage = () => import('@/pages/projects/ProjectMilestonesPage.vue')
const projectMembersPage = () => import('@/pages/projects/ProjectMembersPage.vue')
const projectActivityPage = () => import('@/pages/projects/ProjectActivityPage.vue')
const projectSettingsPage = () => import('@/pages/projects/ProjectSettingsPage.vue')
const crewDirectoryPage = () => import('@/pages/crew/CrewDirectoryPage.vue')
const crewCreatePage = () => import('@/pages/crew/CrewCreatePage.vue')
const crewProfilePage = () => import('@/pages/crew/CrewProfilePage.vue')
const departmentsPage = () => import('@/pages/crew/DepartmentsPage.vue')
const projectCrewPage = () => import('@/pages/crew/ProjectCrewPage.vue')
const projectTasksBoardPage = () => import('@/pages/tasks/ProjectTasksBoardPage.vue')
const taskDetailPage = () => import('@/pages/tasks/TaskDetailPage.vue')
const taskWorkflowSettingsPage = () => import('@/pages/tasks/TaskWorkflowSettingsPage.vue')
const myTasksPage = () => import('@/pages/tasks/MyTasksPage.vue')
const projectGanttPage = () => import('@/pages/scheduling/ProjectGanttPage.vue')
const projectTimelinePage = () => import('@/pages/scheduling/ProjectTimelinePage.vue')
const productionCalendarPage = () => import('@/pages/scheduling/ProductionCalendarPage.vue')
const scheduleBaselinesPage = () => import('@/pages/scheduling/ScheduleBaselinesPage.vue')
const workingCalendarsPage = () => import('@/pages/scheduling/WorkingCalendarsPage.vue')
const screenplaysPage = () => import('@/pages/preproduction/ScreenplaysPage.vue')
const sceneStripboardPage = () => import('@/pages/preproduction/SceneStripboardPage.vue')
const scriptBreakdownPage = () => import('@/pages/preproduction/ScriptBreakdownPage.vue')
const shotListPage = () => import('@/pages/preproduction/ShotListPage.vue')
const shootingOverviewPage = () => import('@/pages/shooting/ShootingOverviewPage.vue')
const shootingDayDetailPage = () => import('@/pages/shooting/ShootingDayDetailPage.vue')
const financeOverviewPage = () => import('@/pages/finance/FinanceOverviewPage.vue')
const financeExpensesPage = () => import('@/pages/finance/ExpensesPage.vue')
const postProductionOverviewPage = () => import('@/pages/postproduction/PostProductionOverviewPage.vue')
const deliverablesPage = () => import('@/pages/postproduction/DeliverablesPage.vue')
const assetLibraryPage = () => import('@/pages/assets/AssetLibraryPage.vue')
const assetDetailPage = () => import('@/pages/assets/AssetDetailPage.vue')
const storageSettingsPage = () => import('@/pages/assets/StorageSettingsPage.vue')

const devRoutes = import.meta.env.DEV
  ? [
      {
        path: '/dev/design-system',
        component: () => import('@/pages/dev/DesignSystemPage.vue'),
        meta: { public: true, layout: 'public' },
      },
    ]
  : []

const router = createRouter({
  history: createWebHistory(),
  routes: [
    {
      path: '/',
      component: () => import('@/pages/StatusPage.vue'),
      meta: { public: true, layout: 'public' },
    },
    ...['login', 'register', 'verify-email', 'forgot-password', 'reset-password', 'invitations/accept'].map(
      (p) => ({
        path: '/' + p,
        component: authPage,
        meta: { layout: 'auth' },
      }),
    ),
    { path: '/settings/profile', component: profileSettingsPage },
    { path: '/settings/appearance', component: appearanceSettingsPage },
    { path: '/403', component: forbiddenPage },
    ...['onboarding', 'workspaces', 'workspaces/new'].map((p) => ({
      path: '/' + p,
      component: onboardingPage,
    })),
    { path: '/w/:workspace', component: overviewPage },
    { path: '/w/:workspace/settings', component: workspaceSettingsPage },
    { path: '/w/:workspace/settings/members', component: membersPage },
    { path: '/w/:workspace/settings/invitations', component: invitationsPage },
    { path: '/w/:workspace/projects', component: projectsPortfolioPage },
    { path: '/w/:workspace/projects/new', component: projectCreatePage },
    { path: '/w/:workspace/projects/archived', component: projectsPortfolioPage },
    { path: '/w/:workspace/projects/:project', component: projectOverviewPage },
    { path: '/w/:workspace/projects/:project/phases', component: projectPhasesPage },
    { path: '/w/:workspace/projects/:project/milestones', component: projectMilestonesPage },
    { path: '/w/:workspace/projects/:project/members', component: projectMembersPage },
    { path: '/w/:workspace/projects/:project/activity', component: projectActivityPage },
    { path: '/w/:workspace/projects/:project/settings', component: projectSettingsPage },
    { path: '/w/:workspace/projects/:project/crew', component: projectCrewPage },
    { path: '/w/:workspace/projects/:project/tasks', component: projectTasksBoardPage },
    { path: '/w/:workspace/projects/:project/tasks/board', component: projectTasksBoardPage },
    { path: '/w/:workspace/projects/:project/tasks/:task', component: taskDetailPage },
    { path: '/w/:workspace/projects/:project/settings/workflow', component: taskWorkflowSettingsPage },
    { path: '/w/:workspace/projects/:project/timeline', component: projectTimelinePage },
    { path: '/w/:workspace/projects/:project/gantt', component: projectGanttPage },
    { path: '/w/:workspace/projects/:project/baselines', component: scheduleBaselinesPage },
    { path: '/w/:workspace/projects/:project/screenplays', component: screenplaysPage },
    { path: '/w/:workspace/projects/:project/scenes', component: sceneStripboardPage },
    { path: '/w/:workspace/projects/:project/breakdown', component: scriptBreakdownPage },
    { path: '/w/:workspace/projects/:project/shots', component: shotListPage },
    { path: '/w/:workspace/projects/:project/shooting', component: shootingOverviewPage },
    { path: '/w/:workspace/projects/:project/shooting/days/:day', component: shootingDayDetailPage },
    { path: '/w/:workspace/projects/:project/finance', component: financeOverviewPage },
    { path: '/w/:workspace/projects/:project/finance/expenses', component: financeExpensesPage },
    { path: '/w/:workspace/projects/:project/postproduction', component: postProductionOverviewPage },
    { path: '/w/:workspace/projects/:project/postproduction/deliverables', component: deliverablesPage },
    { path: '/w/:workspace/projects/:project/assets', component: assetLibraryPage },
    { path: '/w/:workspace/projects/:project/assets/:asset', component: assetDetailPage },
    { path: '/w/:workspace/storage', component: storageSettingsPage },
    { path: '/w/:workspace/calendar', component: productionCalendarPage },
    { path: '/w/:workspace/settings/working-calendars', component: workingCalendarsPage },
    { path: '/w/:workspace/my-tasks', component: myTasksPage },
    { path: '/w/:workspace/crew', component: crewDirectoryPage },
    { path: '/w/:workspace/crew/new', component: crewCreatePage },
    { path: '/w/:workspace/crew/archived', component: crewDirectoryPage },
    { path: '/w/:workspace/crew/:crew', component: crewProfilePage },
    { path: '/w/:workspace/settings/departments', component: departmentsPage },
    ...devRoutes,
    {
      path: '/:pathMatch(.*)*',
      component: () => import('@/pages/NotFound.vue'),
      meta: { public: true, layout: 'public' },
    },
  ],
})

router.beforeEach(async (to) => {
  const auth = useAuth()
  const studio = useWorkspace()

  if (to.meta.public) {
    studio.clear()
    return true
  }

  if (!auth.ready) {
    try {
      await auth.restore()
    } catch {
      auth.clear()
      return to.path === '/login' ? true : '/login'
    }
  }

  const next = destination(to.path, auth.user)
  if (next !== true) return next

  if (!to.params.workspace) {
    studio.clear()
    return true
  }

  try {
    await studio.select(String(to.params.workspace))
    if (to.path.endsWith('/members') && to.path.includes('/settings/')) {
      if (!studio.current?.permissions.includes('workspace.members.manage')) return '/403'
    } else if (to.path.endsWith('/invitations')) {
      if (!studio.current?.permissions.includes('workspace.members.manage')) return '/403'
    } else if (
      to.path.endsWith('/settings') &&
      !to.path.includes('/projects/') &&
      !studio.current?.permissions.includes('workspace.update')
    ) {
      return '/403'
    } else if (to.path.endsWith('/projects/new')) {
      if (!studio.current?.permissions.includes('projects.create')) return '/403'
    } else if (to.path.includes('/projects/') && to.path.endsWith('/crew')) {
      if (!studio.current?.permissions.includes('projects.view') || !studio.current?.permissions.includes('crew.view')) return '/403'
    } else if (to.path.includes('/projects/') && (to.path.includes('/tasks') || to.path.endsWith('/settings/workflow'))) {
      if (!studio.current?.permissions.includes('projects.view') || !studio.current?.permissions.includes('tasks.view')) return '/403'
    } else if (
      to.path.includes('/projects/') &&
      (to.path.endsWith('/timeline') || to.path.endsWith('/gantt') || to.path.endsWith('/baselines'))
    ) {
      if (!studio.current?.permissions.includes('projects.view') || !studio.current?.permissions.includes('schedules.view')) return '/403'
    } else if (to.path.endsWith('/calendar') || to.path.endsWith('/settings/working-calendars')) {
      if (!studio.current?.permissions.includes('schedules.view')) return '/403'
    } else if (
      to.path.includes('/projects/') &&
      (to.path.endsWith('/screenplays') || to.path.endsWith('/scenes') || to.path.endsWith('/breakdown') || to.path.endsWith('/shots'))
    ) {
      if (!studio.current?.permissions.includes('projects.view') || !studio.current?.permissions.includes('scripts.view')) return '/403'
    } else if (to.path.includes('/projects/') && to.path.includes('/shooting')) {
      if (!studio.current?.permissions.includes('projects.view') || !studio.current?.permissions.includes('shooting.view')) return '/403'
    } else if (to.path.includes('/projects/') && to.path.includes('/finance')) {
      if (!studio.current?.permissions.includes('projects.view') || !studio.current?.permissions.includes('budgets.view')) return '/403'
    } else if (to.path.includes('/projects/') && to.path.includes('/postproduction')) {
      if (!studio.current?.permissions.includes('projects.view') || !studio.current?.permissions.includes('postproduction.view')) return '/403'
    } else if (to.path.includes('/projects/') && to.path.includes('/assets')) {
      if (!studio.current?.permissions.includes('projects.view') || !studio.current?.permissions.includes('assets.view')) return '/403'
    } else if (to.path.endsWith('/storage')) {
      if (!studio.current?.permissions.includes('assets.view')) return '/403'
    } else if (to.path.endsWith('/my-tasks')) {
      if (!studio.current?.permissions.includes('tasks.view')) return '/403'
    } else if (to.path.includes('/projects')) {
      if (!studio.current?.permissions.includes('projects.view')) return '/403'
    } else if (to.path.endsWith('/crew/new')) {
      if (!studio.current?.permissions.includes('crew.manage')) return '/403'
    } else if (to.path.includes('/crew') || to.path.endsWith('/settings/departments')) {
      if (!studio.current?.permissions.includes('crew.view')) return '/403'
    }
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
