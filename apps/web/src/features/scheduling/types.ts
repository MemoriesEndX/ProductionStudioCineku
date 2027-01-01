export type SchedulingMode = 'manual' | 'automatic'
export type CalendarExceptionType = 'holiday' | 'working_day'
export type CalendarEventCategory =
  | 'meeting'
  | 'casting'
  | 'rehearsal'
  | 'scouting'
  | 'equipment'
  | 'production'
  | 'review'
  | 'delivery'
  | 'other'
export type CalendarEventStatus = 'scheduled' | 'completed' | 'cancelled'

export interface WorkingCalendarException {
  id: string
  exception_date: string
  exception_type: CalendarExceptionType
  name: string
}

export interface WorkingCalendar {
  id: string
  name: string
  timezone: string
  working_days: number[]
  is_default: boolean
  archived_at: string | null
  exceptions: WorkingCalendarException[]
}

export interface ProjectScheduleSettings {
  id?: string
  project_id?: string
  schedule_version: number
  default_mode: SchedulingMode
  working_calendar_id: string
  enforce_project_bounds: boolean
}

export interface CpmMetrics {
  earliest_start: string
  earliest_finish: string
  latest_start: string
  latest_finish: string
  total_float: number
  is_critical: boolean
}

export interface TimelinePhase {
  id: string
  code: string
  name: string
  status: string
  start_date: string | null
  end_date: string | null
  sort_order: number
}

export interface TimelineMilestone {
  id: string
  title: string
  due_date: string | null
  status: string
  production_phase_id: string | null
}

export interface TimelineTask {
  id: string
  task_code: string
  title: string
  production_phase_id: string | null
  department_id: string | null
  department_name: string | null
  status_id: string
  status_name: string | null
  status_color: string | null
  status_category: string | null
  priority: string
  scheduling_mode: SchedulingMode
  duration_days: number | null
  is_milestone: boolean
  start_date: string | null
  due_date: string | null
  completed_at: string | null
  version: number
  cpm: CpmMetrics | null
}

export interface TimelineDependency {
  id: string
  task_id: string
  depends_on_task_id: string
}

export interface TimelinePayload {
  project: {
    id: string
    title: string
    project_code: string
    start_date: string | null
    target_completion_date: string | null
    archived_at: string | null
  }
  settings: ProjectScheduleSettings
  calendar: Pick<WorkingCalendar, 'id' | 'name' | 'timezone' | 'working_days'>
  summary: {
    calculated_start: string | null
    calculated_finish: string | null
    critical_count: number
    unscheduled_count: number
    conflict_count: number
  }
  phases: TimelinePhase[]
  milestones: TimelineMilestone[]
  tasks: TimelineTask[]
  dependencies: TimelineDependency[]
}

export interface ScheduleConflict {
  type:
    | 'dependency_violation'
    | 'non_working_start'
    | 'non_working_finish'
    | 'crew_unavailable'
    | 'crew_other_commitment'
  severity: 'low' | 'medium' | 'high'
  task_id: string
  task_code: string
  related_task_code?: string
  crew_name?: string
  date?: string
  message: string
}

export interface SchedulePreviewChange {
  task_id: string
  task_code: string
  title: string
  scheduling_mode: SchedulingMode
  current_start: string | null
  current_finish: string | null
  proposed_start: string
  proposed_finish: string
  duration_days: number
  is_critical: boolean
}

export interface SchedulePreview {
  schedule_version: number
  state_fingerprint: string
  calculated_start: string | null
  calculated_finish: string | null
  critical_task_ids: string[]
  unscheduled_task_ids: string[]
  proposed_changes: SchedulePreviewChange[]
  change_count: number
}

export interface ScheduleBaseline {
  id: string
  name: string
  description: string | null
  schedule_version: number
  calculated_finish: string | null
  items_count: number
  created_at: string
}

export interface ScheduleVarianceRow {
  task_id: string
  task_code: string
  title: string
  baseline_start: string | null
  baseline_finish: string | null
  current_start: string | null
  current_finish: string | null
  finish_variance_days: number | null
  is_archived: boolean
}

export interface ScheduleVariance {
  baseline: {
    id: string
    name: string
    schedule_version: number
    calculated_finish: string | null
    created_at: string
  }
  summary: {
    total: number
    delayed: number
    ahead: number
    on_track: number
  }
  items: ScheduleVarianceRow[]
}

export interface ProductionCalendarEvent {
  id: string
  project_id: string | null
  project_code: string | null
  project_title: string | null
  production_phase_id: string | null
  title: string
  description: string | null
  category: CalendarEventCategory
  starts_at: string
  ends_at: string
  is_all_day: boolean
  timezone: string
  location: string | null
  status: CalendarEventStatus
  archived_at: string | null
}

export interface UnifiedCalendarFeed {
  range: { start: string; end: string; timezone: string }
  events: ProductionCalendarEvent[]
  tasks: {
    id: string
    project_id: string
    project_code: string | null
    task_code: string
    title: string
    start_date: string
    due_date: string
    is_milestone: boolean
    completed_at: string | null
    status_color: string | null
    status_category: string | null
  }[]
  milestones: {
    id: string
    project_id: string
    project_code: string | null
    title: string
    due_date: string
    status: string
  }[]
}
