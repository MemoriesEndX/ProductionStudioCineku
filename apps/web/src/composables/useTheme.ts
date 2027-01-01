import { ref, watchEffect } from 'vue'

export function useTheme() {
  const dark = ref(localStorage.getItem('theme') !== 'light')
  watchEffect(() => {
    document.documentElement.classList.toggle('dark', dark.value)
    localStorage.setItem('theme', dark.value ? 'dark' : 'light')
  })
  return { dark }
}
