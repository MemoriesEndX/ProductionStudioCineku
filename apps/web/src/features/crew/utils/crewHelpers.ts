import type { AssignmentStatus, AvailabilityStatus, ContractStatus, RateUnit } from '../types'

export function crewInitials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean)
  if (parts.length === 0) return 'CR'
  if (parts.length === 1) return parts[0]!.slice(0, 2).toUpperCase()
  return `${parts[0]![0] ?? ''}${parts[1]![0] ?? ''}`.toUpperCase()
}

export function formatMoney(amount: string | number | null | undefined, currency = 'IDR', locale = 'id-ID'): string {
  if (amount === null || amount === undefined || amount === '') return '—'
  const num = typeof amount === 'string' ? Number(amount) : amount
  if (Number.isNaN(num)) return '—'
  return new Intl.NumberFormat(locale, {
    style: 'currency',
    currency,
    maximumFractionDigits: 2,
  }).format(num)
}

export function assignmentBadgeVariant(status: AssignmentStatus): 'default' | 'destructive' | 'outline' | 'success' | 'warning' | 'info' {
  switch (status) {
    case 'confirmed':
    case 'completed':
      return 'success'
    case 'in_progress':
      return 'info'
    case 'pending_confirmation':
    case 'contacted':
      return 'warning'
    case 'declined':
    case 'cancelled':
      return 'destructive'
    default:
      return 'default'
  }
}

export function availabilityBadgeVariant(status: AvailabilityStatus): 'success' | 'warning' | 'destructive' {
  switch (status) {
    case 'available':
      return 'success'
    case 'tentative':
      return 'warning'
    case 'unavailable':
      return 'destructive'
  }
}

export function contractBadgeVariant(status: ContractStatus): 'default' | 'destructive' | 'success' | 'warning' | 'info' {
  switch (status) {
    case 'signed':
      return 'success'
    case 'sent':
    case 'under_review':
      return 'warning'
    case 'expired':
    case 'terminated':
    case 'cancelled':
      return 'destructive'
    default:
      return 'default'
  }
}

export function rateUnitLabelKey(unit: RateUnit): string {
  return `crew.rateUnits.${unit}`
}
