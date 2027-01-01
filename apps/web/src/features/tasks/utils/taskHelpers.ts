import type { TaskPriority } from '../types'

export function priorityBadgeVariant(priority: TaskPriority): 'default' | 'info' | 'warning' | 'destructive' {
  switch (priority) {
    case 'urgent':
      return 'destructive'
    case 'high':
      return 'warning'
    case 'medium':
      return 'info'
    default:
      return 'default'
  }
}

export function progressPercent(done: number | null | undefined, total: number | null | undefined): number {
  if (!total || total <= 0) return 0
  return Math.min(100, Math.round(((done ?? 0) / total) * 100))
}

export function assigneeInitials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean)
  if (parts.length === 0) return '?'
  if (parts.length === 1) return parts[0]!.slice(0, 2).toUpperCase()
  return `${parts[0]![0] ?? ''}${parts[1]![0] ?? ''}`.toUpperCase()
}
