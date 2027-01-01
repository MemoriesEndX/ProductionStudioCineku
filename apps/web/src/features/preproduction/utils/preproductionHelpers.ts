export function formatDurationSeconds(seconds: number | null | undefined): string {
  if (seconds === null || seconds === undefined || seconds < 0) return '—'
  const mins = Math.floor(seconds / 60)
  const secs = Math.floor(seconds % 60)
  return `${mins}:${String(secs).padStart(2, '0')}`
}

export function intExtLabel(code: string): string {
  switch (code) {
    case 'int':
      return 'INT'
    case 'ext':
      return 'EXT'
    case 'int_ext':
      return 'INT/EXT'
    case 'ext_int':
      return 'EXT/INT'
    default:
      return code.toUpperCase()
  }
}

export function shotStatusVariant(status: string): 'success' | 'warning' | 'destructive' | 'info' | 'outline' {
  switch (status) {
    case 'approved':
      return 'success'
    case 'in_review':
      return 'info'
    case 'revision_requested':
      return 'warning'
    case 'archived':
      return 'destructive'
    default:
      return 'outline'
  }
}
