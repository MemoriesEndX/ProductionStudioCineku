<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE audit_logs (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    actor_id bigint,
    FOREIGN KEY(workspace_id,actor_id) REFERENCES workspace_members(workspace_id,user_id),
    action text NOT NULL CHECK(action IN ('created','updated','deleted','restored','assigned','revoked')),
    entity_type text NOT NULL CHECK(entity_type IN ('workspace','project','member','role','invitation','milestone','user')),
    entity_id text NOT NULL CHECK(entity_id ~ '^([0-9]{1,19}|[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12})$'),
    correlation_id uuid NOT NULL,
    request_id uuid NOT NULL,
    previous_values jsonb NOT NULL DEFAULT '{}' CHECK(jsonb_typeof(previous_values)='object' AND previous_values - 'status' = '{}'::jsonb AND (NOT (previous_values ? 'status') OR previous_values->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress'))),
    new_values jsonb NOT NULL DEFAULT '{}' CHECK(jsonb_typeof(new_values)='object' AND new_values - 'status' = '{}'::jsonb AND (NOT (new_values ? 'status') OR new_values->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress'))),
    metadata jsonb NOT NULL DEFAULT '{}' CHECK(jsonb_typeof(metadata)='object' AND metadata - 'status' = '{}'::jsonb AND (NOT (metadata ? 'status') OR metadata->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress'))),
    occurred_at timestamptz NOT NULL DEFAULT now(),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX ON audit_logs (workspace_id,occurred_at);

CREATE INDEX ON audit_logs (workspace_id,actor_id);

CREATE INDEX ON audit_logs (correlation_id);

CREATE TABLE activity_logs (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    actor_id bigint,
    FOREIGN KEY(workspace_id,actor_id) REFERENCES workspace_members(workspace_id,user_id),
    action text NOT NULL CHECK(action IN ('created','updated','deleted','restored','assigned','revoked')),
    entity_type text NOT NULL CHECK(entity_type IN ('workspace','project','member','role','invitation','milestone','user')),
    entity_id text NOT NULL CHECK(entity_id ~ '^([0-9]{1,19}|[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12})$'),
    correlation_id uuid NOT NULL,
    request_id uuid NOT NULL,
    previous_values jsonb NOT NULL DEFAULT '{}' CHECK(jsonb_typeof(previous_values)='object' AND previous_values - 'status' = '{}'::jsonb AND (NOT (previous_values ? 'status') OR previous_values->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress'))),
    new_values jsonb NOT NULL DEFAULT '{}' CHECK(jsonb_typeof(new_values)='object' AND new_values - 'status' = '{}'::jsonb AND (NOT (new_values ? 'status') OR new_values->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress'))),
    metadata jsonb NOT NULL DEFAULT '{}' CHECK(jsonb_typeof(metadata)='object' AND metadata - 'status' = '{}'::jsonb AND (NOT (metadata ? 'status') OR metadata->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress'))),
    occurred_at timestamptz NOT NULL DEFAULT now(),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX ON activity_logs (workspace_id,occurred_at);

CREATE INDEX ON activity_logs (workspace_id,actor_id);

CREATE INDEX ON activity_logs (correlation_id);

CREATE TABLE outbox_events (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    event_id uuid NOT NULL UNIQUE,
    event_type text NOT NULL,
    schema_version integer NOT NULL DEFAULT 1 CHECK(schema_version>0),
    project_id uuid,
    FOREIGN KEY(workspace_id,project_id) REFERENCES projects(workspace_id,id),
    aggregate_id uuid NOT NULL,
    payload jsonb NOT NULL CHECK(jsonb_typeof(payload)='object'),
    status text NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','publishing','published','failed')),
    retry_count integer NOT NULL DEFAULT 0 CHECK(retry_count>=0),
    available_at timestamptz NOT NULL DEFAULT now(),
    occurred_at timestamptz NOT NULL DEFAULT now(),
    published_at timestamptz,
    CHECK((status='published')=(published_at IS NOT NULL)),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX ON outbox_events (workspace_id,project_id);
CREATE INDEX pending_events ON outbox_events(available_at,id) WHERE status='pending';
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TABLE outbox_events, activity_logs, audit_logs;
SQL);
    }
};
