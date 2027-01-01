export function formatDate(
  value: string | number | Date | null | undefined,
  locale = 'id-ID',
  timeZone = 'Asia/Jakarta',
  options: Intl.DateTimeFormatOptions = { dateStyle: 'medium' },
): string {
  if (!value) return '—'
  const date = value instanceof Date ? value : new Date(value)
  if (Number.isNaN(date.getTime())) return '—'
  try {
    return new Intl.DateTimeFormat(locale, { ...options, timeZone }).format(date)
  } catch {
    return new Intl.DateTimeFormat(locale, options).format(date)
  }
}

export function formatDateTime(
  value: string | number | Date | null | undefined,
  locale = 'id-ID',
  timeZone = 'Asia/Jakarta',
): string {
  return formatDate(value, locale, timeZone, {
    dateStyle: 'medium',
    timeStyle: 'short',
  })
}

export function formatNumber(value: number, locale = 'id-ID'): string {
  return new Intl.NumberFormat(locale).format(value)
}

export function formatCurrency(
  amount: number,
  currency = 'IDR',
  locale = 'id-ID',
): string {
  try {
    return new Intl.NumberFormat(locale, {
      style: 'currency',
      currency,
      maximumFractionDigits: currency === 'IDR' ? 0 : 2,
    }).format(amount)
  } catch {
    return `${currency} ${formatNumber(amount, locale)}`
  }
}

export function getInitials(name: string | null | undefined, fallback = 'CK'): string {
  if (!name) return fallback
  const parts = name.trim().split(/\s+/).filter(Boolean)
  if (!parts.length) return fallback
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase()
  return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase()
}
