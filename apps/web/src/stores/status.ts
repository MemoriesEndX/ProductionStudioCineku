import { defineStore } from 'pinia'
import { ref } from 'vue'
import { api } from '@/services/api'
import type { Envelope, Health, Version } from '@/types/api'

export function connection(h: Health) {
  if (h?.status === 'degraded') return 'degraded'
  return h?.status === 'ok' && h.checks?.postgres === true && h.checks?.redis === true
    ? 'connected' : 'offline'
}

export const useStatus = defineStore('status', () => {
  const state = ref('checking')
  const version = ref('—')
  async function refresh() {
    state.value = 'checking'
    version.value = '—'
    const [health, release] = await Promise.allSettled([
      api.get<Envelope<Health>>('/health', { validateStatus: s => s === 200 || s === 503 }),
      api.get<Envelope<Version>>('/version'),
    ])
    state.value = health.status === 'fulfilled' ? connection(health.value.data?.data) : 'offline'
    if (release.status === 'fulfilled') version.value = release.value.data?.data?.version || '—'
  }
  return { state, version, refresh }
})
