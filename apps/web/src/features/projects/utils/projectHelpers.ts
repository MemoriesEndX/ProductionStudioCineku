import type {
  MilestoneStatus,
  ProjectFilters,
  ProjectStatus,
  TagColor,
} from '../types'

export function calculateMilestoneProgress(total: number, completed: number): {
  total: number
  completed: number
  percentage: number
} {
  if (total <= 0) {
    return { total: 0, completed: 0, percentage: 0 }
  }
  const safeCompleted = Math.max(0, Math.min(completed, total))
  return {
    total,
    completed: safeCompleted,
    percentage: Math.round((safeCompleted / total) * 100),
  }
}

export function isMilestoneOverdue(
  dueDate: string | null | undefined,
  status: MilestoneStatus,
  referenceDate?: string,
): boolean {
  if (!dueDate || status === 'completed' || status === 'cancelled') {
    return false
  }
  const today = referenceDate ?? new Date().toISOString().slice(0, 10)
  return dueDate < today
}

export function getProjectInitials(title: string): string {
  const words = title
    .trim()
    .split(/\s+/)
    .filter(Boolean)
  if (words.length === 0) return 'CK'
  if (words.length === 1) return words[0].slice(0, 2).toUpperCase()
  return (words[0][0] + words[1][0]).toUpperCase()
}

const ACCENTS = [
  'from-violet-600/20 via-indigo-600/10 to-transparent border-violet-500/25',
  'from-sky-600/20 via-cyan-600/10 to-transparent border-sky-500/25',
  'from-amber-600/20 via-orange-600/10 to-transparent border-amber-500/25',
  'from-emerald-600/20 via-teal-600/10 to-transparent border-emerald-500/25',
  'from-rose-600/20 via-pink-600/10 to-transparent border-rose-500/25',
]

export function getProjectAccentClass(seed: string): string {
  let hash = 0
  for (let i = 0; i < seed.length; i++) {
    hash = (hash * 31 + seed.charCodeAt(i)) >>> 0
  }
  return ACCENTS[hash % ACCENTS.length]
}

export function serializeProjectFilters(filters: ProjectFilters): Record<string, string | number | boolean> {
  const params: Record<string, string | number | boolean> = {}
  if (filters.search?.trim()) params.search = filters.search.trim()
  if (filters.project_type) params.project_type = filters.project_type
  if (filters.status) params.status = filters.status
  if (filters.lifecycle_stage) params.lifecycle_stage = filters.lifecycle_stage
  if (filters.tag_id) params.tag_id = filters.tag_id
  if (filters.archived) params.archived = 1
  if (filters.member_only) params.member_only = 1
  if (filters.sort) params.sort = filters.sort
  if (filters.direction) params.direction = filters.direction
  if (filters.page && filters.page > 1) params.page = filters.page
  if (filters.per_page) params.per_page = filters.per_page
  return params
}

export function getAllowedStatusTransitions(status: ProjectStatus): ProjectStatus[] {
  const map: Record<ProjectStatus, ProjectStatus[]> = {
    draft: ['active', 'on_hold', 'cancelled'],
    active: ['on_hold', 'completed', 'cancelled'],
    on_hold: ['active', 'completed', 'cancelled'],
    completed: ['active'],
    cancelled: ['draft', 'active'],
    archived: [],
  }
  return map[status] ?? []
}

export const TAG_COLOR_CLASSES: Record<TagColor, string> = {
  slate: 'bg-slate-500/15 text-slate-700 dark:text-slate-300 border-slate-500/30',
  violet: 'bg-violet-500/15 text-violet-700 dark:text-violet-300 border-violet-500/30',
  indigo: 'bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border-indigo-500/30',
  blue: 'bg-blue-500/15 text-blue-700 dark:text-blue-300 border-blue-500/30',
  emerald: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-500/30',
  amber: 'bg-amber-500/15 text-amber-800 dark:text-amber-300 border-amber-500/30',
  rose: 'bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-500/30',
  cyan: 'bg-cyan-500/15 text-cyan-700 dark:text-cyan-300 border-cyan-500/30',
}
