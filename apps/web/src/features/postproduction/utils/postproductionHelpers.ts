export function framesToTimecodeDisplay(frames: number, fpsNominal = 24): string {
  if (!Number.isInteger(frames) || frames < 0 || fpsNominal <= 0) return '00:00:00:00'
  const ff = frames % fpsNominal
  const totalSeconds = Math.floor(frames / fpsNominal)
  const ss = totalSeconds % 60
  const totalMinutes = Math.floor(totalSeconds / 60)
  const mm = totalMinutes % 60
  const hh = Math.floor(totalMinutes / 60)
  return [hh, mm, ss, ff].map((n) => String(n).padStart(2, '0')).join(':')
}

export function postStatusVariant(status: string): 'default' | 'success' | 'warning' | 'destructive' | 'outline' {
  switch (status) {
    case 'approved':
    case 'completed':
    case 'accepted':
    case 'delivered':
    case 'ready_for_delivery':
    case 'passed':
      return 'success'
    case 'submitted_for_review':
    case 'ready_for_qc':
    case 'in_progress':
      return 'warning'
    case 'changes_requested':
    case 'qc_failed':
    case 'failed':
    case 'cancelled':
    case 'returned':
      return 'destructive'
    default:
      return 'outline'
  }
}