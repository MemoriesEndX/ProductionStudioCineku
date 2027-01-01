import { describe, expect, it } from 'vitest'
import { shootingDayVariant, takeResultLabel, takeResultVariant } from './shootingHelpers'

describe('shootingHelpers', () => {
  it('maps take result labels to industry OK/NG/HOLD terms', () => {
    expect(takeResultLabel('good')).toBe('OK')
    expect(takeResultLabel('no_good')).toBe('NG')
    expect(takeResultLabel('hold')).toBe('HOLD')
    expect(takeResultLabel('pending')).toBe('PENDING')
  })

  it('maps take results and shooting day statuses to accessible badge variants', () => {
    expect(takeResultVariant('good')).toBe('success')
    expect(takeResultVariant('no_good')).toBe('destructive')
    expect(shootingDayVariant('wrapped')).toBe('success')
    expect(shootingDayVariant('draft')).toBe('outline')
  })
})
