import { describe, expect, it } from 'vitest'
import { financeStatusVariant, formatMoneyDisplay, utilizationWidth } from './financeHelpers'

describe('financeHelpers', () => {
  it('formats exact decimal strings without floating-point coercion', () => {
    expect(formatMoneyDisplay('250000000.00', 'IDR', 'id-ID')).toBe('Rp250.000.000')
    expect(formatMoneyDisplay('70000000.50', 'IDR', 'id-ID')).toBe('Rp70.000.000,50')
    expect(formatMoneyDisplay('-1500.00', 'IDR', 'id-ID')).toBe('-Rp1.500')
    expect(formatMoneyDisplay('1234.56', 'USD', 'en-US')).toBe('USD 1,234.56')
    expect(formatMoneyDisplay(null)).toBe('—')
  })

  it('maps financial statuses and utilization widths safely', () => {
    expect(financeStatusVariant('approved')).toBe('success')
    expect(financeStatusVariant('submitted')).toBe('warning')
    expect(financeStatusVariant('rejected')).toBe('destructive')
    expect(financeStatusVariant('superseded')).toBe('outline')
    expect(utilizationWidth(null)).toBe('0%')
    expect(utilizationWidth('72.0')).toBe('72%')
    expect(utilizationWidth('125.0')).toBe('100%')
  })
})