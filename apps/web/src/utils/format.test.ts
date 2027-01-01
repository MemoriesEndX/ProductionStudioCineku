import { describe, expect, it } from 'vitest'
import { formatCurrency, formatDate, formatNumber, getInitials } from './format'

describe('format utilities', () => {
  it('generates initials safely', () => {
    expect(getInitials('Sutradara Indie')).toBe('SI')
    expect(getInitials('CineKU')).toBe('CI')
    expect(getInitials('')).toBe('CK')
  })

  it('formats currency and numbers using Intl', () => {
    const idr = formatCurrency(1500000, 'IDR', 'id-ID')
    expect(idr).toContain('1.500.000')
    expect(formatNumber(12345, 'en-US')).toBe('12,345')
  })

  it('formats dates and handles invalid values gracefully', () => {
    expect(formatDate(null)).toBe('—')
    expect(formatDate('not-a-date')).toBe('—')
    expect(formatDate('2027-01-01T08:00:00Z', 'en-US', 'Asia/Jakarta')).toContain('2027')
  })
})
