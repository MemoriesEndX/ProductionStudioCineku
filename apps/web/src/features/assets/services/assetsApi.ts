import { api } from '@/services/api'

export interface AssetFolderItem {
  id: string
  parent_id: string | null
  name: string
  normalized_name: string
  depth: number
  version: number
  archived_at: string | null
}

export interface AssetObjectInfo {
  id: string
  expected_byte_size: number
  actual_byte_size: number | null
  declared_mime_type: string
  extension: string
  verification_status: 'pending' | 'verified' | 'failed' | 'mismatch'
  verified_checksum: string | null
  scan_status: 'not_scanned' | 'pending' | 'clean' | 'quarantined' | 'rejected'
  storage_state: string
}

export interface AssetVersionItem {
  id: string
  asset_id: string
  version_number: number
  original_filename: string
  byte_size: number
  mime_type: string
  extension: string
  checksum_sha256: string | null
  verification_status: string
  scan_status: string
  notes: string | null
  finalized_at: string
  object?: AssetObjectInfo
}

export interface AssetLinkItem {
  id: string
  asset_id: string
  asset_version_id: string
  entity_type: string
  entity_id: string
  role: string
  is_protected_reference: boolean
  notes: string | null
}

export interface AssetItem {
  id: string
  folder_id: string | null
  display_name: string
  original_filename: string
  description: string | null
  category: string
  lifecycle_state: string
  current_version_id: string | null
  is_sensitive: boolean
  preview_mode?: string
  version: number
  created_at: string
  current_version?: AssetVersionItem | null
  versions?: AssetVersionItem[]
  tags?: { id: string; name: string }[]
  folder?: AssetFolderItem | null
  links?: AssetLinkItem[]
}

export interface StorageQuotaSummary {
  quota_bytes: number | null
  committed_bytes: number
  reserved_bytes: number
  available_bytes: number | null
  is_unlimited: boolean
  unit_convention: string
  provisioned: boolean
  projects?: { project_id: string; title: string; committed_bytes: number }[]
}

export interface UploadInitResponse {
  session: {
    id: string
    status: string
    upload_method: 'single_part' | 'multipart'
    expected_byte_size: number
    part_size_bytes: number | null
    expected_part_count: number | null
    s3_upload_id: string | null
    expires_at: string
    object: { object_key: string }
  }
  upload: {
    url?: string
    method?: string
    headers?: Record<string, string>
    expires_at?: string
    part_size_bytes?: number
    expected_part_count?: number
    s3_upload_id?: string
  } | null
}

