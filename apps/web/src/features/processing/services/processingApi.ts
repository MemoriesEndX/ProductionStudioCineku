import { api } from '@/services/api'
import type {
  DerivedArtifactItem,
  MediaMetadataItem,
  ProcessingJobItem,
  ProcessingJobType,
  ProcessingOverview,
  ProcessingStatus,
} from '../types'

export const processingApi = {
  async overview(workspaceId: string): Promise<ProcessingOverview> {
    const res = await api.get(`/workspaces/${workspaceId}/processing/overview`)
    return res.data.data
  },

  async listJobs(
    workspaceId: string,
    projectId: string,
    params?: { status?: ProcessingStatus | ''; job_type?: ProcessingJobType | ''; asset_version_id?: string; per_page?: number },
  ): Promise<{ data: ProcessingJobItem[]; meta: { total: number; current_page: number; last_page: number } }> {
    const res = await api.get(`/workspaces/${workspaceId}/projects/${projectId}/processing/jobs`, { params })
    return res.data
  },

  async getJob(workspaceId: string, projectId: string, jobId: string): Promise<{ request: ProcessingJobItem; artifacts: DerivedArtifactItem[] }> {
    const res = await api.get(`/workspaces/${workspaceId}/projects/${projectId}/processing/jobs/${jobId}`)
    return res.data.data
  },

  async requestProcessing(
    workspaceId: string,
    projectId: string,
    assetVersionId: string,
    payload: { job_type: ProcessingJobType; is_reprocess?: boolean },
  ): Promise<ProcessingJobItem> {
    const res = await api.post(`/workspaces/${workspaceId}/projects/${projectId}/asset-versions/${assetVersionId}/processing`, payload)
    return res.data.data
  },

  async cancelJob(workspaceId: string, projectId: string, jobId: string, reason?: string): Promise<ProcessingJobItem> {
    const res = await api.post(`/workspaces/${workspaceId}/projects/${projectId}/processing/jobs/${jobId}/cancel`, { reason })
    return res.data.data
  },

  async retryJob(workspaceId: string, projectId: string, jobId: string): Promise<ProcessingJobItem> {
    const res = await api.post(`/workspaces/${workspaceId}/projects/${projectId}/processing/jobs/${jobId}/retry`)
    return res.data.data
  },

  async getMediaMetadata(workspaceId: string, projectId: string, assetVersionId: string): Promise<MediaMetadataItem | null> {
    const res = await api.get(`/workspaces/${workspaceId}/projects/${projectId}/asset-versions/${assetVersionId}/media-metadata`)
    return res.data.data
  },

  async listArtifacts(workspaceId: string, projectId: string, assetVersionId: string): Promise<DerivedArtifactItem[]> {
    const res = await api.get(`/workspaces/${workspaceId}/projects/${projectId}/asset-versions/${assetVersionId}/artifacts`)
    return res.data.data
  },

  artifactStreamUrl(workspaceId: string, projectId: string, artifactId: string): string {
    return `/api/v1/workspaces/${workspaceId}/projects/${projectId}/derived-artifacts/${artifactId}/stream`
  },
}
