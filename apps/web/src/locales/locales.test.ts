import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

function findDuplicateJsonKeys(source: string): string[] {
  const duplicates: string[] = []
  let i = 0
  const n = source.length

  function skipWhitespace() {
    while (i < n && /\s/.test(source[i]!)) i++
  }

  function readString(): string {
    let start = ++i
    let out = ''
    while (i < n) {
      const ch = source[i]!
      if (ch === '\\') {
        out += source.slice(start, i) + source[i + 1]!
        i += 2
        start = i
        continue
      }
      if (ch === '"') {
        out += source.slice(start, i)
        i++
        return out
      }
      i++
    }
    throw new Error('Unterminated JSON string')
  }

  function parseValue(path: string) {
    skipWhitespace()
    const ch = source[i]
    if (ch === '{') {
      i++
      skipWhitespace()
      const seen = new Set<string>()
      if (source[i] === '}') {
        i++
        return
      }
      while (i < n) {
        skipWhitespace()
        const key = readString()
        const fullPath = path ? `${path}.${key}` : key
        if (seen.has(key)) duplicates.push(fullPath)
        seen.add(key)
        skipWhitespace()
        if (source[i] !== ':') throw new Error(`Expected ':' after ${fullPath}`)
        i++
        parseValue(fullPath)
        skipWhitespace()
        if (source[i] === ',') {
          i++
          continue
        }
        if (source[i] === '}') {
          i++
          return
        }
        throw new Error(`Expected ',' or '}' in ${path || 'root'}`)
      }
    } else if (ch === '[') {
      i++
      skipWhitespace()
      if (source[i] === ']') {
        i++
        return
      }
      let idx = 0
      while (i < n) {
        parseValue(`${path}[${idx++}]`)
        skipWhitespace()
        if (source[i] === ',') {
          i++
          continue
        }
        if (source[i] === ']') {
          i++
          return
        }
        throw new Error(`Expected ',' or ']' in ${path}`)
      }
    } else if (ch === '"') {
      readString()
    } else {
      while (i < n && !/[\s,}\]]/.test(source[i]!)) i++
    }
  }

  parseValue('')
  return duplicates
}

function flattenKeys(obj: Record<string, unknown>, prefix = ''): string[] {
  const keys: string[] = []
  for (const [k, v] of Object.entries(obj)) {
    const full = prefix ? `${prefix}.${k}` : k
    if (v && typeof v === 'object' && !Array.isArray(v)) {
      keys.push(...flattenKeys(v as Record<string, unknown>, full))
    } else {
      keys.push(full)
    }
  }
  return keys.sort()
}

describe('locale integrity', () => {
  const idRaw = readFileSync(resolve(__dirname, 'id-ID.json'), 'utf8')
  const enRaw = readFileSync(resolve(__dirname, 'en-US.json'), 'utf8')

  it('contains no duplicate JSON keys at any nesting level', () => {
    expect(findDuplicateJsonKeys(idRaw)).toEqual([])
    expect(findDuplicateJsonKeys(enRaw)).toEqual([])
  })

  it('keeps identical translation keys between id-ID and en-US', () => {
    const idKeys = flattenKeys(JSON.parse(idRaw) as Record<string, unknown>)
    const enKeys = flattenKeys(JSON.parse(enRaw) as Record<string, unknown>)
    expect(idKeys).toEqual(enKeys)
  })
})
