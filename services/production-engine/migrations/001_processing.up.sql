CREATE TABLE processed_events (
    event_id uuid PRIMARY KEY,
    event_type text NOT NULL CHECK (btrim(event_type) <> ''),
    schema_version integer NOT NULL CHECK (schema_version > 0),
    processed_at timestamptz NOT NULL DEFAULT now(),
    metadata jsonb CHECK (metadata IN ('{}','{"result":"ok"}','{"result":"ignored"}'))
);
CREATE INDEX ON processed_events(processed_at);

CREATE TABLE processing_jobs (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    job_type text NOT NULL CHECK (btrim(job_type) <> ''),
    workspace_id uuid NOT NULL,
    project_id uuid,
    status text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','running','completed','failed')),
    attempt_count integer NOT NULL DEFAULT 0 CHECK (attempt_count >= 0),
    available_at timestamptz NOT NULL DEFAULT now(),
    started_at timestamptz,
    completed_at timestamptz,
    error_code text CHECK (error_code IN ('timeout','unavailable','invalid_input','internal')),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    CHECK ((status = 'completed') = (completed_at IS NOT NULL)),
    CHECK (status NOT IN ('running','completed') OR started_at IS NOT NULL),
    CHECK (completed_at >= started_at)
);
CREATE INDEX pending_processing ON processing_jobs(available_at,id) WHERE status='pending';
CREATE INDEX ON processing_jobs(workspace_id,project_id,status);
