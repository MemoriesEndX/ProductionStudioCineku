<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE outbox_events
    ADD COLUMN IF NOT EXISTS claimed_by varchar(128) NULL,
    ADD COLUMN IF NOT EXISTS claim_expires_at timestamptz NULL,
    ADD COLUMN IF NOT EXISTS correlation_id uuid NULL,
    ADD COLUMN IF NOT EXISTS causation_id uuid NULL,
    ADD COLUMN IF NOT EXISTS aggregate_type varchar(64) NULL,
    ADD COLUMN IF NOT EXISTS aggregate_version integer NOT NULL DEFAULT 1 CHECK (aggregate_version > 0),
    ADD COLUMN IF NOT EXISTS max_retries integer NOT NULL DEFAULT 8 CHECK (max_retries > 0),
    ADD COLUMN IF NOT EXISTS last_error_code varchar(64) NULL,
    ADD COLUMN IF NOT EXISTS last_error_message varchar(500) NULL;

CREATE INDEX IF NOT EXISTS outbox_events_claim_idx
    ON outbox_events (available_at, id)
    WHERE status IN ('pending', 'publishing');

CREATE TABLE derived_storage_reservations (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    asset_version_id uuid NOT NULL,
    processing_request_id uuid NULL,
    reserved_bytes bigint NOT NULL CHECK (reserved_bytes >= 0),
    committed_bytes bigint NOT NULL DEFAULT 0 CHECK (committed_bytes >= 0),
    status text NOT NULL DEFAULT 'reserved' CHECK (status IN ('reserved','committed','released','expired')),
    expires_at timestamptz NOT NULL,
    committed_at timestamptz NULL,
    released_at timestamptz NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
);
CREATE INDEX dsr_ws_status_idx ON derived_storage_reservations (workspace_id, status);

CREATE TABLE media_processing_requests (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    asset_id uuid NOT NULL REFERENCES assets(id),
    asset_version_id uuid NOT NULL REFERENCES asset_versions(id),
    job_type text NOT NULL CHECK (job_type IN (
        'media_metadata',
        'image_thumbnail',
        'video_thumbnail',
        'video_proxy',
        'audio_waveform',
        'analytics_projection'
    )),
    processor_profile text NOT NULL DEFAULT 'default',
    processor_version text NOT NULL DEFAULT '1.0.0',
    logical_key text NOT NULL,
    engine_job_id uuid NULL,
    status text NOT NULL DEFAULT 'queued' CHECK (status IN (
        'queued','running','retry_scheduled','succeeded','failed','cancellation_requested','cancelled'
    )),
    progress_percent integer NULL CHECK (progress_percent IS NULL OR (progress_percent >= 0 AND progress_percent <= 100)),
    attempt_count integer NOT NULL DEFAULT 0 CHECK (attempt_count >= 0),
    max_attempts integer NOT NULL DEFAULT 3 CHECK (max_attempts > 0 AND max_attempts <= 20),
    error_code text NULL,
    error_message varchar(500) NULL,
    idempotency_key varchar(128) NULL,
    requested_by bigint NULL REFERENCES users(id),
    cancel_requested_by bigint NULL REFERENCES users(id),
    cancel_requested_at timestamptz NULL,
    cancelled_at timestamptz NULL,
    completed_at timestamptz NULL,
    storage_reservation_id uuid NULL REFERENCES derived_storage_reservations(id),
    reserved_bytes bigint NOT NULL DEFAULT 0 CHECK (reserved_bytes >= 0),
    is_reprocess boolean NOT NULL DEFAULT false,
    correlation_id uuid NOT NULL,
    metadata jsonb NOT NULL DEFAULT '{}'::jsonb CHECK (jsonb_typeof(metadata) = 'object'),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
);
CREATE UNIQUE INDEX mpr_workspace_logical_key_active_idx
    ON media_processing_requests (workspace_id, logical_key);
CREATE INDEX mpr_ws_proj_status_idx ON media_processing_requests (workspace_id, project_id, status);
CREATE INDEX mpr_ws_proj_version_idx ON media_processing_requests (workspace_id, project_id, asset_version_id);
CREATE INDEX mpr_engine_job_idx ON media_processing_requests (engine_job_id) WHERE engine_job_id IS NOT NULL;

