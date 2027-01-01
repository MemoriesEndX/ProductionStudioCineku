export type ProjectType =
  | 'short_film'
  | 'feature_film'
  | 'documentary'
  | 'commercial'
  | 'music_video'
  | 'web_series'
  | 'student_film'
  | 'other'

export type ProjectStatus =
  | 'draft'
  | 'active'
  | 'on_hold'
  | 'completed'
  | 'cancelled'
  | 'archived'

export type LifecycleStage =
  | 'development'
  | 'pre_production'
  | 'production'
  | 'post_production'
  | 'distribution'
  | 'completed'

export type ProjectVisibility = 'workspace' | 'restricted'
export type ProjectPriority = 'low' | 'normal' | 'high' | 'urgent'
export type ProjectResponsibility = 'lead' | 'manager' | 'coordinator' | 'member' | 'observer'
export type PhaseStatus = 'pending' | 'in_progress' | 'completed' | 'skipped'
export type MilestoneStatus = 'pending' | 'in_progress' | 'completed' | 'cancelled'
export type TagColor = 'slate' | 'violet' | 'indigo' | 'blue' | 'emerald' | 'amber' | 'rose' | 'cyan'

export const PROJECT_TYPES: ProjectType[] = [
  'short_film',
  'feature_film',
  'documentary',
  'commercial',
  'music_video',
  'web_series',
  'student_film',
  'other',
]

export const PROJECT_STATUSES: ProjectStatus[] = [
  'draft',
  'active',
  'on_hold',
  'completed',
  'cancelled',
]

export const LIFECYCLE_STAGES: LifecycleStage[] = [
  'development',
  'pre_production',
  'production',
  'post_production',
  'distribution',
  'completed',
]

export const PROJECT_RESPONSIBILITIES: ProjectResponsibility[] = [
  'lead',
  'manager',
  'coordinator',
  'member',
  'observer',
]

export const PHASE_STATUSES: PhaseStatus[] = ['pending', 'in_progress', 'completed', 'skipped']
export const MILESTONE_STATUSES: MilestoneStatus[] = ['pending', 'in_progress', 'completed', 'cancelled']
export const TAG_COLORS: TagColor[] = ['slate', 'violet', 'indigo', 'blue', 'emerald', 'amber', 'rose', 'cyan']

export interface ProjectTag {
  id: string
  name: string
  normalized_name: string
  color: TagColor
  projects_count?: number
}

export interface ProjectSetting {
  id: string
  project_id: string
  frame_rate: number
  aspect_ratio: string
  updated_at: string | null
}

export interface ProductionPhase {
  id: string
  project_id: string
  code: string
  name: string | null
  phase_type: 'standard' | 'custom'
  status: PhaseStatus
  sort_order: number
  start_date: string | null
  end_date: string | null
  actual_start_date: string | null
  actual_end_date: string | null
  notes: string | null
  updated_at: string | null
}

export interface ProjectMilestone {
  id: string
  project_id: string
  production_phase_id: string | null
  assigned_project_member_id: string | null
  title: string
  description: string | null
  due_date: string
  status: MilestoneStatus
  is_overdue: boolean
  sort_order: number
  completed_at: string | null
  completed_by?: { id: number; name: string } | null
  phase?: { id: string; code: string; name: string | null } | null
  assignee?: {
    id: string
    workspace_member_id: string
    responsibility: ProjectResponsibility
    name: string | null
  } | null
  created_at: string | null
  updated_at: string | null
}

export interface ProjectMember {
  id: string
  project_id: string
  workspace_member_id: string
  responsibility: ProjectResponsibility
  joined_at: string
  member_status: string | null
  user: { id: number; name: string; email: string } | null
  roles: { id: string; code: string; name: string }[]
}

export interface ProjectCandidate {
  workspace_member_id: string
  user_id: number
  name: string
  email: string
  roles: { code: string; name: string }[]
}

export interface ProjectStatusHistory {
  id: string
  project_id: string
  from_status: ProjectStatus
  to_status: ProjectStatus
  from_lifecycle_stage: LifecycleStage | null
  to_lifecycle_stage: LifecycleStage | null
  reason: string | null
  changed_at: string
  actor: { id: number; name: string } | null
}

export interface ProjectActivity {
  id: string
  event_name: string | null
  action: string
  entity_type: string
  entity_id: string
  previous_values: Record<string, string>
  new_values: Record<string, string>
  metadata: Record<string, string | number>
  occurred_at: string
  actor: { id: number; name: string } | null
}

export interface Project {
  id: string
  workspace_id: string
  title: string
  slug: string
  project_code: string
  logline: string | null
  synopsis: string | null
  project_type: ProjectType
  genre: string | null
  status: ProjectStatus
  lifecycle_stage: LifecycleStage
  visibility: ProjectVisibility
  priority: ProjectPriority
  start_date: string | null
  target_completion_date: string | null
  actual_start_date: string | null
  actual_completion_date: string | null
  archived_at: string | null
  created_at: string
  updated_at: string
  creator?: { id: number; name: string } | null
  settings?: ProjectSetting | null
  tags?: ProjectTag[]
  phases?: ProductionPhase[]
  members_count?: number
  milestones_summary?: { total: number; completed: number }
}

export interface ProjectSummary {
  accessible_count: number
  active_count: number
  recent_projects: Project[]
  upcoming_milestones: ProjectMilestone[]
}

export interface PaginationMeta {
  current_page: number
  last_page: number
  per_page: number
  total: number
}

export interface PaginatedResponse<T> {
  data: T[]
  meta: PaginationMeta
}

export interface ProjectFilters {
  search?: string
  project_type?: ProjectType | ''
  status?: ProjectStatus | ''
  lifecycle_stage?: LifecycleStage | ''
  tag_id?: string
  archived?: boolean
  member_only?: boolean
  sort?: 'title' | 'created_at' | 'updated_at' | 'start_date' | 'target_completion_date'
  direction?: 'asc' | 'desc'
  page?: number
  per_page?: number
}
