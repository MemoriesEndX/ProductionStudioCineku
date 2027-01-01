export type TaskPriority = 'none' | 'low' | 'medium' | 'high' | 'urgent'
export type TaskStatusCategory = 'not_started' | 'active' | 'review' | 'completed' | 'cancelled'

export interface TaskStatus {
  id: string
  name: string
  code: string
  description?: string | null
  color: string
  category: TaskStatusCategory
  sort_order: number
  is_default?: boolean
  active_tasks_count?: number
  archived_at?: string | null
}

export interface TaskAssignee {
  id: string
  type: 'member' | 'crew'
  project_member_id?: string
  crew_assignment_id?: string
  name: string
  classification?: string | null
}

export interface TaskLabel {
  id: string
  name: string
  color: string
  description?: string | null
}

export interface TaskChecklistItem {
  id: string
  title: string
  is_completed: boolean
  sort_order: number
  completed_at: string | null
}

export interface TaskDependency {
  id: string
  depends_on_task_id: string
  task_code?: string
  title?: string
  status_category?: TaskStatusCategory
  status_name?: string
}

export interface TaskComment {
  id: string
  body: string
  author: { id: number; name: string } | null
  edited_at: string | null
  created_at: string | null
}

export interface TaskStatusHistory {
  id: string
  from_status: { id: string; name: string; color: string } | null
  to_status: { id: string; name: string; color: string } | null
  actor: { id: number; name: string } | null
  reason: string | null
  changed_at: string | null
}

export interface TaskItem {
  id: string
  project_id: string
  workflow_id: string
  status_id: string
  task_number: number
  task_code: string
  title: string
  description: string | null
  priority: TaskPriority
  production_phase_id: string | null
  department_id: string | null
  milestone_id: string | null
  parent_task_id: string | null
  start_date: string | null
  due_date: string | null
  is_overdue: boolean
  is_blocked: boolean
  position: number
  version: number
  completed_at: string | null
  archived_at: string | null
  subtasks_count?: number | null
  completed_subtasks_count?: number | null
  checklist_count?: number | null
  completed_checklist_count?: number | null
  comments_count?: number
  status?: TaskStatus | null
  phase?: { id: string; code: string; name: string } | null
  department?: { id: string; name: string; color: string } | null
  project?: { id: string; title: string; project_code: string } | null
  labels?: TaskLabel[]
  assignees?: TaskAssignee[]
  subtasks?: TaskItem[]
  checklist_items?: TaskChecklistItem[]
  dependencies?: TaskDependency[]
  comments?: TaskComment[]
  status_histories?: TaskStatusHistory[]
  created_at: string | null
  updated_at: string | null
}

export interface BoardColumn extends TaskStatus {
  total_count: number
  tasks: TaskItem[]
}

export interface TaskBoard {
  workflow_id: string
  columns: BoardColumn[]
}

export interface TaskWorkflow {
  id: string
  name: string
  statuses: TaskStatus[]
}
