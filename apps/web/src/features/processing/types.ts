export type ProcessingJobType =
  | 'media_metadata'
  | 'image_thumbnail'
  | 'video_thumbnail'
  | 'video_proxy'
  | 'audio_waveform'
  | 'analytics_projection'

export type ProcessingStatus =
  | 'queued'
  | 'running'
  | 'retry_scheduled'
  | 'succeeded'
  | 'failed'
  | 'cancellation_requested'
  | 'cancelled'

export interface ProcessingJobItem {
  id: string
  workspace_id: string
  project_id: string
  asset_id: string
  asset_version_id: string
  job_type: ProcessingJobType
  processor_profile: string
  processor_version: string
  logical_key: string
  engine_job_id: string | null
  status: ProcessingStatus
  progress_percent: number | null
  attempt_count: number
  max_attempts: number
  error_code: string | null
  error_message: string | null
  reserved_bytes: number
  is_reprocess: boolean
  created_at: string
  updated_at: string
  completed_at: string | null
  cancelled_at: string | null
  asset?: {
    id: string
    display_name: string
    original_filename: string
    category: string
    lifecycle_state: string
  }
  asset_version?: {
    id: string
    version_number: number
    mime_type: string
    byte_size: number
  }
}

export interface DerivedArtifactItem {
  id: string
  asset_id: string
  asset_version_id: string
  artifact_type: 'thumbnail' | 'proxy' | 'waveform'
  processor_profile: string
  processor_version: string
  byte_size: number
  mime_type: string
  checksum_sha256: string
  width: number | null
  height: number | null
  duration_ms: number | null
  metadata: Record<string, unknown>
  registered_at: string
}

export interface MediaMetadataItem {
  id: string
  asset_version_id: string
  container_format: string | null
  duration_ms: number | null
  byte_size: number | null
  overall_bitrate: number | null
  video_codec: string | null
  audio_codec: string | null
  width: number | null
  height: number | null
  pixel_format: string | null
  frame_rate_num: number | null
  frame_rate_den: number | null
  avg_frame_rate: string | null
  sample_rate: number | null
  channel_count: number | null
  stream_count: number
  rotation: number | null
  color_space: string | null
  timecode: string | null
  has_video: boolean
  has_audio: boolean
  is_vfr: boolean
}

export interface ProcessingOverview {
  jobs_by_status: Record<ProcessingStatus, number>
  ready_artifacts_count: number
  derived_bytes_total: number
}
