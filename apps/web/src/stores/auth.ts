import { defineStore } from 'pinia'
import { ref } from 'vue'
import { api, ApiError, csrf } from '@/services/api'
import { useWorkspace } from './workspace'
export interface Account {
  id: number
  name: string
  email: string
  verified: boolean
  workspace_id: string | null
  profile: { locale: string; timezone: string; bio: string | null } | null
}
export const useAuth = defineStore('auth', () => {
  const user = ref<Account | null>(null),
    ready = ref(false)
  const studio = useWorkspace()
  function clear() {
    user.value = null
    studio.clear()
    ready.value = true
  }
  async function restore() {
    try {
      user.value = (await api.get('/auth/me')).data.data
      ready.value = true
    } catch (e) {
      if (e instanceof ApiError && [401, 419].includes(e.status)) clear()
      else throw e
    }
  }
  async function signIn(path: 'login' | 'register', fields: Record<string, string>) {
    await csrf()
    const result = await api.post('/auth/' + path, fields)
    clear()
    user.value = result.data.data
  }
  async function logout() {
    await api.post('/auth/logout')
    clear()
  }
  return { user, ready, clear, restore, signIn, logout }
})
