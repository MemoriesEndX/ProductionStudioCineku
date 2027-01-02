export const BLOCKED_EXTENSIONS = new Set([
  'html', 'htm', 'xhtml', 'svg', 'svgz', 'js', 'mjs', 'cjs', 'php', 'phtml',
  'exe', 'dll', 'bat', 'cmd', 'sh', 'bash', 'ps1', 'vbs', 'jar', 'py', 'rb',
  'pl', 'go', 'bin', 'msi', 'app', 'dmg', 'iso', 'zip', 'rar', '7z', 'tar', 'gz',
])

export const ALLOWED_EXTENSIONS = new Set([
  'mp4', 'mov', 'webm', 'mkv', 'mxf',
  'wav', 'mp3', 'aac', 'flac', 'm4a',
  'jpg', 'jpeg', 'png', 'webp', 'tif', 'tiff', 'exr',
  'pdf', 'txt', 'fountain', 'fdx', 'csv',
  'srt', 'vtt',
])

export const ASSET_CATEGORIES = [
  'camera_footage', 'audio_recording', 'production_still', 'reference_image',
  'storyboard', 'screenplay', 'production_document', 'call_sheet', 'contract_document',
  'editing_output', 'vfx_output', 'sound_output', 'color_grading_output',
  'subtitle', 'master', 'promotional_material', 'other',
] as const

/**
 * Formats byte counts using binary IEC units (KiB, MiB, GiB, TiB).
 * Never confuses decimal GB with binary GiB.
 */
export function formatBytesIec(bytes: number | null | undefined): string {
  if (bytes === null || bytes === undefined || !Number.isFinite(bytes) || bytes < 0) {
    return '0 B'
  }
  if (bytes < 1024) return `${Math.floor(bytes)} B`
  const units = ['KiB', 'MiB', 'GiB', 'TiB']
  let value = bytes / 1024
  let idx = 0
  while (value >= 1024 && idx < units.length - 1) {
    value /= 1024
    idx += 1
  }
  return `${value.toFixed(value >= 100 ? 0 : value >= 10 ? 1 : 2)} ${units[idx]}`
}

export function extractExtension(filename: string): string {
  const clean = filename.trim()
  const dot = clean.lastIndexOf('.')
  if (dot <= 0 || dot === clean.length - 1) return ''
  return clean.slice(dot + 1).toLowerCase()
}

export function validateUploadFile(filename: string, size: number, maxBytes = 5 * 1024 * 1024 * 1024): string | null {
  if (!filename.trim()) return 'filename_required'
  if (filename.includes('..') || /%2e%2e|%2f|%5c/i.test(filename)) return 'unsafe_filename'
  if (size < 0 || size > maxBytes) return 'file_too_large'
  const ext = extractExtension(filename)
  if (!ext) return 'extension_required'
  if (BLOCKED_EXTENSIONS.has(ext)) return 'extension_blocked'
  if (!ALLOWED_EXTENSIONS.has(ext)) return 'extension_unsupported'
  return null
}

export function computePercent(loaded: number, total: number): number {
  if (total <= 0) return 0
  return Math.min(100, Math.max(0, Math.round((loaded / total) * 100)))
}

export function assetLifecycleBadge(state: string): 'default' | 'success' | 'warning' | 'destructive' | 'info' | 'primary' | 'outline' {
  switch (state) {
    case 'active':
      return 'success'
    case 'archived':
    case 'trashed':
      return 'warning'
    case 'purged':
    case 'purge_failed':
      return 'destructive'
    default:
      return 'outline'
  }
}
