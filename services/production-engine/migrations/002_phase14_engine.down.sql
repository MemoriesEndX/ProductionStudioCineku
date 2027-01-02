DROP TABLE IF EXISTS dead_letter_records;
DROP TABLE IF EXISTS project_metric_projections;
DROP TABLE IF EXISTS analytics_projection_checkpoints;
DROP TABLE IF EXISTS engine_outbox_events;
DROP TABLE IF EXISTS media_metadata;
DROP TABLE IF EXISTS processing_artifacts;
DROP TABLE IF EXISTS processing_job_histories;
DROP TABLE IF EXISTS processing_job_attempts;

DROP INDEX IF EXISTS processing_jobs_version_idx;
DROP INDEX IF EXISTS processing_jobs_lease_expiry_idx;
DROP INDEX IF EXISTS processing_jobs_claimable_idx;
DROP INDEX IF EXISTS processing_jobs_logical_key_unique;

ALTER TABLE processing_jobs
    DROP CONSTRAINT IF EXISTS processing_jobs_dates_check,
    DROP CONSTRAINT IF EXISTS processing_jobs_started_check,
    DROP CONSTRAINT IF EXISTS processing_jobs_completed_check,
    DROP CONSTRAINT IF EXISTS processing_jobs_error_code_check,
    DROP CONSTRAINT IF EXISTS processing_jobs_status_check;

ALTER TABLE processing_jobs
    DROP COLUMN IF EXISTS payload,
    DROP COLUMN IF EXISTS result_event_id,
    DROP COLUMN IF EXISTS requested_by_user_id,
    DROP COLUMN IF EXISTS output_mime_type,
    DROP COLUMN IF EXISTS output_byte_size,
    DROP COLUMN IF EXISTS output_checksum_sha256,
    DROP COLUMN IF EXISTS output_object_key,
    DROP COLUMN IF EXISTS source_event_id,
    DROP COLUMN IF EXISTS correlation_id,
    DROP COLUMN IF EXISTS error_message,
    DROP COLUMN IF EXISTS cancelled_at,
    DROP COLUMN IF EXISTS cancel_requested_at,
    DROP COLUMN IF EXISTS progress_percent,
    DROP COLUMN IF EXISTS fencing_token,
    DROP COLUMN IF EXISTS lease_expires_at,
    DROP COLUMN IF EXISTS lease_owner,
    DROP COLUMN IF EXISTS max_attempts,
    DROP COLUMN IF EXISTS idempotency_key,
    DROP COLUMN IF EXISTS logical_key,
    DROP COLUMN IF EXISTS processor_version,
    DROP COLUMN IF EXISTS processor_profile,
    DROP COLUMN IF EXISTS source_checksum_sha256,
    DROP COLUMN IF EXISTS source_object_key,
    DROP COLUMN IF EXISTS asset_version_id,
    DROP COLUMN IF EXISTS asset_id;

ALTER TABLE processing_jobs
    ADD CONSTRAINT processing_jobs_status_check CHECK (status IN ('pending','running','completed','failed')),
    ADD CONSTRAINT processing_jobs_error_code_check CHECK (error_code IN ('timeout','unavailable','invalid_input','internal')),
    ADD CONSTRAINT processing_jobs_check CHECK ((status = 'completed') = (completed_at IS NOT NULL)),
    ADD CONSTRAINT processing_jobs_check1 CHECK (status NOT IN ('running','completed') OR started_at IS NOT NULL),
    ADD CONSTRAINT processing_jobs_check2 CHECK (completed_at >= started_at);

ALTER TABLE processed_events
    DROP COLUMN IF EXISTS outcome,
    DROP COLUMN IF EXISTS producer,
    DROP COLUMN IF EXISTS correlation_id,
    DROP COLUMN IF EXISTS project_id,
    DROP COLUMN IF EXISTS workspace_id;

ALTER TABLE processed_events
    ADD CONSTRAINT processed_events_metadata_check CHECK (metadata IN ('{}','{"result":"ok"}','{"result":"ignored"}'));
