import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { applyThemeToDocument, useTheme } from './useTheme'

describe('useTheme', () => {
  const storage = new Map<string, string>()
  const classSet = new Set<string>()
  const origLocalStorage = globalThis.localStorage
  const origDocument = globalThis.document

  beforeEach(() => {
    storage.clear()
    classSet.clear()
    globalThis.localStorage = {
      getItem: (k: string) => storage.get(k) ?? null,
      setItem: (k: string, v: string) => storage.set(k, v),
      removeItem: (k: string) => storage.delete(k),
      clear: () => storage.clear(),
    } as unknown as Storage
    globalThis.document = {
      documentElement: {
        classList: {
          toggle: (cls: string, force?: boolean) => {
            if (force) classSet.add(cls)
            else classSet.delete(cls)
            return force ?? false
          },
          contains: (cls: string) => classSet.has(cls),
        },
        style: {},
      },
      querySelector: () => null,
    } as unknown as Document
  })

  afterEach(() => {
    globalThis.localStorage = origLocalStorage
    globalThis.document = origDocument
  })

  it('defaults to dark mode when no preference is stored', () => {
    const { mode, resolvedTheme, dark } = useTheme()
    expect(mode.value).toBe('dark')
    expect(resolvedTheme.value).toBe('dark')
    expect(dark.value).toBe(true)
  })

  it('persists theme changes to localStorage and toggles html.dark', () => {
    const { setTheme, resolvedTheme } = useTheme()
    setTheme('light')
    expect(localStorage.getItem('cineku:theme')).toBe('light')
    expect(resolvedTheme.value).toBe('light')
    expect(document.documentElement.classList.contains('dark')).toBe(false)

    setTheme('dark')
    expect(localStorage.getItem('cineku:theme')).toBe('dark')
    expect(resolvedTheme.value).toBe('dark')
    expect(document.documentElement.classList.contains('dark')).toBe(true)
  })

  it('resolves system mode according to OS preference', () => {
    expect(applyThemeToDocument('system', false)).toBe('light')
    expect(document.documentElement.classList.contains('dark')).toBe(false)
    expect(applyThemeToDocument('system', true)).toBe('dark')
    expect(document.documentElement.classList.contains('dark')).toBe(true)
  })

  it('toggles between dark and light', () => {
    const { setTheme, toggleTheme, resolvedTheme } = useTheme()
    setTheme('dark')
    vi.fn()
    toggleTheme()
    expect(resolvedTheme.value).toBe('light')
    toggleTheme()
    expect(resolvedTheme.value).toBe('dark')
  })
})
