<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE projects
    ADD COLUMN lifecycle_stage text NOT NULL DEFAULT 'development'
        CHECK (lifecycle_stage IN ('development','pre_production','production','post_production','distribution','completed')),
    ADD COLUMN visibility text NOT NULL DEFAULT 'workspace'
        CHECK (visibility IN ('workspace','restricted')),
    ADD COLUMN actual_start_date date,
    ADD COLUMN actual_completion_date date,
    ADD COLUMN archived_by bigint,
    ADD COLUMN idempotency_key text,
    ADD CONSTRAINT projects_actual_dates_check
        CHECK (actual_completion_date IS NULL OR actual_start_date IS NULL OR actual_completion_date >= actual_start_date),
    ADD CONSTRAINT projects_archived_by_fkey
        FOREIGN KEY (workspace_id, archived_by) REFERENCES workspace_members(workspace_id, user_id);

CREATE UNIQUE INDEX projects_workspace_idempotency_key_unique
    ON projects (workspace_id, idempotency_key)
    WHERE idempotency_key IS NOT NULL;

CREATE INDEX projects_workspace_lifecycle_idx ON projects (workspace_id, lifecycle_stage);
CREATE INDEX projects_workspace_archived_idx ON projects (workspace_id, archived_at);

ALTER TABLE project_members
    ADD COLUMN responsibility text NOT NULL DEFAULT 'member'
        CHECK (responsibility IN ('lead','manager','coordinator','member','observer')),
    ADD CONSTRAINT project_members_workspace_id_unique UNIQUE (workspace_id, id);

ALTER TABLE production_phases
    DROP CONSTRAINT production_phases_project_id_code_key,
    DROP CONSTRAINT production_phases_code_check,
    ADD COLUMN name text,
    ADD COLUMN phase_type text NOT NULL DEFAULT 'standard'
        CHECK (phase_type IN ('standard','custom')),
    ADD COLUMN status text NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending','in_progress','completed','skipped')),
    ADD COLUMN actual_start_date date,
    ADD COLUMN actual_end_date date,
    ADD COLUMN notes text,
    ADD CONSTRAINT production_phases_actual_dates_check
        CHECK (actual_end_date IS NULL OR actual_start_date IS NULL OR actual_end_date >= actual_start_date),
    ADD CONSTRAINT production_phases_code_check
        CHECK (
            (phase_type = 'standard' AND code IN ('development','pre_production','production','post_production','distribution','completed'))
            OR (phase_type = 'custom' AND btrim(code) <> '')
        );

CREATE UNIQUE INDEX production_phases_project_standard_code_unique
    ON production_phases (project_id, code)
    WHERE phase_type = 'standard';

CREATE UNIQUE INDEX production_phases_project_custom_code_unique
    ON production_phases (project_id, code)
    WHERE phase_type = 'custom';

ALTER TABLE project_milestones
    ADD COLUMN assigned_project_member_id uuid,
    ADD COLUMN completed_by bigint,
    ADD CONSTRAINT project_milestones_assigned_member_fkey
        FOREIGN KEY (workspace_id, assigned_project_member_id) REFERENCES project_members(workspace_id, id) ON DELETE SET NULL,
    ADD CONSTRAINT project_milestones_completed_by_fkey
        FOREIGN KEY (workspace_id, completed_by) REFERENCES workspace_members(workspace_id, user_id);

ALTER TABLE project_tags
    ADD COLUMN normalized_name text GENERATED ALWAYS AS (lower(btrim(name))) STORED,
    ADD COLUMN color text NOT NULL DEFAULT 'slate'
        CHECK (color IN ('slate','violet','indigo','blue','emerald','amber','rose','cyan'));

CREATE UNIQUE INDEX project_tags_workspace_normalized_name_unique
    ON project_tags (workspace_id, normalized_name);

ALTER TABLE project_status_histories
    DROP CONSTRAINT project_status_histories_check,
    ADD COLUMN from_lifecycle_stage text
        CHECK (from_lifecycle_stage IN ('development','pre_production','production','post_production','distribution','completed')),
    ADD COLUMN to_lifecycle_stage text
        CHECK (to_lifecycle_stage IN ('development','pre_production','production','post_production','distribution','completed')),
    ADD COLUMN reason text,
    ADD CONSTRAINT project_status_histories_transition_check
        CHECK (from_status <> to_status OR (from_lifecycle_stage IS DISTINCT FROM to_lifecycle_stage));

