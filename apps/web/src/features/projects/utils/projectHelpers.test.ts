import { describe, expect, it } from 'vitest'
import {
  calculateMilestoneProgress,
  getAllowedStatusTransitions,
  getProjectInitials,
  isMilestoneOverdue,
  serializeProjectFilters,
} from './projectHelpers'

describe('projectHelpers', () => {
  it('calculates milestone progress accurately and handles empty milestones', () => {
    expect(calculateMilestoneProgress(0, 0)).toEqual({ total: 0, completed: 0, percentage: 0 })
    expect(calculateMilestoneProgress(4, 3)).toEqual({ total: 4, completed: 3, percentage: 75 })
    expect(calculateMilestoneProgress(2, 5)).toEqual({ total: 2, completed: 2, percentage: 100 })
  })

  it('derives overdue state from due date, status, and reference date', () => {
    expect(isMilestoneOverdue('2027-01-01', 'pending', '2027-01-02')).toBe(true)
    expect(isMilestoneOverdue('2027-01-01', 'completed', '2027-01-02')).toBe(false)
    expect(isMilestoneOverdue('2027-01-01', 'cancelled', '2027-01-02')).toBe(false)
    expect(isMilestoneOverdue('2027-01-05', 'in_progress', '2027-01-02')).toBe(false)
  })

  it('generates deterministic project initials', () => {
    expect(getProjectInitials('Senja di Pelabuhan')).toBe('SD')
    expect(getProjectInitials('Solstice')).toBe('SO')
    expect(getProjectInitials('   ')).toBe('CK')
  })

  it('serializes only active project filters', () => {
    expect(
      serializeProjectFilters({
        search: '  Senja ',
        project_type: 'feature_film',
        status: '',
        archived: true,
        page: 1,
      }),
    ).toEqual({
      search: 'Senja',
      project_type: 'feature_film',
      archived: 1,
    })
  })

  it('returns allowed operational status transitions', () => {
    expect(getAllowedStatusTransitions('draft')).toEqual(['active', 'on_hold', 'cancelled'])
    expect(getAllowedStatusTransitions('archived')).toEqual([])
  })
})
