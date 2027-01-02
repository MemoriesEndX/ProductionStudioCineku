import { describe, expect, it } from 'vitest'
import { assetLifecycleBadge, computePercent, extractExtension, formatBytesIec, validateUploadFile } from './assetHelpers'

describe('assetHelpers', () => {
  it('formats bytes using binary IEC units', () => {
    expect(formatBytesIec(0)).toBe('0 B')
    expect(formatBytesIec(512)).toBe('512 B')
    expect(formatBytesIec(1024)).toBe('1.00 KiB')
    expect(formatBytesIec(1048576)).toBe('1.00 MiB')
    expect(formatBytesIec(1073741824)).toBe('1.00 GiB')
  })

  it('validates allowed, blocked, and unsafe filenames', () => {
    expect(validateUploadFile('slate.png', 1024)).toBeNull()
    expect(validateUploadFile('clip.mp4', 5000)).toBeNull()
    expect(validateUploadFile('xss.svg', 100)).toBe('extension_blocked')
    expect(validateUploadFile('shell.php', 100)).toBe('extension_blocked')
    expect(validateUploadFile('../secret.txt', 100)).toBe('unsafe_filename')
    expect(validateUploadFile('README', 100)).toBe('extension_required')
    expect(extractExtension('Shot_01.MOV')).toBe('mov')
  })

  it('computes bounded upload progress percentages and badge variants', () => {
    expect(computePercent(0, 100)).toBe(0)
    expect(computePercent(50, 100)).toBe(50)
    expect(computePercent(150, 100)).toBe(100)
    expect(computePercent(10, 0)).toBe(0)
    expect(assetLifecycleBadge('active')).toBe('success')
    expect(assetLifecycleBadge('archived')).toBe('warning')
    expect(assetLifecycleBadge('purge_failed')).toBe('destructive')
  })
})
