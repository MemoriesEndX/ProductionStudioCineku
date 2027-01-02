import { api } from '@/services/api'

export interface ShootingUnit {
  id: string
  name: string
  code: string
  unit_type: string
  days_count?: number
}

export interface ShootingDaySummary {
  id: string
  day_number: number
  shooting_date: string
  timezone: string
  status: string
  general_call_at: string | null
  estimated_wrap_at: string | null
  unit?: { id: string; name: string; code: string }
  location?: { id: string; name: string; int_ext: string } | null
  strips_count?: number
  call_assignments_count?: number
  executions_count?: number
  issues_count?: number
}

export interface ShootingProgress {
  shooting_days_total: number
  shooting_days_wrapped: number
  planned_shots: number
  unique_shots_completed: number
  shot_completion_percent: number | null
  total_takes: number
  good_takes: number
  recorded_footage_seconds: number
  open_issues: number
}

export const shootingApi = {
  async progress(ws: string, pid: string): Promise<ShootingProgress> {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/shooting-progress`)
    return data.data
  },
  async units(ws: string, pid: string): Promise<ShootingUnit[]> {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/shooting-units`)
    return data.data
  },
  async createUnit(ws: string, pid: string, payload: { name: string; code: string; unit_type: string }) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/shooting-units`, payload)
    return data.data
  },
  async days(ws: string, pid: string): Promise<ShootingDaySummary[]> {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/shooting-days`)
    return data.data
  },
  async showDay(ws: string, pid: string, dayId: string) {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/shooting-days/${dayId}`)
    return data.data
  },
  async createDay(ws: string, pid: string, payload: { shooting_unit_id: string; shooting_date: string; timezone?: string }) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/shooting-days`, payload)
    return data.data
  },
  async transitionDay(ws: string, pid: string, dayId: string, status: string, reason?: string) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/shooting-days/${dayId}/transition`, { status, reason })
    return data.data
  },
  async upsertCallSheet(ws: string, pid: string, dayId: string, payload: { title: string; parking_instructions?: string; emergency_info?: string; general_notes?: string }) {
    const { data } = await api.put(`/workspaces/${ws}/projects/${pid}/shooting-days/${dayId}/call-sheet`, payload)
    return data.data
  },
  async publishCallSheet(ws: string, pid: string, dayId: string, expectedVersion: number, expectedStateFingerprint?: string) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/shooting-days/${dayId}/call-sheet/publish`, {
      expected_version: expectedVersion,
      expected_state_fingerprint: expectedStateFingerprint,
    })
    return data.data
  },
  async createExecution(ws: string, pid: string, dayId: string, shotId: string, status = 'pending') {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/shooting-days/${dayId}/executions`, { shot_id: shotId, status })
    return data.data
  },
  async createTake(ws: string, pid: string, execId: string, payload: { result: string; duration_seconds?: number; camera_identifier?: string; slate_identifier?: string }) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/shot-executions/${execId}/takes`, payload)
    return data.data
  },
  async selectPreferredTake(ws: string, pid: string, execId: string, takeId: string) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/shot-executions/${execId}/takes/${takeId}/select`)
    return data.data
  },
  async createContinuityNote(ws: string, pid: string, dayId: string, payload: { category: string; body: string }) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/shooting-days/${dayId}/continuity-notes`, payload)
    return data.data
  },
  async createIssue(ws: string, pid: string, dayId: string, payload: { category: string; severity: string; description: string }) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/shooting-days/${dayId}/issues`, payload)
    return data.data
  },
  async finalizeReport(ws: string, pid: string, dayId: string, notes?: string) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/shooting-days/${dayId}/reports/finalize`, { notes })
    return data.data
  },
}
