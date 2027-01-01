<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
-- 1. Extend existing departments table
ALTER TABLE departments
    ADD COLUMN code text,
    ADD COLUMN description text,
    ADD COLUMN color text NOT NULL DEFAULT 'slate'
        CHECK (color IN ('slate','violet','indigo','blue','emerald','amber','rose','cyan')),
    ADD COLUMN sort_order integer NOT NULL DEFAULT 0 CHECK (sort_order >= 0),
    ADD COLUMN is_template boolean NOT NULL DEFAULT false,
    ADD COLUMN archived_at timestamptz,
    ADD COLUMN archived_by bigint REFERENCES users(id);

UPDATE departments
SET code = lower(regexp_replace(btrim(name), '[^a-zA-Z0-9]+', '-', 'g'))
WHERE code IS NULL;

CREATE UNIQUE INDEX departments_workspace_code_unique
    ON departments (workspace_id, code)
    WHERE code IS NOT NULL;

CREATE INDEX departments_workspace_active_idx
    ON departments (workspace_id, archived_at, sort_order);

-- 2. Extend existing crew_positions table
ALTER TABLE crew_positions
    ADD COLUMN code text,
    ADD COLUMN description text,
    ADD COLUMN is_template boolean NOT NULL DEFAULT false,
    ADD COLUMN archived_at timestamptz,
    ADD COLUMN archived_by bigint REFERENCES users(id),
    ADD CONSTRAINT crew_positions_workspace_id_unique UNIQUE (workspace_id, id),
    ADD CONSTRAINT crew_positions_workspace_dept_id_unique UNIQUE (workspace_id, department_id, id);

UPDATE crew_positions
SET code = lower(regexp_replace(btrim(name), '[^a-zA-Z0-9]+', '-', 'g'))
WHERE code IS NULL;

CREATE UNIQUE INDEX crew_positions_dept_code_unique
    ON crew_positions (department_id, code)
    WHERE code IS NOT NULL;

-- 3. Create crew_profiles table
CREATE TABLE crew_profiles (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    classification text NOT NULL DEFAULT 'external'
        CHECK (classification IN ('internal','external')),
    workspace_member_id uuid,
    FOREIGN KEY (workspace_id, workspace_member_id) REFERENCES workspace_members(workspace_id, id),
    CHECK ((classification = 'internal') = (workspace_member_id IS NOT NULL)),
    display_name text NOT NULL CHECK (btrim(display_name) <> ''),
    professional_name text,
    bio text,
    primary_department_id uuid,
    FOREIGN KEY (workspace_id, primary_department_id) REFERENCES departments(workspace_id, id),
    primary_position_id uuid,
    FOREIGN KEY (workspace_id, primary_position_id) REFERENCES crew_positions(workspace_id, id),
    skills jsonb NOT NULL DEFAULT '[]' CHECK (jsonb_typeof(skills) = 'array'),
    experience_summary text,
    professional_email text,
    phone text,
    location text,
    portfolio_url text CHECK (portfolio_url IS NULL OR portfolio_url ~ '^https?://'),
    website_url text CHECK (website_url IS NULL OR website_url ~ '^https?://'),
    internal_notes text,
    idempotency_key text,
    metadata jsonb NOT NULL DEFAULT '{}' CHECK (jsonb_typeof(metadata) = 'object'),
    created_by bigint NOT NULL REFERENCES users(id),
    archived_at timestamptz,
    archived_by bigint REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    deleted_at timestamptz,
    UNIQUE (workspace_id, id)
);

CREATE UNIQUE INDEX crew_profiles_workspace_member_active_unique
    ON crew_profiles (workspace_id, workspace_member_id)
    WHERE workspace_member_id IS NOT NULL AND archived_at IS NULL AND deleted_at IS NULL;

CREATE UNIQUE INDEX crew_profiles_workspace_idempotency_key_unique
    ON crew_profiles (workspace_id, idempotency_key)
    WHERE idempotency_key IS NOT NULL;

CREATE INDEX crew_profiles_workspace_dept_idx
    ON crew_profiles (workspace_id, primary_department_id, archived_at);

CREATE INDEX crew_profiles_workspace_classification_idx
    ON crew_profiles (workspace_id, classification, archived_at);

