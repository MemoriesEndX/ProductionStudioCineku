import { api } from '@/services/api'
import type {
  TaskBoard,
  TaskChecklistItem,
  TaskComment,
  TaskItem,
  TaskLabel,
  TaskPriority,
  TaskStatusCategory,
  TaskWorkflow,
} from '../types'

export const taskApi = {
  async board(
    workspaceId: string,
    projectId: string,
    params: { search?: string; priority?: string; department_id?: string } = {},
  ): Promise<TaskBoard> {
    const { data } = await api.get<{ data: TaskBoard }>(`/workspaces/${workspaceId}/projects/${projectId}/task-board`, { params })
    return data.data
  },

  async list(
    workspaceId: string,
    projectId: string,
    params: Record<string, string | number | boolean> = {},
  ): Promise<{ data: TaskItem[]; meta: { current_page: number; last_page: number; total: number } }> {
    const { data } = await api.get<{ data: TaskItem[]; meta: { current_page: number; last_page: number; total: number } }>(
      `/workspaces/${workspaceId}/projects/${projectId}/tasks`,
      { params },
    )
    return data
  },

  async myTasks(workspaceId: string, filter = 'all'): Promise<{ data: TaskItem[]; meta: { current_page: number; last_page: number; total: number } }> {
    const { data } = await api.get<{ data: TaskItem[]; meta: { current_page: number; last_page: number; total: number } }>(
      `/workspaces/${workspaceId}/my-tasks`,
      { params: { filter } },
    )
    return data
  },

  async get(workspaceId: string, projectId: string, taskId: string): Promise<TaskItem> {
    const { data } = await api.get<{ data: TaskItem }>(`/workspaces/${workspaceId}/projects/${projectId}/tasks/${taskId}`)
    return data.data
  },

  async create(
    workspaceId: string,
    projectId: string,
    payload: {
      title: string
      description?: string | null
      status_id?: string
      priority?: TaskPriority
      department_id?: string | null
      production_phase_id?: string | null
      parent_task_id?: string | null
      start_date?: string | null
      due_date?: string | null
      label_ids?: string[]
    },
    idempotencyKey?: string,
  ): Promise<TaskItem> {
    const { data } = await api.post<{ data: TaskItem }>(
      `/workspaces/${workspaceId}/projects/${projectId}/tasks`,
      payload,
      { headers: idempotencyKey ? { 'Idempotency-Key': idempotencyKey } : undefined },
    )
    return data.data
  },

  async update(workspaceId: string, projectId: string, taskId: string, payload: Record<string, unknown>): Promise<TaskItem> {
    const { data } = await api.patch<{ data: TaskItem }>(
      `/workspaces/${workspaceId}/projects/${projectId}/tasks/${taskId}`,
      payload,
    )
    return data.data
  },

  async move(
    workspaceId: string,
    projectId: string,
    taskId: string,
    payload: {
      target_status_id: string
      before_task_id?: string | null
      after_task_id?: string | null
      expected_version: number
      override_reason?: string | null
    },
  ): Promise<TaskItem> {
    const { data } = await api.post<{ data: TaskItem }>(
      `/workspaces/${workspaceId}/projects/${projectId}/tasks/${taskId}/move`,
      payload,
    )
    return data.data
  },

  async archive(workspaceId: string, projectId: string, taskId: string): Promise<TaskItem> {
    const { data } = await api.post<{ data: TaskItem }>(
      `/workspaces/${workspaceId}/projects/${projectId}/tasks/${taskId}/archive`,
    )
    return data.data
  },

  async restore(workspaceId: string, projectId: string, taskId: string): Promise<TaskItem> {
    const { data } = await api.post<{ data: TaskItem }>(
      `/workspaces/${workspaceId}/projects/${projectId}/tasks/${taskId}/restore`,
    )
    return data.data
  },

  async workflow(workspaceId: string, projectId: string): Promise<TaskWorkflow> {
    const { data } = await api.get<{ data: TaskWorkflow }>(`/workspaces/${workspaceId}/projects/${projectId}/task-workflow`)
    return data.data
  },

  async createStatus(
    workspaceId: string,
    projectId: string,
    payload: { name: string; color: string; category: TaskStatusCategory },
  ) {
    const { data } = await api.post(`/workspaces/${workspaceId}/projects/${projectId}/task-workflow/statuses`, payload)
    return data.data
  },

  async archiveStatus(workspaceId: string, projectId: string, statusId: string, replacementStatusId?: string) {
    const { data } = await api.post(
      `/workspaces/${workspaceId}/projects/${projectId}/task-workflow/statuses/${statusId}/archive`,
      { replacement_status_id: replacementStatusId || null },
    )
    return data.data
  },

  async addChecklist(workspaceId: string, projectId: string, taskId: string, title: string): Promise<TaskChecklistItem> {
    const { data } = await api.post<{ data: TaskChecklistItem }>(
      `/workspaces/${workspaceId}/projects/${projectId}/tasks/${taskId}/checklist`,
      { title },
    )
    return data.data
  },

  async toggleChecklist(workspaceId: string, projectId: string, taskId: string, itemId: string, isCompleted: boolean): Promise<TaskChecklistItem> {
    const { data } = await api.patch<{ data: TaskChecklistItem }>(
      `/workspaces/${workspaceId}/projects/${projectId}/tasks/${taskId}/checklist/${itemId}`,
      { is_completed: isCompleted },
    )
    return data.data
  },

  async deleteChecklist(workspaceId: string, projectId: string, taskId: string, itemId: string): Promise<void> {
    await api.delete(`/workspaces/${workspaceId}/projects/${projectId}/tasks/${taskId}/checklist/${itemId}`)
  },

  async addDependency(workspaceId: string, projectId: string, taskId: string, dependsOnTaskId: string) {
    const { data } = await api.post(
      `/workspaces/${workspaceId}/projects/${projectId}/tasks/${taskId}/dependencies`,
      { depends_on_task_id: dependsOnTaskId },
    )
    return data.data
  },

  async removeDependency(workspaceId: string, projectId: string, taskId: string, dependencyId: string): Promise<void> {
    await api.delete(`/workspaces/${workspaceId}/projects/${projectId}/tasks/${taskId}/dependencies/${dependencyId}`)
  },

  async addComment(workspaceId: string, projectId: string, taskId: string, body: string): Promise<TaskComment> {
    const { data } = await api.post<{ data: TaskComment }>(
      `/workspaces/${workspaceId}/projects/${projectId}/tasks/${taskId}/comments`,
      { body },
    )
    return data.data
  },

  async labels(workspaceId: string, projectId: string): Promise<TaskLabel[]> {
    const { data } = await api.get<{ data: TaskLabel[] }>(`/workspaces/${workspaceId}/projects/${projectId}/task-labels`)
    return data.data
  },

  async createLabel(workspaceId: string, projectId: string, name: string, color: string): Promise<TaskLabel> {
    const { data } = await api.post<{ data: TaskLabel }>(`/workspaces/${workspaceId}/projects/${projectId}/task-labels`, { name, color })
    return data.data
  },
}
