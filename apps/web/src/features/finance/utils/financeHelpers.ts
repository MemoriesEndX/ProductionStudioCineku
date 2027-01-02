/**
 * Display-only helpers for Phase 11 Production Finance.
 * Authoritative monetary calculations always run on the Laravel backend (bcmath).
 */
export function formatMoneyDisplay(amount: string | null | undefined, currency = 'IDR', locale = 'id-ID'): string {
  if (amount === null || amount === undefined || amount === '') return '—'
  const negative = amount.trim().startsWith('-')
  const clean = negative ? amount.trim().slice(1) : amount.trim()
  const [intPart = '0', fracPart = '00'] = clean.split('.')
  const grouped = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, locale === 'id-ID' ? '.' : ',')
  const decSep = locale === 'id-ID' ? ',' : '.'
  const decimals = fracPart.padEnd(2, '0').slice(0, 2)
  const prefix = currency === 'IDR' ? 'Rp' : `${currency} `
  const formatted = decimals === '00' && currency === 'IDR' ? `${prefix}${grouped}` : `${prefix}${grouped}${decSep}${decimals}`
  return negative ? `-${formatted}` : formatted
}

export function financeStatusVariant(status: string): 'default' | 'success' | 'warning' | 'destructive' | 'outline' {
  switch (status) {
    case 'approved':
    case 'recognized':
    case 'reconciled':
    case 'active':
      return 'success'
    case 'submitted':
    case 'partially_consumed':
      return 'warning'
    case 'rejected':
    case 'cancelled':
      return 'destructive'
    case 'superseded':
    case 'archived':
    case 'closed':
    case 'released':
    case 'fully_consumed':
      return 'outline'
    default:
      return 'default'
  }
}

export function utilizationWidth(percent: string | null | undefined): string {
  if (!percent) return '0%'
  const val = Number.parseFloat(percent)
  if (!Number.isFinite(val) || val <= 0) return '0%'
  return `${Math.min(100, val)}%`
}