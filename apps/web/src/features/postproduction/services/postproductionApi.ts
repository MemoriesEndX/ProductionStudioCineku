import { api } from '@/services/api'

export interface PostProductionProgress {
  work_items_total: number
  work_items_completed: number
  work_items_approved: number
  work_items_in_review: number
  work_items_changes_requested: number
  completion_percent: number | null
  approved_or_completed_percent: number | null
  deliverables_total: number
  deliverables_delivered: number
  deliverables_accepted: number
  deliverables_qc_failed: number
  delivery_percent: number | null
  acceptance_percent: number | null
}

export interface PostStage {
  id: string
  code: string
  name: string
  sort_order: number
  is_required: boolean
}

export interface PostWorkItem {
  id: string
  item_code: string
  stage_id: string
  title: string
  priority: string
  status: string
  is_picture_lock: boolean
  version: number
  stage?: { id: string; code: string; name: string }
  versions_count?: number
}

export interface DeliverableItem {
  id: string
  deliverable_code: string
  title: string
  deliverable_type: string
  status: string
  spec_verification_status: string
  checks: {
    id: string
    check_code: string
    label: string
    is_required: boolean
    status: string
    notes: string | null
  }[]
  deliveries: {
    id: string
    recipient_label: string
    status: string
    delivered_at: string
  }[]
}

export const postproductionApi = {
  async overview(ws: string, pid: string): Promise<PostProductionProgress> {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/postproduction/overview`)
    return data.data
  },
  async stages(ws: string, pid: string): Promise<PostStage[]> {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/postproduction/stages`)
    return data.data
  },
  async workItems(ws: string, pid: string): Promise<PostWorkItem[]> {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/postproduction/work-items`)
    return data.data.data ?? data.data
  },
  async createWorkItem(ws: string, pid: string, payload: { stage_id: string; title: string; priority?: string }) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/postproduction/work-items`, payload)
    return data.data
  },
  async submitVersion(ws: string, pid: string, itemId: string, payload: { title: string; fps_rate?: string; duration_frames?: number; notes?: string }) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/postproduction/work-items/${itemId}/versions`, payload)
    return data.data
  },
  async approveVersion(ws: string, pid: string, itemId: string, versionId: string, expectedItemVersion: number, pictureLock = false) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/postproduction/work-items/${itemId}/versions/${versionId}/approve`, {
      expected_item_version: expectedItemVersion,
      picture_lock: pictureLock,
    })
    return data.data
  },
  async deliverables(ws: string, pid: string): Promise<DeliverableItem[]> {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/deliverables`)
    return data.data
  },
  async createDeliverable(ws: string, pid: string, payload: { title: string; deliverable_type?: string }) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/deliverables`, payload)
    return data.data
  },
  async updateQc(ws: string, pid: string, delivId: string, checkId: string, status: string, notes?: string) {
    const { data } = await api.patch(`/workspaces/${ws}/projects/${pid}/deliverables/${delivId}/checks/${checkId}`, { status, notes })
    return data.data
  },
  async deliver(ws: string, pid: string, delivId: string, recipientLabel: string) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/deliverables/${delivId}/deliver`, { recipient_label: recipientLabel })
    return data.data
  },
}