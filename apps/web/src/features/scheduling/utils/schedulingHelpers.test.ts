import { describe, expect, it } from 'vitest'
import { addDaysIso, computeBarPosition, daysBetween, monthBounds } from './schedulingHelpers'

describe('schedulingHelpers', () => {
  it('computes calendar day differences and adds days accurately across leap years', () => {
    expect(daysBetween('2028-02-28', '2028-03-01')).toBe(2)
    expect(addDaysIso('2028-02-28', 1)).toBe('2028-02-29')
    expect(addDaysIso('2028-02-28', 2)).toBe('2028-03-01')
  })

  it('computes percentage bar bounds clamped to timeline window', () => {
    const pos = computeBarPosition('2027-01-01', 10, '2027-01-03', '2027-01-05')
    expect(pos).toEqual({ leftPct: 20, widthPct: 30 })
    expect(computeBarPosition('2027-01-01', 10, null, '2027-01-05')).toBeNull()
  })

  it('returns UTC month start and end bounds', () => {
    expect(monthBounds(2028, 1)).toEqual({ start: '2028-02-01', end: '2028-02-29' })
  })
})
