import { defineStore } from 'pinia'
import { ref } from 'vue'
import { api } from '@/services/api'

export interface Summary {
  id: string
  name: string
  slug: string
  status?: string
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
  const current = ref<Workspace | null>(null)
  const list = ref<Summary[]>([])
  const loadingList = ref(false)
  let generation = 0

  function clear() {
    generation++
    current.value = null
    list.value = []
    loadingList.value = false
  }

  async function load() {
    generation++
    const ticket = generation
    loadingList.value = true
    try {
      const result = await api.get('/workspaces')
      if (ticket === generation) {
        list.value = result.data.data
      }
    } finally {
      if (ticket === generation) {
        loadingList.value = false
      }
    }
  }

  async function select(id: string) {
    generation++
    current.value = null
    const ticket = generation
    const result = await api.post('/workspaces/' + encodeURIComponent(id) + '/switch')
    if (ticket === generation) {
      current.value = result.data.data
    }
  }

  return { current, list, loadingList, load, select, clear }
})
