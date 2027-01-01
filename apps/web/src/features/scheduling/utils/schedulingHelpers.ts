export function daysBetween(startIso: string, endIso: string): number {
  const s = new Date(`${startIso}T00:00:00Z`).getTime()
  const e = new Date(`${endIso}T00:00:00Z`).getTime()
  return Math.round((e - s) / 86_400_000)
}

export function addDaysIso(dateIso: string, days: number): string {
  const d = new Date(`${dateIso}T00:00:00Z`)
  d.setUTCDate(d.getUTCDate() + days)
  return d.toISOString().slice(0, 10)
}

export function computeBarPosition(
  rangeStart: string,
  totalDays: number,
  barStart: string | null,
  barEnd: string | null,
): { leftPct: number; widthPct: number } | null {
  if (!barStart || !barEnd || totalDays <= 0) return null
  const startOffset = daysBetween(rangeStart, barStart)
  const duration = Math.max(1, daysBetween(barStart, barEnd) + 1)
  const clampedStart = Math.max(0, startOffset)
  const clampedEnd = Math.min(totalDays, startOffset + duration)
  if (clampedEnd <= clampedStart) return null
  return {
    leftPct: Number(((clampedStart / totalDays) * 100).toFixed(2)),
    widthPct: Number((((clampedEnd - clampedStart) / totalDays) * 100).toFixed(2)),
  }
}

export function monthBounds(year: number, monthIndexZeroBased: number): { start: string; end: string } {
  const first = new Date(Date.UTC(year, monthIndexZeroBased, 1))
  const last = new Date(Date.UTC(year, monthIndexZeroBased + 1, 0))
  return {
    start: first.toISOString().slice(0, 10),
    end: last.toISOString().slice(0, 10),
  }
}