ALTER TABLE audit_logs
    DROP CONSTRAINT audit_logs_entity_type_check,
    DROP CONSTRAINT audit_logs_event_name_check,
    DROP CONSTRAINT audit_logs_previous_values_check,
    DROP CONSTRAINT audit_logs_new_values_check,
    DROP CONSTRAINT audit_logs_metadata_check,
    ADD CONSTRAINT audit_logs_entity_type_check
        CHECK (entity_type IN ('workspace','project','member','role','invitation','milestone','user','phase','tag')),
    ADD CONSTRAINT audit_logs_event_name_check
        CHECK (event_name IN (
            'workspace.created','workspace.updated','ownership.transferred',
            'invitation.created','invitation.resent','invitation.revoked','invitation.accepted',
            'membership.updated','membership.removed','roles.assigned',
            'project.created','project.updated','project.status_changed','project.lifecycle_changed',
            'project.archived','project.restored','project.settings_updated',
            'project.member_assigned','project.member_updated','project.member_removed',
            'phase.created','phase.updated','phase.reordered',
            'milestone.created','milestone.updated','milestone.completed','milestone.reopened','milestone.deleted',
            'project.tags_updated'
        )),
    ADD CONSTRAINT audit_logs_previous_values_check
        CHECK (
            jsonb_typeof(previous_values) = 'object'
            AND previous_values - ARRAY['status','lifecycle_stage','title','visibility','responsibility'] = '{}'::jsonb
            AND (NOT (previous_values ? 'status') OR previous_values->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress','skipped'))
        ),
    ADD CONSTRAINT audit_logs_new_values_check
        CHECK (
            jsonb_typeof(new_values) = 'object'
            AND new_values - ARRAY['status','lifecycle_stage','title','visibility','responsibility'] = '{}'::jsonb
            AND (NOT (new_values ? 'status') OR new_values->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress','skipped'))
        ),
    ADD CONSTRAINT audit_logs_metadata_check
        CHECK (
            jsonb_typeof(metadata) = 'object'
            AND metadata - ARRAY['status','lifecycle_stage','reason','count','entity_title'] = '{}'::jsonb
            AND (NOT (metadata ? 'status') OR metadata->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress','skipped'))
        );

ALTER TABLE activity_logs
    DROP CONSTRAINT activity_logs_entity_type_check,
    DROP CONSTRAINT activity_logs_previous_values_check,
    DROP CONSTRAINT activity_logs_new_values_check,
    DROP CONSTRAINT activity_logs_metadata_check,
    ADD COLUMN event_name text
        CHECK (event_name IN (
            'workspace.created','workspace.updated','ownership.transferred',
            'invitation.created','invitation.resent','invitation.revoked','invitation.accepted',
            'membership.updated','membership.removed','roles.assigned',
            'project.created','project.updated','project.status_changed','project.lifecycle_changed',
            'project.archived','project.restored','project.settings_updated',
            'project.member_assigned','project.member_updated','project.member_removed',
            'phase.created','phase.updated','phase.reordered',
            'milestone.created','milestone.updated','milestone.completed','milestone.reopened','milestone.deleted',
            'project.tags_updated'
        )),
    ADD CONSTRAINT activity_logs_entity_type_check
        CHECK (entity_type IN ('workspace','project','member','role','invitation','milestone','user','phase','tag')),
    ADD CONSTRAINT activity_logs_previous_values_check
        CHECK (
            jsonb_typeof(previous_values) = 'object'
            AND previous_values - ARRAY['status','lifecycle_stage','title','visibility','responsibility'] = '{}'::jsonb
            AND (NOT (previous_values ? 'status') OR previous_values->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress','skipped'))
        ),
    ADD CONSTRAINT activity_logs_new_values_check
        CHECK (
            jsonb_typeof(new_values) = 'object'
            AND new_values - ARRAY['status','lifecycle_stage','title','visibility','responsibility'] = '{}'::jsonb
            AND (NOT (new_values ? 'status') OR new_values->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress','skipped'))
        ),
    ADD CONSTRAINT activity_logs_metadata_check
        CHECK (
            jsonb_typeof(metadata) = 'object'
            AND metadata - ARRAY['status','lifecycle_stage','reason','count','entity_title'] = '{}'::jsonb
            AND (NOT (metadata ? 'status') OR metadata->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress','skipped'))
        );
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE activity_logs
    DROP CONSTRAINT activity_logs_metadata_check,
    DROP CONSTRAINT activity_logs_new_values_check,
    DROP CONSTRAINT activity_logs_previous_values_check,
    DROP CONSTRAINT activity_logs_entity_type_check,
    DROP COLUMN event_name,
    ADD CONSTRAINT activity_logs_entity_type_check CHECK(entity_type IN ('workspace','project','member','role','invitation','milestone','user')),
    ADD CONSTRAINT activity_logs_previous_values_check CHECK(jsonb_typeof(previous_values)='object' AND previous_values - 'status' = '{}'::jsonb AND (NOT (previous_values ? 'status') OR previous_values->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress'))),
    ADD CONSTRAINT activity_logs_new_values_check CHECK(jsonb_typeof(new_values)='object' AND new_values - 'status' = '{}'::jsonb AND (NOT (new_values ? 'status') OR new_values->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress'))),
    ADD CONSTRAINT activity_logs_metadata_check CHECK(jsonb_typeof(metadata)='object' AND metadata - 'status' = '{}'::jsonb AND (NOT (metadata ? 'status') OR metadata->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress')));

ALTER TABLE audit_logs
    DROP CONSTRAINT audit_logs_metadata_check,
    DROP CONSTRAINT audit_logs_new_values_check,
    DROP CONSTRAINT audit_logs_previous_values_check,
    DROP CONSTRAINT audit_logs_event_name_check,
    DROP CONSTRAINT audit_logs_entity_type_check,
    ADD CONSTRAINT audit_logs_entity_type_check CHECK(entity_type IN ('workspace','project','member','role','invitation','milestone','user')),
    ADD CONSTRAINT audit_logs_event_name_check CHECK(event_name IN ('workspace.created','workspace.updated','ownership.transferred','invitation.created','invitation.resent','invitation.revoked','invitation.accepted','membership.updated','membership.removed','roles.assigned')),
    ADD CONSTRAINT audit_logs_previous_values_check CHECK(jsonb_typeof(previous_values)='object' AND previous_values - 'status' = '{}'::jsonb AND (NOT (previous_values ? 'status') OR previous_values->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress'))),
    ADD CONSTRAINT audit_logs_new_values_check CHECK(jsonb_typeof(new_values)='object' AND new_values - 'status' = '{}'::jsonb AND (NOT (new_values ? 'status') OR new_values->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress'))),
    ADD CONSTRAINT audit_logs_metadata_check CHECK(jsonb_typeof(metadata)='object' AND metadata - 'status' = '{}'::jsonb AND (NOT (metadata ? 'status') OR metadata->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress')));

ALTER TABLE project_status_histories
    DROP CONSTRAINT project_status_histories_transition_check,
    DROP COLUMN reason,
    DROP COLUMN to_lifecycle_stage,
    DROP COLUMN from_lifecycle_stage,
    ADD CONSTRAINT project_status_histories_check CHECK(from_status<>to_status);

DROP INDEX project_tags_workspace_normalized_name_unique;
ALTER TABLE project_tags DROP COLUMN color, DROP COLUMN normalized_name;

ALTER TABLE project_milestones
    DROP CONSTRAINT project_milestones_completed_by_fkey,
    DROP CONSTRAINT project_milestones_assigned_member_fkey,
    DROP COLUMN completed_by,
    DROP COLUMN assigned_project_member_id;

DROP INDEX production_phases_project_custom_code_unique;
DROP INDEX production_phases_project_standard_code_unique;
ALTER TABLE production_phases
    DROP CONSTRAINT production_phases_code_check,
    DROP CONSTRAINT production_phases_actual_dates_check,
    DROP COLUMN notes,
    DROP COLUMN actual_end_date,
    DROP COLUMN actual_start_date,
    DROP COLUMN status,
    DROP COLUMN phase_type,
    DROP COLUMN name,
    ADD CONSTRAINT production_phases_code_check CHECK(code IN ('development','pre_production','production','post_production','distribution','completed')),
    ADD CONSTRAINT production_phases_project_id_code_key UNIQUE (project_id, code);

ALTER TABLE project_members
    DROP CONSTRAINT project_members_workspace_id_unique,
    DROP COLUMN responsibility;

DROP INDEX projects_workspace_archived_idx;
DROP INDEX projects_workspace_lifecycle_idx;
DROP INDEX projects_workspace_idempotency_key_unique;
ALTER TABLE projects
    DROP CONSTRAINT projects_archived_by_fkey,
    DROP CONSTRAINT projects_actual_dates_check,
    DROP COLUMN idempotency_key,
    DROP COLUMN archived_by,
    DROP COLUMN actual_completion_date,
    DROP COLUMN actual_start_date,
    DROP COLUMN visibility,
    DROP COLUMN lifecycle_stage;
SQL);
    }
};
