import { describe, expect, it } from 'vitest'
import {
  formatDerivedBytes,
  formatDurationMs,
  formatRationalFps,
  isTerminalStatus,
} from './processingHelpers'

describe('processingHelpers', () => {
  it('preserves exact rational frame rates', () => {
    expect(formatRationalFps(24000, 1001)).toBe('24000/1001 (23.976 fps)')
    expect(formatRationalFps(24, 1)).toBe('24 fps')
    expect(formatRationalFps(null, 1)).toBe('—')
  })

  it('formats durations cleanly', () => {
    expect(formatDurationMs(10000)).toBe('00:10')
    expect(formatDurationMs(3661000)).toBe('01:01:01')
    expect(formatDurationMs(null)).toBe('—')
  })

  it('formats binary bytes', () => {
    expect(formatDerivedBytes(0)).toBe('0 B')
    expect(formatDerivedBytes(1024)).toBe('1.00 KiB')
    expect(formatDerivedBytes(5 * 1024 * 1024)).toBe('5.00 MiB')
  })

  it('identifies terminal statuses accurately', () => {
    expect(isTerminalStatus('succeeded')).toBe(true)
    expect(isTerminalStatus('failed')).toBe(true)
    expect(isTerminalStatus('cancelled')).toBe(true)
    expect(isTerminalStatus('running')).toBe(false)
    expect(isTerminalStatus('queued')).toBe(false)
  })
})
