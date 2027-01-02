-- Phase 14 Engine Schema Extension (v2)
-- Isolated to cineku_engine; never accesses cineku_studio.

ALTER TABLE processed_events
    DROP CONSTRAINT IF EXISTS processed_events_metadata_check;

ALTER TABLE processed_events
    ADD COLUMN IF NOT EXISTS workspace_id uuid,
    ADD COLUMN IF NOT EXISTS project_id uuid,
    ADD COLUMN IF NOT EXISTS correlation_id uuid,
    ADD COLUMN IF NOT EXISTS producer text,
    ADD COLUMN IF NOT EXISTS outcome text NOT NULL DEFAULT 'accepted'
        CHECK (outcome IN ('accepted', 'duplicate', 'ignored', 'rejected'));

ALTER TABLE processing_jobs
    DROP CONSTRAINT IF EXISTS processing_jobs_status_check,
    DROP CONSTRAINT IF EXISTS processing_jobs_error_code_check,
    DROP CONSTRAINT IF EXISTS processing_jobs_check,
    DROP CONSTRAINT IF EXISTS processing_jobs_check1,
    DROP CONSTRAINT IF EXISTS processing_jobs_check2;

ALTER TABLE processing_jobs
    ADD COLUMN IF NOT EXISTS asset_id uuid,
    ADD COLUMN IF NOT EXISTS asset_version_id uuid,
    ADD COLUMN IF NOT EXISTS source_object_key text,
    ADD COLUMN IF NOT EXISTS source_checksum_sha256 text,
    ADD COLUMN IF NOT EXISTS processor_profile text NOT NULL DEFAULT 'default',
    ADD COLUMN IF NOT EXISTS processor_version text NOT NULL DEFAULT '1.0.0',
    ADD COLUMN IF NOT EXISTS logical_key text,
    ADD COLUMN IF NOT EXISTS idempotency_key text,
    ADD COLUMN IF NOT EXISTS max_attempts integer NOT NULL DEFAULT 3 CHECK (max_attempts > 0 AND max_attempts <= 20),
    ADD COLUMN IF NOT EXISTS lease_owner text,
    ADD COLUMN IF NOT EXISTS lease_expires_at timestamptz,
    ADD COLUMN IF NOT EXISTS fencing_token bigint NOT NULL DEFAULT 0 CHECK (fencing_token >= 0),
    ADD COLUMN IF NOT EXISTS progress_percent integer CHECK (progress_percent IS NULL OR (progress_percent >= 0 AND progress_percent <= 100)),
    ADD COLUMN IF NOT EXISTS cancel_requested_at timestamptz,
    ADD COLUMN IF NOT EXISTS cancelled_at timestamptz,
    ADD COLUMN IF NOT EXISTS error_message text CHECK (error_message IS NULL OR char_length(error_message) <= 1000),
    ADD COLUMN IF NOT EXISTS correlation_id uuid,
    ADD COLUMN IF NOT EXISTS source_event_id uuid,
    ADD COLUMN IF NOT EXISTS output_object_key text,
    ADD COLUMN IF NOT EXISTS output_checksum_sha256 text,
    ADD COLUMN IF NOT EXISTS output_byte_size bigint CHECK (output_byte_size IS NULL OR output_byte_size >= 0),
    ADD COLUMN IF NOT EXISTS output_mime_type text,
    ADD COLUMN IF NOT EXISTS requested_by_user_id text,
    ADD COLUMN IF NOT EXISTS result_event_id uuid,
    ADD COLUMN IF NOT EXISTS payload jsonb NOT NULL DEFAULT '{}'::jsonb CHECK (jsonb_typeof(payload) = 'object');

ALTER TABLE processing_jobs
    ADD CONSTRAINT processing_jobs_status_check
        CHECK (status IN ('pending','queued','running','retry_scheduled','completed','succeeded','failed','cancellation_requested','cancelled')),
    ADD CONSTRAINT processing_jobs_error_code_check
        CHECK (error_code IS NULL OR error_code IN (
            'timeout','unavailable','invalid_input','internal',
            'unsupported_media','corrupt_media','checksum_mismatch',
            'forbidden_source','quota_exceeded','storage_error',
            'database_error','broker_error','resource_limit',
            'lease_expired','cancelled','invalid_profile'
        )),
    ADD CONSTRAINT processing_jobs_completed_check
        CHECK (status NOT IN ('completed','succeeded') OR completed_at IS NOT NULL),
    ADD CONSTRAINT processing_jobs_started_check
        CHECK (status NOT IN ('running','completed','succeeded') OR started_at IS NOT NULL),
    ADD CONSTRAINT processing_jobs_dates_check
        CHECK (completed_at IS NULL OR started_at IS NULL OR completed_at >= started_at);

