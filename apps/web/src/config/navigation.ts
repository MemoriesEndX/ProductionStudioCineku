import type { Component } from 'vue'
import {
  LayoutDashboard,
  FolderKanban,
  CheckSquare,
  CalendarDays,
  Users,
  Building2,
  FileText,
  Clapperboard,
  CalendarClock,
  ClipboardList,
  Wallet,
  Receipt,
  Film,
  HardDrive,
  BarChart3,
  Settings,
  UserPlus,
  Mail,
  UserCircle,
  Palette,
} from 'lucide-vue-next'

export type NavGroupId = 'workspace' | 'production' | 'management' | 'settings'

export interface NavItem {
  id: string
  labelKey: string
  icon: Component
  group: NavGroupId
  to?: (workspaceId?: string) => string
  permission?: string
  requiresWorkspace?: boolean
  planned?: boolean
  plannedPhase?: string
}

export interface NavGroup {
  id: NavGroupId
  labelKey: string
  items: NavItem[]
}

export const NAVIGATION_ITEMS: NavItem[] = [
  // WORKSPACE
  {
    id: 'overview',
    labelKey: 'nav.overview',
    icon: LayoutDashboard,
    group: 'workspace',
    requiresWorkspace: true,
    to: (workspaceId) => `/w/${workspaceId}`,
  },
  {
    id: 'projects',
    labelKey: 'nav.projects',
    icon: FolderKanban,
    group: 'workspace',
    requiresWorkspace: true,
    permission: 'projects.view',
    to: (workspaceId) => `/w/${workspaceId}/projects`,
  },
  {
    id: 'my-tasks',
    labelKey: 'nav.myTasks',
    icon: CheckSquare,
    group: 'workspace',
    requiresWorkspace: true,
    permission: 'tasks.view',
    to: (workspaceId) => `/w/${workspaceId}/my-tasks`,
  },
  {
    id: 'calendar',
    labelKey: 'nav.calendar',
    icon: CalendarDays,
    group: 'workspace',
    requiresWorkspace: true,
    permission: 'schedules.view',
    to: (workspaceId) => `/w/${workspaceId}/calendar`,
  },

  // PRODUCTION
  {
    id: 'crew',
    labelKey: 'nav.crew',
    icon: Users,
    group: 'production',
    requiresWorkspace: true,
    permission: 'crew.view',
    to: (workspaceId) => `/w/${workspaceId}/crew`,
  },
  {
    id: 'departments',
    labelKey: 'nav.departments',
    icon: Building2,
    group: 'production',
    requiresWorkspace: true,
    permission: 'crew.view',
    to: (workspaceId) => `/w/${workspaceId}/settings/departments`,
  },
  {
    id: 'script-breakdown',
    labelKey: 'nav.scriptBreakdown',
    icon: FileText,
    group: 'production',
    requiresWorkspace: true,
    planned: true,
    plannedPhase: 'Phase 9',
  },
  {
    id: 'shot-list',
    labelKey: 'nav.shotList',
    icon: Clapperboard,
    group: 'production',
    requiresWorkspace: true,
    planned: true,
    plannedPhase: 'Phase 9',
  },
  {
    id: 'shooting-schedule',
    labelKey: 'nav.shootingSchedule',
    icon: CalendarClock,
    group: 'production',
    requiresWorkspace: true,
    planned: true,
    plannedPhase: 'Phase 10',
  },
  {
    id: 'call-sheets',
    labelKey: 'nav.callSheets',
    icon: ClipboardList,
    group: 'production',
    requiresWorkspace: true,
    planned: true,
    plannedPhase: 'Phase 10',
  },

  // MANAGEMENT
  {
    id: 'budget',
    labelKey: 'nav.budget',
    icon: Wallet,
    group: 'management',
    requiresWorkspace: true,
    planned: true,
    plannedPhase: 'Phase 11',
  },
  {
    id: 'expenses',
    labelKey: 'nav.expenses',
    icon: Receipt,
    group: 'management',
    requiresWorkspace: true,
    planned: true,
    plannedPhase: 'Phase 11',
  },
  {
    id: 'post-production',
    labelKey: 'nav.postProduction',
    icon: Film,
    group: 'management',
    requiresWorkspace: true,
    planned: true,
    plannedPhase: 'Phase 12',
  },
  {
    id: 'assets',
    labelKey: 'nav.assets',
    icon: HardDrive,
    group: 'management',
    requiresWorkspace: true,
    planned: true,
    plannedPhase: 'Phase 13',
  },
  {
    id: 'reports',
    labelKey: 'nav.reports',
    icon: BarChart3,
    group: 'management',
    requiresWorkspace: true,
    planned: true,
    plannedPhase: 'Phase 15',
  },

  // SETTINGS
  {
    id: 'workspace-settings',
    labelKey: 'nav.workspaceSettings',
    icon: Settings,
    group: 'settings',
    requiresWorkspace: true,
    permission: 'workspace.update',
    to: (workspaceId) => `/w/${workspaceId}/settings`,
  },
  {
    id: 'members',
    labelKey: 'nav.members',
    icon: UserPlus,
    group: 'settings',
    requiresWorkspace: true,
    permission: 'workspace.members.manage',
    to: (workspaceId) => `/w/${workspaceId}/settings/members`,
  },
  {
    id: 'invitations',
    labelKey: 'nav.invitations',
    icon: Mail,
    group: 'settings',
    requiresWorkspace: true,
    permission: 'workspace.members.manage',
    to: (workspaceId) => `/w/${workspaceId}/settings/invitations`,
  },
  {
    id: 'profile',
    labelKey: 'nav.profile',
    icon: UserCircle,
    group: 'settings',
    to: () => '/settings/profile',
  },
  {
    id: 'appearance',
    labelKey: 'nav.appearance',
    icon: Palette,
    group: 'settings',
    to: () => '/settings/appearance',
  },
]

const GROUP_ORDER: { id: NavGroupId; labelKey: string }[] = [
  { id: 'workspace', labelKey: 'nav.groups.workspace' },
  { id: 'production', labelKey: 'nav.groups.production' },
  { id: 'management', labelKey: 'nav.groups.management' },
  { id: 'settings', labelKey: 'nav.groups.settings' },
]

export function getVisibleNavigation(options: {
  workspaceId?: string
  can: (permission: string) => boolean
  includePlanned?: boolean
}): NavGroup[] {
  const { workspaceId, can, includePlanned = true } = options

  return GROUP_ORDER.map((group) => {
    const items = NAVIGATION_ITEMS.filter((item) => {
      if (item.group !== group.id) return false
      if (item.requiresWorkspace && !workspaceId) return false
      if (item.planned && !includePlanned) return false
      if (item.permission && !can(item.permission)) return false
      return true
    })
    return {
      ...group,
      items,
    }
  }).filter((group) => group.items.length > 0)
}
