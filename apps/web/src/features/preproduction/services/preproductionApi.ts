import { api } from '@/services/api'

export interface ScreenplayItem {
  id: string
  project_id: string
  title: string
  subtitle: string | null
  author_name: string | null
  language: string
  screenplay_type: string
  status: string
  next_revision_number: number
  version: number
  revisions_count: number
  scenes_count: number
  archived_at: string | null
  updated_at: string
}

export interface ScreenplayImportPreview {
  screenplay_version: number
  preview_fingerprint: string
  line_count: number
  warnings: string[]
  summary: {
    parsed_total: number
    new: number
    modified: number
    unchanged: number
    potentially_removed: number
  }
  scenes: {
    scene_number: string
    heading: string
    int_ext: string
    story_location: string
    time_of_day: string
    script_text: string
  }[]
}

export interface SceneItem {
  id: string
  screenplay_id: string
  scene_number: string
  heading: string
  int_ext: string
  story_location: string | null
  time_of_day: string
  synopsis: string | null
  sort_order: number
  estimated_duration_seconds: number | null
  status: string
  version: number
  characters_count: number
  breakdown_count: number
  shots_count: number
  location: { id: string; name: string; status: string } | null
}

export interface ShotItem {
  id: string
  scene_id: string
  shot_code: string
  description: string
  shot_size: string | null
  camera_angle: string | null
  camera_movement: string | null
  camera_support: string | null
  focal_length_mm: string | null
  frame_rate_fps: string | null
  estimated_duration_seconds: number | null
  status: string
  sort_order: number
  version: number
  scene?: { id: string; scene_number: string; heading: string }
}

export const preproductionApi = {
  async screenplays(ws: string, pid: string): Promise<ScreenplayItem[]> {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/screenplays`)
    return data.data
  },
  async createScreenplay(ws: string, pid: string, payload: { title: string; author_name?: string; screenplay_type?: string }): Promise<ScreenplayItem> {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/screenplays`, payload)
    return data.data
  },
  async importPreview(ws: string, pid: string, spId: string, sourceText: string, format: 'fountain' | 'plain_text' = 'fountain'): Promise<ScreenplayImportPreview> {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/screenplays/${spId}/import/preview`, {
      source_format: format,
      source_text: sourceText,
    })
    return data.data
  },
  async importApply(ws: string, pid: string, spId: string, payload: { expected_version: number; preview_fingerprint: string; revision_label: string; source_text: string; source_format: 'fountain' | 'plain_text' }) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/screenplays/${spId}/import/apply`, payload)
    return data.data
  },
  async scenes(ws: string, pid: string): Promise<SceneItem[]> {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/scenes`)
    return data.data
  },
  async reorderScenes(ws: string, pid: string, sceneIds: string[]) {
    await api.put(`/workspaces/${ws}/projects/${pid}/scenes/reorder`, { scene_ids: sceneIds })
  },
  async categories(ws: string, pid: string) {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/breakdown-categories`)
    return data.data as { id: string; code: string; name: string; color: string }[]
  },
  async elements(ws: string, pid: string) {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/breakdown-elements`)
    return data.data as { id: string; name: string; category?: { name: string; color: string }; scene_associations_count: number }[]
  },
  async createElement(ws: string, pid: string, payload: { category_id: string; name: string; default_unit?: string }) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/breakdown-elements`, payload)
    return data.data
  },
  async characters(ws: string, pid: string) {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/characters`)
    return data.data as { id: string; name: string; character_type: string; casting_status: string; scenes_count: number; performer_name: string | null }[]
  },
  async createCharacter(ws: string, pid: string, payload: { name: string; character_type: string }) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/characters`, payload)
    return data.data
  },
  async locations(ws: string, pid: string) {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/locations`)
    return data.data as { id: string; name: string; int_ext: string; status: string; scenes_count: number }[]
  },
  async createLocation(ws: string, pid: string, payload: { name: string; int_ext: string; status: string }) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/locations`, payload)
    return data.data
  },
  async breakdownReports(ws: string, pid: string) {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/breakdown-reports`)
    return data.data as { by_category: { id: string; name: string; color: string; usage_count: number; unique_elements: number }[]; scenes: SceneItem[] }
  },
  async shots(ws: string, pid: string): Promise<ShotItem[]> {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/shots`)
    return data.data
  },
  async createShot(ws: string, pid: string, sceneId: string, payload: { shot_code: string; description: string; shot_size?: string; camera_angle?: string; camera_movement?: string; focal_length_mm?: number | null; frame_rate_fps?: number | null; estimated_duration_seconds?: number | null }) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/scenes/${sceneId}/shots`, payload)
    return data.data
  },
  async transitionShot(ws: string, pid: string, sceneId: string, shotId: string, status: string, reason?: string) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/scenes/${sceneId}/shots/${shotId}/transition`, { status, reason })
    return data.data
  },
  async shotReports(ws: string, pid: string) {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/shot-reports`)
    return data.data as { total_shots: number; total_estimated_seconds: number }
  },
}