CREATE UNIQUE INDEX IF NOT EXISTS processing_jobs_logical_key_unique
    ON processing_jobs(logical_key)
    WHERE logical_key IS NOT NULL;

CREATE INDEX IF NOT EXISTS processing_jobs_claimable_idx
    ON processing_jobs(available_at, id)
    WHERE status IN ('pending','queued','retry_scheduled');

CREATE INDEX IF NOT EXISTS processing_jobs_lease_expiry_idx
    ON processing_jobs(lease_expires_at)
    WHERE status IN ('running','cancellation_requested');

CREATE INDEX IF NOT EXISTS processing_jobs_version_idx
    ON processing_jobs(workspace_id, project_id, asset_version_id)
    WHERE asset_version_id IS NOT NULL;

CREATE TABLE processing_job_attempts (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    job_id uuid NOT NULL REFERENCES processing_jobs(id) ON DELETE CASCADE,
    attempt_number integer NOT NULL CHECK (attempt_number > 0),
    fencing_token bigint NOT NULL CHECK (fencing_token >= 0),
    worker_id text NOT NULL CHECK (btrim(worker_id) <> ''),
    status text NOT NULL CHECK (status IN ('running','succeeded','failed','cancelled','lease_lost')),
    started_at timestamptz NOT NULL DEFAULT now(),
    finished_at timestamptz,
    duration_ms integer CHECK (duration_ms IS NULL OR duration_ms >= 0),
    error_code text,
    error_message text CHECK (error_message IS NULL OR char_length(error_message) <= 1000),
    is_transient boolean,
    UNIQUE (job_id, attempt_number)
);
CREATE INDEX processing_job_attempts_job_idx ON processing_job_attempts(job_id, started_at DESC);

