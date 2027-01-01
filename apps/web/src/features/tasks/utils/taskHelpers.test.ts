import { describe, expect, it } from 'vitest'
import { assigneeInitials, priorityBadgeVariant, progressPercent } from './taskHelpers'

describe('taskHelpers', () => {
  it('maps priorities to semantic badge variants', () => {
    expect(priorityBadgeVariant('urgent')).toBe('destructive')
    expect(priorityBadgeVariant('high')).toBe('warning')
    expect(priorityBadgeVariant('medium')).toBe('info')
    expect(priorityBadgeVariant('none')).toBe('default')
  })

  it('computes safe progress percentages', () => {
    expect(progressPercent(0, 0)).toBe(0)
    expect(progressPercent(2, 4)).toBe(50)
    expect(progressPercent(5, 4)).toBe(100)
  })

  it('computes deterministic assignee initials', () => {
    expect(assigneeInitials('Sutradara Film')).toBe('SF')
    expect(assigneeInitials('Budi')).toBe('BU')
    expect(assigneeInitials('')).toBe('?')
  })
})