-- 4. Create crew_assignments table
CREATE TABLE crew_assignments (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id),
    crew_profile_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, crew_profile_id) REFERENCES crew_profiles(workspace_id, id),
    department_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, department_id) REFERENCES departments(workspace_id, id),
    crew_position_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, department_id, crew_position_id) REFERENCES crew_positions(workspace_id, department_id, id),
    status text NOT NULL DEFAULT 'proposed'
        CHECK (status IN ('proposed','contacted','pending_confirmation','confirmed','declined','in_progress','completed','cancelled')),
    is_department_head boolean NOT NULL DEFAULT false,
    start_date date,
    end_date date,
    CHECK (end_date IS NULL OR start_date IS NULL OR end_date >= start_date),
    actual_start_date date,
    actual_end_date date,
    CHECK (actual_end_date IS NULL OR actual_start_date IS NULL OR actual_end_date >= actual_start_date),
    responsibilities text,
    notes text,
    negotiated_rate numeric(20,2) CHECK (negotiated_rate IS NULL OR (negotiated_rate >= 0 AND negotiated_rate <> 'NaN'::numeric)),
    rate_currency char(3) CHECK (rate_currency IS NULL OR rate_currency ~ '^[A-Z]{3}$'),
    rate_unit text CHECK (rate_unit IS NULL OR rate_unit IN ('hour','day','week','project')),
    idempotency_key text,
    metadata jsonb NOT NULL DEFAULT '{}' CHECK (jsonb_typeof(metadata) = 'object'),
    created_by bigint NOT NULL REFERENCES users(id),
    cancelled_at timestamptz,
    cancelled_by bigint REFERENCES users(id),
    cancellation_reason text,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    deleted_at timestamptz,
    UNIQUE (workspace_id, project_id, id)
);

CREATE UNIQUE INDEX crew_assignments_dept_head_unique
    ON crew_assignments (project_id, department_id)
    WHERE is_department_head = true AND status NOT IN ('cancelled','declined') AND deleted_at IS NULL;

CREATE UNIQUE INDEX crew_assignments_workspace_idempotency_key_unique
    ON crew_assignments (workspace_id, idempotency_key)
    WHERE idempotency_key IS NOT NULL;

CREATE INDEX crew_assignments_project_status_idx
    ON crew_assignments (workspace_id, project_id, status);

CREATE INDEX crew_assignments_crew_dates_idx
    ON crew_assignments (workspace_id, crew_profile_id, start_date, end_date);

-- 5. Create crew_availability table
CREATE TABLE crew_availability (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    crew_profile_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, crew_profile_id) REFERENCES crew_profiles(workspace_id, id),
    project_id uuid,
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id),
    start_date date NOT NULL,
    end_date date NOT NULL,
    CHECK (end_date >= start_date),
    status text NOT NULL DEFAULT 'available'
        CHECK (status IN ('available','tentative','unavailable')),
    reason text,
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX crew_availability_crew_dates_idx
    ON crew_availability (workspace_id, crew_profile_id, start_date, end_date);

-- 6. Create crew_rates table
CREATE TABLE crew_rates (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    crew_profile_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, crew_profile_id) REFERENCES crew_profiles(workspace_id, id),
    crew_position_id uuid,
    FOREIGN KEY (workspace_id, crew_position_id) REFERENCES crew_positions(workspace_id, id),
    amount numeric(20,2) NOT NULL CHECK (amount >= 0 AND amount <> 'NaN'::numeric),
    currency char(3) NOT NULL DEFAULT 'IDR' CHECK (currency ~ '^[A-Z]{3}$'),
    rate_unit text NOT NULL DEFAULT 'day' CHECK (rate_unit IN ('hour','day','week','project')),
    effective_from date NOT NULL,
    effective_until date,
    CHECK (effective_until IS NULL OR effective_until >= effective_from),
    notes text,
    created_by bigint NOT NULL REFERENCES users(id),
    archived_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX crew_rates_crew_effective_idx
    ON crew_rates (workspace_id, crew_profile_id, effective_from);

-- 7. Create crew_contracts table
CREATE TABLE crew_contracts (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id),
    crew_assignment_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, crew_assignment_id) REFERENCES crew_assignments(workspace_id, project_id, id),
    reference_number text NOT NULL CHECK (btrim(reference_number) <> ''),
    title text NOT NULL CHECK (btrim(title) <> ''),
    status text NOT NULL DEFAULT 'draft'
        CHECK (status IN ('draft','sent','under_review','signed','expired','terminated','cancelled')),
    effective_date date,
    expiration_date date,
    CHECK (expiration_date IS NULL OR effective_date IS NULL OR expiration_date >= effective_date),
    signed_date date,
    agreed_amount numeric(20,2) CHECK (agreed_amount IS NULL OR (agreed_amount >= 0 AND agreed_amount <> 'NaN'::numeric)),
    currency char(3) CHECK (currency IS NULL OR currency ~ '^[A-Z]{3}$'),
    rate_unit text CHECK (rate_unit IS NULL OR rate_unit IN ('hour','day','week','project')),
    notes text,
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (workspace_id, reference_number)
);

