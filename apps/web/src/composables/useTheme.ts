import { computed, getCurrentInstance, onMounted, onUnmounted, ref, watchEffect } from 'vue'

export type ThemeMode = 'dark' | 'light' | 'system'

const STORAGE_KEY = 'cineku:theme'
const LEGACY_KEY = 'theme'

function readStoredTheme(): ThemeMode {
  if (typeof window === 'undefined') return 'dark'
  const raw = localStorage.getItem(STORAGE_KEY) || localStorage.getItem(LEGACY_KEY)
  if (raw === 'dark' || raw === 'light' || raw === 'system') return raw
  return 'dark'
}

function getSystemPrefersDark(): boolean {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') return true
  return window.matchMedia('(prefers-color-scheme: dark)').matches
}

const mode = ref<ThemeMode>(readStoredTheme())
const systemDark = ref<boolean>(getSystemPrefersDark())
let listenerCount = 0
let mediaQuery: MediaQueryList | null = null

function handleSystemChange(event: MediaQueryListEvent) {
  systemDark.value = event.matches
}

export function applyThemeToDocument(themeMode: ThemeMode, prefersDark: boolean): 'dark' | 'light' {
  const resolved = themeMode === 'system' ? (prefersDark ? 'dark' : 'light') : themeMode
  if (typeof document !== 'undefined') {
    const isDark = resolved === 'dark'
    document.documentElement.classList.toggle('dark', isDark)
    document.documentElement.style.colorScheme = resolved
    const meta = document.querySelector('meta[name="theme-color"]')
    if (meta) meta.setAttribute('content', isDark ? '#101114' : '#F8F9FC')
  }
  return resolved
}

export function useTheme() {
  const resolvedTheme = computed<'dark' | 'light'>(() =>
    mode.value === 'system' ? (systemDark.value ? 'dark' : 'light') : mode.value,
  )

  const dark = computed<boolean>({
    get: () => resolvedTheme.value === 'dark',
    set: (value: boolean) => {
      setTheme(value ? 'dark' : 'light')
    },
  })

  function setTheme(next: ThemeMode) {
    mode.value = next
    if (typeof localStorage !== 'undefined') {
      localStorage.setItem(STORAGE_KEY, next)
      localStorage.setItem(LEGACY_KEY, next)
    }
    applyThemeToDocument(next, systemDark.value)
  }

  function toggleTheme() {
    setTheme(resolvedTheme.value === 'dark' ? 'light' : 'dark')
  }

  watchEffect(() => {
    applyThemeToDocument(mode.value, systemDark.value)
  })

  if (getCurrentInstance()) {
    onMounted(() => {
      listenerCount++
      if (listenerCount === 1 && typeof window !== 'undefined' && typeof window.matchMedia === 'function') {
        mediaQuery = window.matchMedia('(prefers-color-scheme: dark)')
        systemDark.value = mediaQuery.matches
        mediaQuery.addEventListener('change', handleSystemChange)
      }
    })

    onUnmounted(() => {
      listenerCount = Math.max(0, listenerCount - 1)
      if (listenerCount === 0 && mediaQuery) {
        mediaQuery.removeEventListener('change', handleSystemChange)
        mediaQuery = null
      }
    })
  }

  return {
    mode,
    resolvedTheme,
    dark,
    setTheme,
    toggleTheme,
  }
}
