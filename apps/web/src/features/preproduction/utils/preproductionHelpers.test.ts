import { describe, expect, it } from 'vitest'
import { formatDurationSeconds, intExtLabel, shotStatusVariant } from './preproductionHelpers'

describe('preproductionHelpers', () => {
  it('formats shot durations as mm:ss', () => {
    expect(formatDurationSeconds(null)).toBe('—')
    expect(formatDurationSeconds(12)).toBe('0:12')
    expect(formatDurationSeconds(125)).toBe('2:05')
  })

  it('maps INT/EXT codes cleanly', () => {
    expect(intExtLabel('int')).toBe('INT')
    expect(intExtLabel('int_ext')).toBe('INT/EXT')
  })

  it('maps shot approval statuses to accessible badge variants', () => {
    expect(shotStatusVariant('approved')).toBe('success')
    expect(shotStatusVariant('revision_requested')).toBe('warning')
    expect(shotStatusVariant('draft')).toBe('outline')
  })
})
