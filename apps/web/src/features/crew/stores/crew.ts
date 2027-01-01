import { defineStore } from 'pinia'
import { ref } from 'vue'
import { crewApi } from '../services/crewApi'
import type { CrewPosition, CrewProfile, CrewSummary, Department } from '../types'

export const useCrew = defineStore('crew', () => {
  const activeWorkspaceId = ref<string | null>(null)
  const departments = ref<Department[]>([])
  const positions = ref<CrewPosition[]>([])
  const current = ref<CrewProfile | null>(null)
  const summary = ref<CrewSummary | null>(null)

  function clear() {
    activeWorkspaceId.value = null
    departments.value = []
    positions.value = []
    current.value = null
    summary.value = null
  }

  async function loadCatalog(workspaceId: string) {
    if (activeWorkspaceId.value !== workspaceId) {
      clear()
      activeWorkspaceId.value = workspaceId
    }
    const [depts, pos] = await Promise.all([
      crewApi.listDepartments(workspaceId),
      crewApi.listPositions(workspaceId),
    ])
    if (activeWorkspaceId.value !== workspaceId) return
    departments.value = depts
    positions.value = pos
  }

  async function loadSummary(workspaceId: string) {
    const data = await crewApi.summary(workspaceId)
    if (activeWorkspaceId.value === workspaceId || activeWorkspaceId.value === null) {
      activeWorkspaceId.value = workspaceId
      summary.value = data
    }
    return data
  }

  return {
    activeWorkspaceId,
    departments,
    positions,
    current,
    summary,
    clear,
    loadCatalog,
    loadSummary,
  }
})
