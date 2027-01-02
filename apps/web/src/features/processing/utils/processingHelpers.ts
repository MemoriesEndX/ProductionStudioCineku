import type { ProcessingStatus } from '../types'

/**
 * Formats exact rational frame rate without silently rounding (e.g. 24000/1001).
 */
export function formatRationalFps(num: number | null | undefined, den: number | null | undefined): string {
  if (!num || !den || den <= 0) return '—'
  if (den === 1) return `${num} fps`
  const approx = (num / den).toFixed(3)
  return `${num}/${den} (${approx} fps)`
}

export function formatDurationMs(ms: number | null | undefined): string {
  if (ms === null || ms === undefined || ms < 0) return '—'
  const totalSec = Math.floor(ms / 1000)
  const h = Math.floor(totalSec / 3600)
  const m = Math.floor((totalSec % 3600) / 60)
  const s = totalSec % 60
  if (h > 0) return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`
  return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`
}

export function formatDerivedBytes(bytes: number | null | undefined): string {
  if (!bytes || bytes <= 0) return '0 B'
  const units = ['B', 'KiB', 'MiB', 'GiB', 'TiB']
  let v = bytes
  let i = 0
  while (v >= 1024 && i < units.length - 1) {
    v /= 1024
    i++
  }
  return `${i === 0 ? v : v.toFixed(2)} ${units[i]}`
}

export function isTerminalStatus(status: ProcessingStatus): boolean {
  return status === 'succeeded' || status === 'failed' || status === 'cancelled'
}

export function statusBadgeVariant(status: ProcessingStatus): 'default' | 'secondary' | 'destructive' | 'outline' {
  switch (status) {
    case 'succeeded':
      return 'default'
    case 'failed':
      return 'destructive'
    case 'cancelled':
      return 'outline'
    default:
      return 'secondary'
  }
}