export function uploadBinaryWithProgress(
  url: string,
  body: Blob,
  contentType: string | null,
  onProgress: (loaded: number, total: number) => void,
  signal?: AbortSignal,
): Promise<{ etag: string | null }> {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest()
    xhr.open('PUT', url, true)
    if (contentType) {
      xhr.setRequestHeader('Content-Type', contentType)
    }
    xhr.upload.onprogress = (ev) => {
      if (ev.lengthComputable) onProgress(ev.loaded, ev.total)
    }
    xhr.onload = () => {
      if (xhr.status >= 200 && xhr.status < 300) {
        const raw = xhr.getResponseHeader('ETag')
        resolve({ etag: raw ? raw.replace(/"/g, '') : null })
      } else {
        reject(new Error(`Upload failed with HTTP ${xhr.status}`))
      }
    }
    xhr.onerror = () => reject(new Error('Network error during upload'))
    xhr.onabort = () => reject(new Error('Upload cancelled'))
    if (signal) {
      if (signal.aborted) {
        xhr.abort()
        return
      }
      signal.addEventListener('abort', () => xhr.abort(), { once: true })
    }
    xhr.send(body)
  })
}

export const assetsApi = {
  async listFolders(ws: string, pid: string, includeArchived = false): Promise<AssetFolderItem[]> {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/asset-folders`, {
      params: { include_archived: includeArchived ? 'true' : 'false' },
    })
    return data.data
  },
  async createFolder(ws: string, pid: string, payload: { name: string; parent_id?: string | null }) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/asset-folders`, payload)
    return data.data as AssetFolderItem
  },
  async archiveFolder(ws: string, pid: string, folderId: string) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/asset-folders/${folderId}/archive`)
    return data.data as AssetFolderItem
  },
  async listAssets(ws: string, pid: string, params: Record<string, string | number | undefined>) {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/assets`, { params })
    return { items: data.data as AssetItem[], meta: data.meta as { current_page: number; last_page: number; total: number } }
  },
  async getAsset(ws: string, pid: string, assetId: string): Promise<AssetItem> {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/assets/${assetId}`)
    return data.data
  },
  async updateAsset(ws: string, pid: string, assetId: string, payload: Record<string, unknown>): Promise<AssetItem> {
    const { data } = await api.patch(`/workspaces/${ws}/projects/${pid}/assets/${assetId}`, payload)
    return data.data
  },
  async promoteVersion(ws: string, pid: string, assetId: string, versionId: string): Promise<AssetItem> {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/assets/${assetId}/versions/${versionId}/promote`)
    return data.data
  },
  async transitionLifecycle(ws: string, pid: string, assetId: string, action: 'archive' | 'trash' | 'restore', reason?: string) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/assets/${assetId}/lifecycle/${action}`, { reason })
    return data.data as AssetItem
  },
  async purgeAsset(ws: string, pid: string, assetId: string, reason: string) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/assets/${assetId}/purge`, { confirm: true, reason })
    return data
  },
  async addLink(ws: string, pid: string, assetId: string, payload: { asset_version_id: string; entity_type: string; entity_id: string; role?: string }) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/assets/${assetId}/links`, payload)
    return data.data as AssetLinkItem
  },
  async getPreview(ws: string, pid: string, assetId: string, versionId?: string) {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/assets/${assetId}/preview`, {
      params: versionId ? { version_id: versionId } : undefined,
    })
    return data.data as { previewable: boolean; preview_mode: string; mime_type: string; stream_url?: string; reason?: string; scan_status?: string; verification_status?: string }
  },
  async getDownload(ws: string, pid: string, assetId: string, versionId?: string) {
    const { data } = await api.get(`/workspaces/${ws}/projects/${pid}/assets/${assetId}/download`, {
      params: versionId ? { version_id: versionId } : undefined,
    })
    return data.data as { mode: string; url: string; expires_at: string | null; revocation: string }
  },
  async initiateUpload(ws: string, pid: string, payload: Record<string, unknown>, idempotencyKey?: string): Promise<UploadInitResponse> {
    const { data } = await api.post(
      `/workspaces/${ws}/projects/${pid}/asset-uploads`,
      payload,
      idempotencyKey ? { headers: { 'Idempotency-Key': idempotencyKey } } : undefined,
    )
    return data.data
  },
  async signParts(ws: string, pid: string, sessionId: string, partNumbers: number[]) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/asset-uploads/${sessionId}/parts/sign`, { part_numbers: partNumbers })
    return data.data.parts as { part_number: number; url: string; method: string; expires_at: string }[]
  },
  async finalizeUpload(ws: string, pid: string, sessionId: string, parts?: { part_number: number; etag: string }[]): Promise<AssetVersionItem> {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/asset-uploads/${sessionId}/finalize`, parts ? { parts } : {})
    return data.data
  },
  async abortUpload(ws: string, pid: string, sessionId: string, reason?: string) {
    const { data } = await api.post(`/workspaces/${ws}/projects/${pid}/asset-uploads/${sessionId}/abort`, { reason })
    return data.data
  },
  async getQuota(ws: string): Promise<StorageQuotaSummary> {
    const { data } = await api.get(`/workspaces/${ws}/storage/quota`)
    return data.data
  },
  async updateQuota(ws: string, payload: { quota_bytes: number | null; is_unlimited: boolean }): Promise<StorageQuotaSummary> {
    const { data } = await api.patch(`/workspaces/${ws}/storage/quota`, payload)
    return data.data
  },
  async getReconciliation(ws: string) {
    const { data } = await api.get(`/workspaces/${ws}/storage/reconciliation`)
    return data.data as { dry_run: boolean; missing_objects: unknown[]; expired_sessions: unknown[]; failed_purges: unknown[]; quota_mismatch: unknown; has_issues: boolean }
  },
}