CREATE TABLE derived_asset_artifacts (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    asset_id uuid NOT NULL REFERENCES assets(id),
    asset_version_id uuid NOT NULL REFERENCES asset_versions(id),
    processing_request_id uuid NULL REFERENCES media_processing_requests(id),
    engine_artifact_id uuid NULL,
    artifact_type text NOT NULL CHECK (artifact_type IN ('thumbnail','proxy','waveform')),
    processor_profile text NOT NULL,
    processor_version text NOT NULL,
    object_key varchar(512) NOT NULL UNIQUE,
    byte_size bigint NOT NULL CHECK (byte_size >= 0),
    mime_type varchar(128) NOT NULL,
    checksum_sha256 char(64) NOT NULL,
    width integer NULL CHECK (width IS NULL OR width > 0),
    height integer NULL CHECK (height IS NULL OR height > 0),
    duration_ms integer NULL CHECK (duration_ms IS NULL OR duration_ms >= 0),
    status text NOT NULL DEFAULT 'ready' CHECK (status IN ('ready','purged')),
    metadata jsonb NOT NULL DEFAULT '{}'::jsonb CHECK (jsonb_typeof(metadata) = 'object'),
    registered_at timestamptz NOT NULL DEFAULT now(),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id),
    UNIQUE (asset_version_id, artifact_type, processor_profile, processor_version)
);
CREATE INDEX daa_ws_proj_ver_idx ON derived_asset_artifacts (workspace_id, project_id, asset_version_id);

CREATE TABLE asset_version_media_metadata (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    asset_id uuid NOT NULL REFERENCES assets(id),
    asset_version_id uuid NOT NULL UNIQUE REFERENCES asset_versions(id),
    processing_request_id uuid NULL REFERENCES media_processing_requests(id),
    container_format varchar(128) NULL,
    duration_ms integer NULL CHECK (duration_ms IS NULL OR duration_ms >= 0),
    byte_size bigint NULL CHECK (byte_size IS NULL OR byte_size >= 0),
    overall_bitrate bigint NULL CHECK (overall_bitrate IS NULL OR overall_bitrate >= 0),
    video_codec varchar(64) NULL,
    audio_codec varchar(64) NULL,
    width integer NULL CHECK (width IS NULL OR width > 0),
    height integer NULL CHECK (height IS NULL OR height > 0),
    pixel_format varchar(64) NULL,
    frame_rate_num integer NULL CHECK (frame_rate_num IS NULL OR frame_rate_num > 0),
    frame_rate_den integer NULL CHECK (frame_rate_den IS NULL OR frame_rate_den > 0),
    avg_frame_rate varchar(32) NULL,
    sample_rate integer NULL CHECK (sample_rate IS NULL OR sample_rate > 0),
    channel_count integer NULL CHECK (channel_count IS NULL OR channel_count > 0),
    stream_count integer NOT NULL DEFAULT 0 CHECK (stream_count >= 0),
    rotation integer NULL,
    color_space varchar(64) NULL,
    color_transfer varchar(64) NULL,
    color_primaries varchar(64) NULL,
    time_base varchar(32) NULL,
    timecode varchar(64) NULL,
    has_video boolean NOT NULL DEFAULT false,
    has_audio boolean NOT NULL DEFAULT false,
    is_vfr boolean NOT NULL DEFAULT false,
    extracted_at timestamptz NOT NULL DEFAULT now(),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
);

CREATE TABLE processed_engine_events (
    event_id uuid PRIMARY KEY,
    event_type text NOT NULL,
    schema_version integer NOT NULL CHECK (schema_version > 0),
    workspace_id uuid NULL REFERENCES workspaces(id),
    project_id uuid NULL,
    outcome text NOT NULL DEFAULT 'accepted' CHECK (outcome IN ('accepted','duplicate','ignored','rejected')),
    processed_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX pee_processed_at_idx ON processed_engine_events (processed_at);
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS processed_engine_events;
DROP TABLE IF EXISTS asset_version_media_metadata;
DROP TABLE IF EXISTS derived_asset_artifacts;
DROP TABLE IF EXISTS media_processing_requests;
DROP TABLE IF EXISTS derived_storage_reservations;
DROP INDEX IF EXISTS outbox_events_claim_idx;
ALTER TABLE outbox_events
    DROP COLUMN IF EXISTS last_error_message,
    DROP COLUMN IF EXISTS last_error_code,
    DROP COLUMN IF EXISTS max_retries,
    DROP COLUMN IF EXISTS aggregate_version,
    DROP COLUMN IF EXISTS aggregate_type,
    DROP COLUMN IF EXISTS causation_id,
    DROP COLUMN IF EXISTS correlation_id,
    DROP COLUMN IF EXISTS claim_expires_at,
    DROP COLUMN IF EXISTS claimed_by;
SQL);
    }
};