CREATE INDEX crew_contracts_assignment_idx
    ON crew_contracts (workspace_id, project_id, crew_assignment_id);

-- 8. Extend audit_logs & activity_logs constraints for Phase 5.1 phase.deleted and Phase 6 crew events
ALTER TABLE audit_logs
    DROP CONSTRAINT audit_logs_entity_type_check,
    DROP CONSTRAINT audit_logs_event_name_check,
    DROP CONSTRAINT audit_logs_previous_values_check,
    DROP CONSTRAINT audit_logs_new_values_check,
    DROP CONSTRAINT audit_logs_metadata_check,
    ADD CONSTRAINT audit_logs_entity_type_check
        CHECK (entity_type IN ('workspace','project','member','role','invitation','milestone','user','phase','tag','crew','department','position','assignment','availability','rate','contract')),
    ADD CONSTRAINT audit_logs_event_name_check
        CHECK (event_name IN (
            'workspace.created','workspace.updated','ownership.transferred',
            'invitation.created','invitation.resent','invitation.revoked','invitation.accepted',
            'membership.updated','membership.removed','roles.assigned',
            'project.created','project.updated','project.status_changed','project.lifecycle_changed',
            'project.archived','project.restored','project.settings_updated',
            'project.member_assigned','project.member_updated','project.member_removed',
            'phase.created','phase.updated','phase.reordered','phase.deleted',
            'milestone.created','milestone.updated','milestone.completed','milestone.reopened','milestone.deleted',
            'project.tags_updated',
            'crew.created','crew.updated','crew.archived','crew.restored','crew.linked',
            'department.created','department.updated','department.archived','department.restored',
            'position.created','position.updated','position.archived','position.restored',
            'assignment.created','assignment.updated','assignment.status_changed','assignment.cancelled',
            'department.leadership_changed',
            'availability.created','availability.updated','availability.deleted','availability.conflict_overridden',
            'rate.created','rate.updated','rate.archived',
            'contract.created','contract.updated'
        )),
    ADD CONSTRAINT audit_logs_previous_values_check
        CHECK (
            jsonb_typeof(previous_values) = 'object'
            AND previous_values - ARRAY['status','lifecycle_stage','title','visibility','responsibility'] = '{}'::jsonb
            AND (NOT (previous_values ? 'status') OR previous_values->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress','skipped','proposed','contacted','pending_confirmation','confirmed','declined','available','tentative','unavailable','sent','under_review','signed','terminated'))
        ),
    ADD CONSTRAINT audit_logs_new_values_check
        CHECK (
            jsonb_typeof(new_values) = 'object'
            AND new_values - ARRAY['status','lifecycle_stage','title','visibility','responsibility'] = '{}'::jsonb
            AND (NOT (new_values ? 'status') OR new_values->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress','skipped','proposed','contacted','pending_confirmation','confirmed','declined','available','tentative','unavailable','sent','under_review','signed','terminated'))
        ),
    ADD CONSTRAINT audit_logs_metadata_check
        CHECK (
            jsonb_typeof(metadata) = 'object'
            AND metadata - ARRAY['status','lifecycle_stage','reason','count','entity_title'] = '{}'::jsonb
            AND (NOT (metadata ? 'status') OR metadata->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress','skipped','proposed','contacted','pending_confirmation','confirmed','declined','available','tentative','unavailable','sent','under_review','signed','terminated'))
        );

ALTER TABLE activity_logs
    DROP CONSTRAINT activity_logs_entity_type_check,
    DROP CONSTRAINT activity_logs_event_name_check,
    DROP CONSTRAINT activity_logs_previous_values_check,
    DROP CONSTRAINT activity_logs_new_values_check,
    DROP CONSTRAINT activity_logs_metadata_check,
    ADD CONSTRAINT activity_logs_entity_type_check
        CHECK (entity_type IN ('workspace','project','member','role','invitation','milestone','user','phase','tag','crew','department','position','assignment','availability','rate','contract')),
    ADD CONSTRAINT activity_logs_event_name_check
        CHECK (event_name IN (
            'workspace.created','workspace.updated','ownership.transferred',
            'invitation.created','invitation.resent','invitation.revoked','invitation.accepted',
            'membership.updated','membership.removed','roles.assigned',
            'project.created','project.updated','project.status_changed','project.lifecycle_changed',
            'project.archived','project.restored','project.settings_updated',
            'project.member_assigned','project.member_updated','project.member_removed',
            'phase.created','phase.updated','phase.reordered','phase.deleted',
            'milestone.created','milestone.updated','milestone.completed','milestone.reopened','milestone.deleted',
            'project.tags_updated',
            'crew.created','crew.updated','crew.archived','crew.restored','crew.linked',
            'department.created','department.updated','department.archived','department.restored',
            'position.created','position.updated','position.archived','position.restored',
            'assignment.created','assignment.updated','assignment.status_changed','assignment.cancelled',
            'department.leadership_changed',
            'availability.created','availability.updated','availability.deleted','availability.conflict_overridden',
            'rate.created','rate.updated','rate.archived',
            'contract.created','contract.updated'
        )),
    ADD CONSTRAINT activity_logs_previous_values_check
        CHECK (
            jsonb_typeof(previous_values) = 'object'
            AND previous_values - ARRAY['status','lifecycle_stage','title','visibility','responsibility'] = '{}'::jsonb
            AND (NOT (previous_values ? 'status') OR previous_values->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress','skipped','proposed','contacted','pending_confirmation','confirmed','declined','available','tentative','unavailable','sent','under_review','signed','terminated'))
        ),
    ADD CONSTRAINT activity_logs_new_values_check
        CHECK (
            jsonb_typeof(new_values) = 'object'
            AND new_values - ARRAY['status','lifecycle_stage','title','visibility','responsibility'] = '{}'::jsonb
            AND (NOT (new_values ? 'status') OR new_values->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress','skipped','proposed','contacted','pending_confirmation','confirmed','declined','available','tentative','unavailable','sent','under_review','signed','terminated'))
        ),
    ADD CONSTRAINT activity_logs_metadata_check
        CHECK (
            jsonb_typeof(metadata) = 'object'
            AND metadata - ARRAY['status','lifecycle_stage','reason','count','entity_title'] = '{}'::jsonb
            AND (NOT (metadata ? 'status') OR metadata->>'status' IN ('draft','active','on_hold','completed','cancelled','archived','suspended','pending','revoked','accepted','expired','left','in_progress','skipped','proposed','contacted','pending_confirmation','confirmed','declined','available','tentative','unavailable','sent','under_review','signed','terminated'))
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
    DROP CONSTRAINT activity_logs_event_name_check,
    DROP CONSTRAINT activity_logs_entity_type_check,
    ADD CONSTRAINT activity_logs_entity_type_check
        CHECK (entity_type IN ('workspace','project','member','role','invitation','milestone','user','phase','tag')),
    ADD CONSTRAINT activity_logs_event_name_check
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

ALTER TABLE audit_logs
    DROP CONSTRAINT audit_logs_metadata_check,
    DROP CONSTRAINT audit_logs_new_values_check,
    DROP CONSTRAINT audit_logs_previous_values_check,
    DROP CONSTRAINT audit_logs_event_name_check,
    DROP CONSTRAINT audit_logs_entity_type_check,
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

DROP TABLE crew_contracts, crew_rates, crew_availability, crew_assignments, crew_profiles;

DROP INDEX IF EXISTS crew_positions_dept_code_unique;
ALTER TABLE crew_positions
    DROP CONSTRAINT IF EXISTS crew_positions_workspace_dept_id_unique,
    DROP CONSTRAINT IF EXISTS crew_positions_workspace_id_unique,
    DROP COLUMN IF EXISTS archived_by,
    DROP COLUMN IF EXISTS archived_at,
    DROP COLUMN IF EXISTS is_template,
    DROP COLUMN IF EXISTS description,
    DROP COLUMN IF EXISTS code;

DROP INDEX IF EXISTS departments_workspace_active_idx;
DROP INDEX IF EXISTS departments_workspace_code_unique;
ALTER TABLE departments
    DROP COLUMN IF EXISTS archived_by,
    DROP COLUMN IF EXISTS archived_at,
    DROP COLUMN IF EXISTS is_template,
    DROP COLUMN IF EXISTS sort_order,
    DROP COLUMN IF EXISTS color,
    DROP COLUMN IF EXISTS description,
    DROP COLUMN IF EXISTS code;
SQL);
    }
};
