import { api } from '@/services/api'
import type {
  AssignmentStatus,
  AvailabilityStatus,
  ContractStatus,
  CrewAssignment,
  CrewAvailability,
  CrewClassification,
  CrewConflict,
  CrewContract,
  CrewListFilters,
  CrewMemberCandidate,
  CrewPosition,
  CrewProfile,
  CrewRate,
  CrewSummary,
  Department,
  PaginatedResponse,
  RateUnit,
} from '../types'

export const crewApi = {
  async list(workspaceId: string, filters: CrewListFilters = {}): Promise<PaginatedResponse<CrewProfile>> {
    const params: Record<string, string | number | boolean> = {}
    if (filters.search?.trim()) params.search = filters.search.trim()
    if (filters.department_id) params.department_id = filters.department_id
    if (filters.position_id) params.position_id = filters.position_id
    if (filters.classification) params.classification = filters.classification
    if (filters.archived) params.archived = 1
    if (filters.sort) params.sort = filters.sort
    if (filters.direction) params.direction = filters.direction
    if (filters.page) params.page = filters.page
    if (filters.per_page) params.per_page = filters.per_page
    const { data } = await api.get<PaginatedResponse<CrewProfile>>(`/workspaces/${workspaceId}/crew`, { params })
    return data
  },

  async summary(workspaceId: string): Promise<CrewSummary> {
    const { data } = await api.get<{ data: CrewSummary }>(`/workspaces/${workspaceId}/crew/summary`)
    return data.data
  },

  async candidates(workspaceId: string): Promise<CrewMemberCandidate[]> {
    const { data } = await api.get<{ data: CrewMemberCandidate[] }>(`/workspaces/${workspaceId}/crew/candidates`)
    return data.data
  },

  async get(workspaceId: string, crewId: string): Promise<CrewProfile> {
    const { data } = await api.get<{ data: CrewProfile }>(`/workspaces/${workspaceId}/crew/${crewId}`)
    return data.data
  },

  async create(
    workspaceId: string,
    payload: {
      classification: CrewClassification
      workspace_member_id?: string | null
      display_name: string
      professional_name?: string | null
      bio?: string | null
      primary_department_id?: string | null
      primary_position_id?: string | null
      skills?: string[]
      experience_summary?: string | null
      professional_email?: string | null
      phone?: string | null
      location?: string | null
      portfolio_url?: string | null
      website_url?: string | null
      internal_notes?: string | null
    },
    idempotencyKey?: string,
  ): Promise<CrewProfile> {
    const { data } = await api.post<{ data: CrewProfile }>(`/workspaces/${workspaceId}/crew`, payload, {
      headers: idempotencyKey ? { 'Idempotency-Key': idempotencyKey } : undefined,
    })
    return data.data
  },

  async update(workspaceId: string, crewId: string, payload: Record<string, unknown>): Promise<CrewProfile> {
    const { data } = await api.patch<{ data: CrewProfile }>(`/workspaces/${workspaceId}/crew/${crewId}`, payload)
    return data.data
  },

  async archive(workspaceId: string, crewId: string): Promise<CrewProfile> {
    const { data } = await api.post<{ data: CrewProfile }>(`/workspaces/${workspaceId}/crew/${crewId}/archive`)
    return data.data
  },

  async restore(workspaceId: string, crewId: string): Promise<CrewProfile> {
    const { data } = await api.post<{ data: CrewProfile }>(`/workspaces/${workspaceId}/crew/${crewId}/restore`)
    return data.data
  },

  async listDepartments(workspaceId: string, archived = false): Promise<Department[]> {
    const { data } = await api.get<{ data: Department[] }>(`/workspaces/${workspaceId}/departments`, {
      params: archived ? { archived: 1 } : undefined,
    })
    return data.data
  },

  async createDepartment(workspaceId: string, payload: { name: string; description?: string | null; color?: string; sort_order?: number }): Promise<Department> {
    const { data } = await api.post<{ data: Department }>(`/workspaces/${workspaceId}/departments`, payload)
    return data.data
  },

  async archiveDepartment(workspaceId: string, id: string): Promise<Department> {
    const { data } = await api.post<{ data: Department }>(`/workspaces/${workspaceId}/departments/${id}/archive`)
    return data.data
  },

  async restoreDepartment(workspaceId: string, id: string): Promise<Department> {
    const { data } = await api.post<{ data: Department }>(`/workspaces/${workspaceId}/departments/${id}/restore`)
    return data.data
  },

  async listPositions(workspaceId: string, departmentId?: string, archived = false): Promise<CrewPosition[]> {
    const params: Record<string, string | number> = {}
    if (departmentId) params.department_id = departmentId
    if (archived) params.archived = 1
    const { data } = await api.get<{ data: CrewPosition[] }>(`/workspaces/${workspaceId}/crew-positions`, { params })
    return data.data
  },

  async createPosition(workspaceId: string, payload: { department_id: string; name: string; description?: string | null }): Promise<CrewPosition> {
    const { data } = await api.post<{ data: CrewPosition }>(`/workspaces/${workspaceId}/crew-positions`, payload)
    return data.data
  },

  async archivePosition(workspaceId: string, id: string): Promise<CrewPosition> {
    const { data } = await api.post<{ data: CrewPosition }>(`/workspaces/${workspaceId}/crew-positions/${id}/archive`)
    return data.data
  },

  async restorePosition(workspaceId: string, id: string): Promise<CrewPosition> {
    const { data } = await api.post<{ data: CrewPosition }>(`/workspaces/${workspaceId}/crew-positions/${id}/restore`)
    return data.data
  },

  async listAvailability(workspaceId: string, crewId: string): Promise<CrewAvailability[]> {
    const { data } = await api.get<{ data: CrewAvailability[] }>(`/workspaces/${workspaceId}/crew/${crewId}/availability`)
    return data.data
  },

  async createAvailability(
    workspaceId: string,
    crewId: string,
    payload: { start_date: string; end_date: string; status: AvailabilityStatus; reason?: string | null },
  ): Promise<CrewAvailability> {
    const { data } = await api.post<{ data: CrewAvailability }>(`/workspaces/${workspaceId}/crew/${crewId}/availability`, payload)
    return data.data
  },

  async deleteAvailability(workspaceId: string, crewId: string, availabilityId: string): Promise<void> {
    await api.delete(`/workspaces/${workspaceId}/crew/${crewId}/availability/${availabilityId}`)
  },

  async checkConflicts(
    workspaceId: string,
    crewId: string,
    startDate: string,
    endDate: string,
  ): Promise<{ conflicts: CrewConflict[]; has_blocking: boolean }> {
    const { data } = await api.get<{ data: { conflicts: CrewConflict[]; has_blocking: boolean } }>(
      `/workspaces/${workspaceId}/crew/${crewId}/assignment-conflicts`,
      { params: { start_date: startDate, end_date: endDate } },
    )
    return data.data
  },

  async listRates(workspaceId: string, crewId: string): Promise<CrewRate[]> {
    const { data } = await api.get<{ data: CrewRate[] }>(`/workspaces/${workspaceId}/crew/${crewId}/rates`)
    return data.data
  },

  async createRate(
    workspaceId: string,
    crewId: string,
    payload: {
      crew_position_id?: string | null
      amount: number
      currency?: string
      rate_unit: RateUnit
      effective_from: string
      effective_until?: string | null
      notes?: string | null
    },
  ): Promise<CrewRate> {
    const { data } = await api.post<{ data: CrewRate }>(`/workspaces/${workspaceId}/crew/${crewId}/rates`, payload)
    return data.data
  },

  async listProjectCrew(workspaceId: string, projectId: string): Promise<CrewAssignment[]> {
    const { data } = await api.get<{ data: CrewAssignment[] }>(`/workspaces/${workspaceId}/projects/${projectId}/crew`)
    return data.data
  },

  async assignCrew(
    workspaceId: string,
    projectId: string,
    payload: {
      crew_profile_id: string
      department_id: string
      crew_position_id: string
      status?: AssignmentStatus
      is_department_head?: boolean
      start_date?: string | null
      end_date?: string | null
      responsibilities?: string | null
      negotiated_rate?: number | null
      rate_currency?: string | null
      rate_unit?: RateUnit | null
      override_reason?: string | null
    },
  ): Promise<{ data: CrewAssignment; conflicts: CrewConflict[] }> {
    const { data } = await api.post<{ data: CrewAssignment; conflicts: CrewConflict[] }>(
      `/workspaces/${workspaceId}/projects/${projectId}/crew`,
      payload,
    )
    return data
  },

  async transitionAssignment(
    workspaceId: string,
    projectId: string,
    assignmentId: string,
    status: AssignmentStatus,
    reason?: string | null,
    overrideReason?: string | null,
  ): Promise<CrewAssignment> {
    const { data } = await api.post<{ data: CrewAssignment }>(
      `/workspaces/${workspaceId}/projects/${projectId}/crew/${assignmentId}/transition`,
      { status, reason, override_reason: overrideReason },
    )
    return data.data
  },

  async listContracts(workspaceId: string, projectId: string, assignmentId: string): Promise<CrewContract[]> {
    const { data } = await api.get<{ data: CrewContract[] }>(
      `/workspaces/${workspaceId}/projects/${projectId}/crew/${assignmentId}/contracts`,
    )
    return data.data
  },

  async createContract(
    workspaceId: string,
    projectId: string,
    assignmentId: string,
    payload: {
      reference_number: string
      title: string
      status?: ContractStatus
      effective_date?: string | null
      expiration_date?: string | null
      agreed_amount?: number | null
      currency?: string | null
      rate_unit?: RateUnit | null
      notes?: string | null
    },
  ): Promise<CrewContract> {
    const { data } = await api.post<{ data: CrewContract }>(
      `/workspaces/${workspaceId}/projects/${projectId}/crew/${assignmentId}/contracts`,
      payload,
    )
    return data.data
  },
}
