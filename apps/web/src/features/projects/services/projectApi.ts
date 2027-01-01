import { api } from '@/services/api'
import type {
  PaginatedResponse,
  ProductionPhase,
  Project,
  ProjectActivity,
  ProjectCandidate,
  ProjectFilters,
  ProjectMember,
  ProjectMilestone,
  ProjectSetting,
  ProjectStatusHistory,
  ProjectSummary,
  ProjectTag,
  TagColor,
} from '../types'
import { serializeProjectFilters } from '../utils/projectHelpers'

function wsBase(workspaceId: string): string {
  return `/workspaces/${encodeURIComponent(workspaceId)}`
}

function projectBase(workspaceId: string, projectId: string): string {
  return `${wsBase(workspaceId)}/projects/${encodeURIComponent(projectId)}`
}

export const projectApi = {
  async list(workspaceId: string, filters: ProjectFilters = {}): Promise<PaginatedResponse<Project>> {
    const res = await api.get(`${wsBase(workspaceId)}/projects`, {
      params: serializeProjectFilters(filters),
    })
    return res.data
  },

  async summary(workspaceId: string): Promise<ProjectSummary> {
    const res = await api.get(`${wsBase(workspaceId)}/projects/summary`)
    return res.data.data
  },

  async create(
    workspaceId: string,
    payload: Record<string, unknown>,
    idempotencyKey?: string,
  ): Promise<Project> {
    const headers = idempotencyKey ? { 'Idempotency-Key': idempotencyKey } : undefined
    const res = await api.post(`${wsBase(workspaceId)}/projects`, payload, { headers })
    return res.data.data
  },

  async get(workspaceId: string, projectId: string): Promise<Project> {
    const res = await api.get(projectBase(workspaceId, projectId))
    return res.data.data
  },

  async update(
    workspaceId: string,
    projectId: string,
    payload: Record<string, unknown>,
  ): Promise<Project> {
    const res = await api.patch(projectBase(workspaceId, projectId), payload)
    return res.data.data
  },

  async transition(
    workspaceId: string,
    projectId: string,
    payload: { status?: string; lifecycle_stage?: string; reason?: string },
  ): Promise<Project> {
    const res = await api.post(`${projectBase(workspaceId, projectId)}/transition`, payload)
    return res.data.data
  },

  async archive(workspaceId: string, projectId: string): Promise<Project> {
    const res = await api.post(`${projectBase(workspaceId, projectId)}/archive`)
    return res.data.data
  },

  async restore(workspaceId: string, projectId: string): Promise<Project> {
    const res = await api.post(`${projectBase(workspaceId, projectId)}/restore`)
    return res.data.data
  },

  async getSettings(workspaceId: string, projectId: string): Promise<ProjectSetting> {
    const res = await api.get(`${projectBase(workspaceId, projectId)}/settings`)
    return res.data.data
  },

  async updateSettings(
    workspaceId: string,
    projectId: string,
    payload: { frame_rate?: number; aspect_ratio?: string },
  ): Promise<ProjectSetting> {
    const res = await api.patch(`${projectBase(workspaceId, projectId)}/settings`, payload)
    return res.data.data
  },

  async listMembers(
    workspaceId: string,
    projectId: string,
    params: { search?: string; page?: number } = {},
  ): Promise<PaginatedResponse<ProjectMember>> {
    const res = await api.get(`${projectBase(workspaceId, projectId)}/members`, { params })
    return res.data
  },

  async listCandidates(workspaceId: string, projectId: string): Promise<ProjectCandidate[]> {
    const res = await api.get(`${projectBase(workspaceId, projectId)}/members/candidates`)
    return res.data.data
  },

  async addMember(
    workspaceId: string,
    projectId: string,
    payload: { workspace_member_id: string; responsibility: string },
  ): Promise<ProjectMember> {
    const res = await api.post(`${projectBase(workspaceId, projectId)}/members`, payload)
    return res.data.data
  },

  async updateMember(
    workspaceId: string,
    projectId: string,
    memberId: string,
    payload: { responsibility: string },
  ): Promise<ProjectMember> {
    const res = await api.patch(
      `${projectBase(workspaceId, projectId)}/members/${encodeURIComponent(memberId)}`,
      payload,
    )
    return res.data.data
  },

  async removeMember(workspaceId: string, projectId: string, memberId: string): Promise<void> {
    await api.delete(`${projectBase(workspaceId, projectId)}/members/${encodeURIComponent(memberId)}`)
  },

  async listPhases(workspaceId: string, projectId: string): Promise<ProductionPhase[]> {
    const res = await api.get(`${projectBase(workspaceId, projectId)}/phases`)
    return res.data.data
  },

  async createPhase(
    workspaceId: string,
    projectId: string,
    payload: Record<string, unknown>,
  ): Promise<ProductionPhase> {
    const res = await api.post(`${projectBase(workspaceId, projectId)}/phases`, payload)
    return res.data.data
  },

  async updatePhase(
    workspaceId: string,
    projectId: string,
    phaseId: string,
    payload: Record<string, unknown>,
  ): Promise<ProductionPhase> {
    const res = await api.patch(
      `${projectBase(workspaceId, projectId)}/phases/${encodeURIComponent(phaseId)}`,
      payload,
    )
    return res.data.data
  },

  async reorderPhases(
    workspaceId: string,
    projectId: string,
    phaseIds: string[],
  ): Promise<ProductionPhase[]> {
    const res = await api.put(`${projectBase(workspaceId, projectId)}/phases/reorder`, {
      phase_ids: phaseIds,
    })
    return res.data.data
  },

  async deletePhase(workspaceId: string, projectId: string, phaseId: string): Promise<void> {
    await api.delete(`${projectBase(workspaceId, projectId)}/phases/${encodeURIComponent(phaseId)}`)
  },

  async listMilestones(
    workspaceId: string,
    projectId: string,
    params: { phase_id?: string; status?: string; page?: number } = {},
  ): Promise<PaginatedResponse<ProjectMilestone>> {
    const res = await api.get(`${projectBase(workspaceId, projectId)}/milestones`, { params })
    return res.data
  },

  async createMilestone(
    workspaceId: string,
    projectId: string,
    payload: Record<string, unknown>,
  ): Promise<ProjectMilestone> {
    const res = await api.post(`${projectBase(workspaceId, projectId)}/milestones`, payload)
    return res.data.data
  },

  async updateMilestone(
    workspaceId: string,
    projectId: string,
    milestoneId: string,
    payload: Record<string, unknown>,
  ): Promise<ProjectMilestone> {
    const res = await api.patch(
      `${projectBase(workspaceId, projectId)}/milestones/${encodeURIComponent(milestoneId)}`,
      payload,
    )
    return res.data.data
  },

  async deleteMilestone(workspaceId: string, projectId: string, milestoneId: string): Promise<void> {
    await api.delete(`${projectBase(workspaceId, projectId)}/milestones/${encodeURIComponent(milestoneId)}`)
  },

  async listTags(workspaceId: string): Promise<ProjectTag[]> {
    const res = await api.get(`${wsBase(workspaceId)}/project-tags`)
    return res.data.data
  },

  async createTag(
    workspaceId: string,
    payload: { name: string; color: TagColor },
  ): Promise<ProjectTag> {
    const res = await api.post(`${wsBase(workspaceId)}/project-tags`, payload)
    return res.data.data
  },

  async syncProjectTags(
    workspaceId: string,
    projectId: string,
    tagIds: string[],
  ): Promise<ProjectTag[]> {
    const res = await api.put(`${projectBase(workspaceId, projectId)}/tags`, {
      tag_ids: tagIds,
    })
    return res.data.data
  },

  async listStatusHistory(
    workspaceId: string,
    projectId: string,
    page = 1,
  ): Promise<PaginatedResponse<ProjectStatusHistory>> {
    const res = await api.get(`${projectBase(workspaceId, projectId)}/status-history`, {
      params: { page },
    })
    return res.data
  },

  async listActivity(
    workspaceId: string,
    projectId: string,
    page = 1,
  ): Promise<PaginatedResponse<ProjectActivity>> {
    const res = await api.get(`${projectBase(workspaceId, projectId)}/activity`, {
      params: { page },
    })
    return res.data
  },
}
