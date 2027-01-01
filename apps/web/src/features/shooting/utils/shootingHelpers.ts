export function takeResultLabel(result: string): string {
  switch (result) {
    case 'good':
      return 'OK'
    case 'no_good':
      return 'NG'
    case 'hold':
      return 'HOLD'
    default:
      return 'PENDING'
  }
}

export function takeResultVariant(result: string): 'success' | 'destructive' | 'warning' | 'outline' {
  switch (result) {
    case 'good':
      return 'success'
    case 'no_good':
      return 'destructive'
    case 'hold':
      return 'warning'
    default:
      return 'outline'
  }
}

export function shootingDayVariant(status: string): 'success' | 'warning' | 'destructive' | 'outline' {
  switch (status) {
    case 'wrapped':
      return 'success'
    case 'in_progress':
    case 'confirmed':
      return 'warning'
    case 'cancelled':
      return 'destructive'
    default:
      return 'outline'
  }
}
