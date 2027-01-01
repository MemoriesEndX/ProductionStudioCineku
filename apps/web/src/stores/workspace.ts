import { defineStore } from 'pinia'
import { ref } from 'vue'
import { api } from '@/services/api'
export interface Summary {
  id: string
  name: string
  slug: string
}
export interface Workspace extends Summary {
  owner: boolean
  membership_id: string
  description: string | null
  locale: string
  timezone: string
  default_currency: string
  permissions: string[]
  settings: { week_start: number; allow_invitations: boolean }
}
export const useWorkspace = defineStore('workspace', () => {
  const current = ref<Workspace | null>(null),
    list = ref<Summary[]>([])
  let generation = 0
  function clear() {
    generation++
    current.value = null
    list.value = []
  }
  async function load() {
    clear()
    const ticket = generation
    const result = await api.get('/workspaces')
    if (ticket === generation) list.value = result.data.data
  }
  async function select(id: string) {
    clear()
    const ticket = generation
    const result = await api.post('/workspaces/' + encodeURIComponent(id) + '/switch')
    if (ticket === generation) current.value = result.data.data
  }
  return { current, list, load, select, clear }
})
