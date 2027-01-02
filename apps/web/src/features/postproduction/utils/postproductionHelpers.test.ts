import { describe, expect, it } from 'vitest'
import { framesToTimecodeDisplay, postStatusVariant } from './postproductionHelpers'

describe('postproductionHelpers', () => {
  it('converts frame indexes to exact non-drop-frame timecodes', () => {
    expect(framesToTimecodeDisplay(240, 24)).toBe('00:00:10:00')
    expect(framesToTimecodeDisplay(1440, 24)).toBe('00:01:00:00')
    expect(framesToTimecodeDisplay(250, 25)).toBe('00:00:10:00')
    expect(framesToTimecodeDisplay(1500, 25)).toBe('00:01:00:00')
  })

  it('maps post-production statuses to valid Badge variants', () => {
    expect(postStatusVariant('approved')).toBe('success')
    expect(postStatusVariant('qc_failed')).toBe('destructive')
    expect(postStatusVariant('submitted_for_review')).toBe('warning')
    expect(postStatusVariant('planned')).toBe('outline')
  })
})