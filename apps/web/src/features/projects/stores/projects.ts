import { defineStore } from 'pinia'
import { ref } from 'vue'
import { projectApi } from '../services/projectApi'
import type { PaginationMeta, Project, ProjectFilters, ProjectTag } from '../types'

const VIEW_MODE_KEY = 'cineku:projects:view-mode'

export const useProjects = defineStore('projects', () => {
  const items = ref<Project[]>([])
  const meta = ref<PaginationMeta>({ current_page: 1, last_page: 1, per_page: 12, total: 0 })
  const current = ref<Project | null>(null)
  const tags = ref<ProjectTag[]>([])
  const loadingList = ref(false)
  const loadingCurrent = ref(false)
  const viewMode = ref<'grid' | 'list'>(
    typeof localStorage !== 'undefined' && localStorage.getItem(VIEW_MODE_KEY) === 'list'
      ? 'list'
      : 'grid',
  )

  let listGeneration = 0
  let detailGeneration = 0

  function setViewMode(mode: 'grid' | 'list') {
    viewMode.value = mode
    if (typeof localStorage !== 'undefined') {
      localStorage.setItem(VIEW_MODE_KEY, mode)
    }
  }

  function clear() {
    listGeneration++
    detailGeneration++
    items.value = []
    meta.value = { current_page: 1, last_page: 1, per_page: 12, total: 0 }
    current.value = null
    tags.value = []
    loadingList.value = false
    loadingCurrent.value = false
  }

  async function fetchList(workspaceId: string, filters: ProjectFilters = {}) {
    listGeneration++
    const ticket = listGeneration
    loadingList.value = true
    try {
      const res = await projectApi.list(workspaceId, filters)
      if (ticket === listGeneration) {
        items.value = res.data
        meta.value = res.meta
      }
    } finally {
      if (ticket === listGeneration) {
        loadingList.value = false
      }
    }
  }

  async function fetchProject(workspaceId: string, projectId: string) {
    detailGeneration++
    const ticket = detailGeneration
    loadingCurrent.value = true
    try {
      const project = await projectApi.get(workspaceId, projectId)
      if (ticket === detailGeneration) {
        current.value = project
      }
      return project
    } finally {
      if (ticket === detailGeneration) {
        loadingCurrent.value = false
      }
    }
  }

  async function fetchTags(workspaceId: string) {
    const ticket = listGeneration
    const data = await projectApi.listTags(workspaceId)
    if (ticket === listGeneration) {
      tags.value = data
    }
  }

  return {
    items,
    meta,
    current,
    tags,
    loadingList,
    loadingCurrent,
    viewMode,
    setViewMode,
    clear,
    fetchList,
    fetchProject,
    fetchTags,
  }
})
