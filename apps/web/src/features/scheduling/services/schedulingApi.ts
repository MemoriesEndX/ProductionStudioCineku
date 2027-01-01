import { api } from '@/services/api'
import type {
  CalendarEventCategory,
  CalendarExceptionType,
  ProjectScheduleSettings,
  ScheduleBaseline,
  ScheduleConflict,
  SchedulePreview,
  ScheduleVariance,
  TimelinePayload,
  UnifiedCalendarFeed,
  WorkingCalendar,
} from '../types'

export const schedulingApi = {
  async timeline(workspaceId: string, projectId: string): Promise<TimelinePayload> {
    const { data } = await api.get(`/workspaces/${workspaceId}/projects/${projectId}/timeline`)
    return data.data
  },

  async conflicts(workspaceId: string, projectId: string): Promise<{ count: number; conflicts: ScheduleConflict[] }> {
    const { data } = await api.get(`/workspaces/${workspaceId}/projects/${projectId}/schedule/conflicts`)
    return data.data
  },

  async preview(workspaceId: string, projectId: string, anchorStart?: string): Promise<SchedulePreview> {
    const { data } = await api.post(`/workspaces/${workspaceId}/projects/${projectId}/schedule/preview`, {
      anchor_start: anchorStart || undefined,
    })
    return data.data
  },

  async apply(
    workspaceId: string,
    projectId: string,
    expectedVersion: number,
    anchorStart?: string,
    expectedFingerprint?: string,
  ) {
    const { data } = await api.post(`/workspaces/${workspaceId}/projects/${projectId}/schedule/apply`, {
      expected_schedule_version: expectedVersion,
      expected_fingerprint: expectedFingerprint || undefined,
      anchor_start: anchorStart || undefined,
    })
    return data.data
  },

  async updateSettings(
    workspaceId: string,
    projectId: string,
    payload: Partial<Pick<ProjectScheduleSettings, 'working_calendar_id' | 'default_mode' | 'enforce_project_bounds'>>,
  ): Promise<ProjectScheduleSettings> {
    const { data } = await api.patch(`/workspaces/${workspaceId}/projects/${projectId}/schedule/settings`, payload)
    return data.data
  },

  async baselines(workspaceId: string, projectId: string): Promise<ScheduleBaseline[]> {
    const { data } = await api.get(`/workspaces/${workspaceId}/projects/${projectId}/schedule/baselines`)
    return data.data
  },

  async createBaseline(workspaceId: string, projectId: string, name: string, description?: string): Promise<ScheduleBaseline> {
    const { data } = await api.post(`/workspaces/${workspaceId}/projects/${projectId}/schedule/baselines`, {
      name,
      description: description || undefined,
    })
    return data.data
  },

  async archiveBaseline(workspaceId: string, projectId: string, baselineId: string) {
    await api.post(`/workspaces/${workspaceId}/projects/${projectId}/schedule/baselines/${baselineId}/archive`)
  },

  async variance(workspaceId: string, projectId: string, baselineId: string): Promise<ScheduleVariance> {
    const { data } = await api.get(`/workspaces/${workspaceId}/projects/${projectId}/schedule/variance`, {
      params: { baseline_id: baselineId },
    })
    return data.data
  },

  async calendarFeed(workspaceId: string, start: string, end: string, projectId?: string): Promise<UnifiedCalendarFeed> {
    const { data } = await api.get(`/workspaces/${workspaceId}/calendar`, {
      params: { start, end, project_id: projectId || undefined },
    })
    return data.data
  },

  async createEvent(
    workspaceId: string,
    payload: {
      project_id?: string | null
      title: string
      description?: string
      category: CalendarEventCategory
      starts_at: string
      ends_at: string
      is_all_day?: boolean
      location?: string
    },
  ) {
    const { data } = await api.post(`/workspaces/${workspaceId}/calendar-events`, payload)
    return data.data
  },

  async archiveEvent(workspaceId: string, eventId: string) {
    await api.post(`/workspaces/${workspaceId}/calendar-events/${eventId}/archive`)
  },

  async workingCalendars(workspaceId: string): Promise<WorkingCalendar[]> {
    const { data } = await api.get(`/workspaces/${workspaceId}/working-calendars`)
    return data.data
  },

  async createWorkingCalendar(
    workspaceId: string,
    payload: { name: string; timezone: string; working_days: number[]; is_default?: boolean },
  ): Promise<WorkingCalendar> {
    const { data } = await api.post(`/workspaces/${workspaceId}/working-calendars`, payload)
    return data.data
  },

  async addException(
    workspaceId: string,
    calendarId: string,
    payload: { exception_date: string; exception_type: CalendarExceptionType; name: string },
  ) {
    const { data } = await api.post(`/workspaces/${workspaceId}/working-calendars/${calendarId}/exceptions`, payload)
    return data.data
  },

  async deleteException(workspaceId: string, calendarId: string, exceptionId: string) {
    await api.delete(`/workspaces/${workspaceId}/working-calendars/${calendarId}/exceptions/${exceptionId}`)
  },
}