CREATE TABLE processing_job_histories (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    job_id uuid NOT NULL REFERENCES processing_jobs(id) ON DELETE CASCADE,
    from_status text,
    to_status text NOT NULL,
    fencing_token bigint NOT NULL DEFAULT 0,
    actor text NOT NULL DEFAULT 'engine',
    reason text CHECK (reason IS NULL OR char_length(reason) <= 500),
    created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX processing_job_histories_job_idx ON processing_job_histories(job_id, created_at ASC);

CREATE TABLE processing_artifacts (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    job_id uuid NOT NULL REFERENCES processing_jobs(id) ON DELETE RESTRICT,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    asset_id uuid,
    asset_version_id uuid NOT NULL,
    artifact_type text NOT NULL CHECK (artifact_type IN ('metadata','thumbnail','proxy','waveform')),
    processor_profile text NOT NULL,
    processor_version text NOT NULL,
    object_key text UNIQUE,
    byte_size bigint NOT NULL DEFAULT 0 CHECK (byte_size >= 0),
    mime_type text,
    checksum_sha256 text,
    width integer CHECK (width IS NULL OR width > 0),
    height integer CHECK (height IS NULL OR height > 0),
    duration_ms integer CHECK (duration_ms IS NULL OR duration_ms >= 0),
    metadata jsonb NOT NULL DEFAULT '{}'::jsonb CHECK (jsonb_typeof(metadata) = 'object'),
    status text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','uploaded','registered','failed','cleaned')),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (asset_version_id, artifact_type, processor_profile, processor_version)
);
CREATE INDEX processing_artifacts_job_idx ON processing_artifacts(job_id);
CREATE INDEX processing_artifacts_ws_proj_ver_idx ON processing_artifacts(workspace_id, project_id, asset_version_id);

CREATE TABLE media_metadata (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    job_id uuid NOT NULL REFERENCES processing_jobs(id) ON DELETE RESTRICT,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    asset_version_id uuid NOT NULL UNIQUE,
    container_format text,
    duration_ms integer CHECK (duration_ms IS NULL OR duration_ms >= 0),
    byte_size bigint CHECK (byte_size IS NULL OR byte_size >= 0),
    overall_bitrate bigint CHECK (overall_bitrate IS NULL OR overall_bitrate >= 0),
    video_codec text,
    audio_codec text,
    width integer CHECK (width IS NULL OR width > 0),
    height integer CHECK (height IS NULL OR height > 0),
    pixel_format text,
    frame_rate_num integer CHECK (frame_rate_num IS NULL OR frame_rate_num > 0),
    frame_rate_den integer CHECK (frame_rate_den IS NULL OR frame_rate_den > 0),
    avg_frame_rate text,
    sample_rate integer CHECK (sample_rate IS NULL OR sample_rate > 0),
    channel_count integer CHECK (channel_count IS NULL OR channel_count > 0),
    stream_count integer NOT NULL DEFAULT 0 CHECK (stream_count >= 0),
    rotation integer,
    color_space text,
    color_transfer text,
    color_primaries text,
    time_base text,
    timecode text,
    has_video boolean NOT NULL DEFAULT false,
    has_audio boolean NOT NULL DEFAULT false,
    is_vfr boolean NOT NULL DEFAULT false,
    sanitized_streams jsonb NOT NULL DEFAULT '[]'::jsonb CHECK (jsonb_typeof(sanitized_streams) = 'array'),
    extracted_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX media_metadata_ws_proj_idx ON media_metadata(workspace_id, project_id);

CREATE TABLE engine_outbox_events (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    event_id uuid NOT NULL UNIQUE,
    event_type text NOT NULL CHECK (btrim(event_type) <> ''),
    schema_version integer NOT NULL DEFAULT 1 CHECK (schema_version > 0),
    workspace_id uuid NOT NULL,
    project_id uuid,
    aggregate_type text NOT NULL DEFAULT 'processing_job',
    aggregate_id uuid NOT NULL,
    aggregate_version integer NOT NULL DEFAULT 1 CHECK (aggregate_version > 0),
    correlation_id uuid NOT NULL,
    causation_id uuid,
    payload jsonb NOT NULL CHECK (jsonb_typeof(payload) = 'object'),
    status text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','publishing','published','failed')),
    retry_count integer NOT NULL DEFAULT 0 CHECK (retry_count >= 0),
    max_retries integer NOT NULL DEFAULT 8 CHECK (max_retries > 0),
    available_at timestamptz NOT NULL DEFAULT now(),
    claimed_by text,
    claim_expires_at timestamptz,
    occurred_at timestamptz NOT NULL DEFAULT now(),
    published_at timestamptz,
    last_error_code text,
    last_error_message text CHECK (last_error_message IS NULL OR char_length(last_error_message) <= 500),
    CHECK ((status = 'published') = (published_at IS NOT NULL)),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX engine_outbox_pending_idx ON engine_outbox_events(available_at, id) WHERE status IN ('pending','publishing');
CREATE INDEX engine_outbox_ws_proj_idx ON engine_outbox_events(workspace_id, project_id);

CREATE TABLE analytics_projection_checkpoints (
    projection_name text PRIMARY KEY CHECK (btrim(projection_name) <> ''),
    projection_version integer NOT NULL DEFAULT 1 CHECK (projection_version > 0),
    last_event_id uuid,
    last_event_at timestamptz,
    processed_count bigint NOT NULL DEFAULT 0 CHECK (processed_count >= 0),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE project_metric_projections (
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    metric_group text NOT NULL CHECK (btrim(metric_group) <> ''),
    metric_key text NOT NULL CHECK (btrim(metric_key) <> ''),
    metric_value numeric(20,2) NOT NULL DEFAULT 0,
    unit text NOT NULL DEFAULT 'count',
    last_event_id uuid,
    last_event_at timestamptz,
    updated_at timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (workspace_id, project_id, metric_group, metric_key)
);
CREATE INDEX project_metric_projections_ws_idx ON project_metric_projections(workspace_id, project_id);

CREATE TABLE dead_letter_records (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    event_id uuid,
    queue_name text NOT NULL,
    routing_key text,
    reason_code text NOT NULL,
    error_message text CHECK (error_message IS NULL OR char_length(error_message) <= 1000),
    sanitized_envelope jsonb NOT NULL DEFAULT '{}'::jsonb CHECK (jsonb_typeof(sanitized_envelope) = 'object'),
    status text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','replayed','discarded')),
    replayed_by text,
    replay_reason text,
    replayed_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX dead_letter_records_status_idx ON dead_letter_records(status, created_at DESC);
