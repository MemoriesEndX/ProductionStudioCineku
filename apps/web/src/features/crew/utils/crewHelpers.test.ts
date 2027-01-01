import { describe, expect, it } from 'vitest'
import {
  assignmentBadgeVariant,
  availabilityBadgeVariant,
  contractBadgeVariant,
  crewInitials,
  formatMoney,
} from './crewHelpers'

describe('crewHelpers', () => {
  it('computes deterministic initials', () => {
    expect(crewInitials('Budi Sinematografer')).toBe('BS')
    expect(crewInitials('Siti')).toBe('SI')
    expect(crewInitials('   ')).toBe('CR')
  })

  it('formats monetary amounts safely with locale and currency', () => {
    expect(formatMoney(2500000, 'IDR', 'id-ID')).toContain('2.500.000')
    expect(formatMoney(null, 'IDR', 'id-ID')).toBe('—')
    expect(formatMoney('not-a-number', 'IDR', 'id-ID')).toBe('—')
  })

  it('maps statuses to semantic badge variants', () => {
    expect(assignmentBadgeVariant('confirmed')).toBe('success')
    expect(assignmentBadgeVariant('cancelled')).toBe('destructive')
    expect(availabilityBadgeVariant('unavailable')).toBe('destructive')
    expect(contractBadgeVariant('signed')).toBe('success')
  })
})
