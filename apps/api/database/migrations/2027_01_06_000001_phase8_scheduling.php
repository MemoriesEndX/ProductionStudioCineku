<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
-- 1. Working calendars (default Mon-Fri, configurable up to 7-day shooting schedules)
CREATE TABLE working_calendars (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    name text NOT NULL CHECK (btrim(name) <> ''),
    timezone text NOT NULL DEFAULT 'Asia/Jakarta',
    working_days jsonb NOT NULL DEFAULT '[1,2,3,4,5]'::jsonb
        CHECK (jsonb_typeof(working_days) = 'array' AND jsonb_array_length(working_days) >= 1),
    is_default boolean NOT NULL DEFAULT false,
    archived_at timestamptz,
    archived_by bigint REFERENCES users(id),
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (workspace_id, id)
);

CREATE UNIQUE INDEX working_calendars_workspace_default_unique
    ON working_calendars (workspace_id)
    WHERE is_default = true AND archived_at IS NULL;

-- 2. Calendar exceptions (holidays & special working days)
CREATE TABLE working_calendar_exceptions (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    working_calendar_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, working_calendar_id) REFERENCES working_calendars(workspace_id, id) ON DELETE CASCADE,
    exception_date date NOT NULL,
    exception_type text NOT NULL CHECK (exception_type IN ('holiday','working_day')),
    name text NOT NULL CHECK (btrim(name) <> ''),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (working_calendar_id, exception_date)
);

-- 3. Project schedule settings (authoritative schedule_version for preview/apply concurrency)
CREATE TABLE project_schedule_settings (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id),
    working_calendar_id uuid,
    FOREIGN KEY (workspace_id, working_calendar_id) REFERENCES working_calendars(workspace_id, id),
    default_mode text NOT NULL DEFAULT 'manual' CHECK (default_mode IN ('manual','automatic')),
    schedule_version integer NOT NULL DEFAULT 1 CHECK (schedule_version >= 1),
    enforce_project_bounds boolean NOT NULL DEFAULT false,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (project_id)
);

-- 4. Minimal scheduling fields on existing tasks (reusing start_date & due_date as authoritative dates)
ALTER TABLE tasks
    ADD COLUMN scheduling_mode text NOT NULL DEFAULT 'manual'
        CHECK (scheduling_mode IN ('manual','automatic')),
    ADD COLUMN duration_days integer
        CHECK (duration_days IS NULL OR duration_days >= 0),
    ADD COLUMN is_milestone boolean NOT NULL DEFAULT false;

-- 5. Production calendar events (distinct from tasks, milestones, and Phase 10 call sheets)
CREATE TABLE production_calendar_events (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid,
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id),
    production_phase_id uuid,
    FOREIGN KEY (workspace_id, project_id, production_phase_id) REFERENCES production_phases(workspace_id, project_id, id) ON DELETE SET NULL,
    title text NOT NULL CHECK (btrim(title) <> ''),
    description text,
    category text NOT NULL DEFAULT 'meeting'
        CHECK (category IN ('meeting','casting','rehearsal','scouting','equipment','production','review','delivery','other')),
    starts_at timestamptz NOT NULL,
    ends_at timestamptz NOT NULL,
    CHECK (ends_at > starts_at),
    is_all_day boolean NOT NULL DEFAULT false,
    timezone text NOT NULL DEFAULT 'Asia/Jakarta',
    location text,
    status text NOT NULL DEFAULT 'scheduled' CHECK (status IN ('scheduled','completed','cancelled')),
    archived_at timestamptz,
    archived_by bigint REFERENCES users(id),
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (workspace_id, id)
);

CREATE INDEX production_calendar_events_ws_range_idx
    ON production_calendar_events (workspace_id, archived_at, starts_at, ends_at);

CREATE INDEX production_calendar_events_project_idx
    ON production_calendar_events (workspace_id, project_id, starts_at);

-- 6. Immutable schedule baselines & snapshots
CREATE TABLE schedule_baselines (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id),
    name text NOT NULL CHECK (btrim(name) <> ''),
    description text,
    schedule_version integer NOT NULL CHECK (schedule_version >= 1),
    calculated_finish date,
    calendar_snapshot jsonb NOT NULL DEFAULT '{}'::jsonb CHECK (jsonb_typeof(calendar_snapshot) = 'object'),
    created_by bigint NOT NULL REFERENCES users(id),
    archived_at timestamptz,
    archived_by bigint REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (workspace_id, project_id, id)
);

CREATE TABLE schedule_baseline_items (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    baseline_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, baseline_id) REFERENCES schedule_baselines(workspace_id, project_id, id) ON DELETE CASCADE,
    task_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, task_id) REFERENCES tasks(workspace_id, project_id, id),
    task_code text NOT NULL,
    title text NOT NULL,
    planned_start date,
    planned_finish date,
    duration_days integer CHECK (duration_days IS NULL OR duration_days >= 0),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (baseline_id, task_id)
);

-- 7. Extend audit_logs & activity_logs constraints with Phase 8 scheduling events
ALTER TABLE audit_logs
    DROP CONSTRAINT audit_logs_entity_type_check,
    DROP CONSTRAINT audit_logs_event_name_check,
    ADD CONSTRAINT audit_logs_entity_type_check
        CHECK (entity_type IN ('workspace','project','member','role','invitation','milestone','user','phase','tag','crew','department','position','assignment','availability','rate','contract','task','workflow','comment','label','schedule','calendar','baseline')),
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
            'contract.created','contract.updated',
            'task.created','task.updated','task.moved','task.status_changed','task.assigned','task.unassigned',
            'task.archived','task.restored','task.dependency_added','task.dependency_removed','task.dependency_overridden',
            'workflow.status_created','workflow.status_updated','workflow.reordered','workflow.status_archived','workflow.status_restored',
            'comment.created','comment.updated','comment.deleted',
            'schedule.settings_updated','schedule.applied',
            'calendar.created','calendar.updated','calendar.archived','calendar.event_created','calendar.event_updated','calendar.event_archived',
            'baseline.created','baseline.archived'
        ));

ALTER TABLE activity_logs
    DROP CONSTRAINT activity_logs_entity_type_check,
    DROP CONSTRAINT activity_logs_event_name_check,
    ADD CONSTRAINT activity_logs_entity_type_check
        CHECK (entity_type IN ('workspace','project','member','role','invitation','milestone','user','phase','tag','crew','department','position','assignment','availability','rate','contract','task','workflow','comment','label','schedule','calendar','baseline')),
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
            'contract.created','contract.updated',
            'task.created','task.updated','task.moved','task.status_changed','task.assigned','task.unassigned',
            'task.archived','task.restored','task.dependency_added','task.dependency_removed','task.dependency_overridden',
            'workflow.status_created','workflow.status_updated','workflow.reordered','workflow.status_archived','workflow.status_restored',
            'comment.created','comment.updated','comment.deleted',
            'schedule.settings_updated','schedule.applied',
            'calendar.created','calendar.updated','calendar.archived','calendar.event_created','calendar.event_updated','calendar.event_archived',
            'baseline.created','baseline.archived'
        ));
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE activity_logs
    DROP CONSTRAINT activity_logs_event_name_check,
    DROP CONSTRAINT activity_logs_entity_type_check,
    ADD CONSTRAINT activity_logs_entity_type_check
        CHECK (entity_type IN ('workspace','project','member','role','invitation','milestone','user','phase','tag','crew','department','position','assignment','availability','rate','contract','task','workflow','comment','label')),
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
            'contract.created','contract.updated',
            'task.created','task.updated','task.moved','task.status_changed','task.assigned','task.unassigned',
            'task.archived','task.restored','task.dependency_added','task.dependency_removed','task.dependency_overridden',
            'workflow.status_created','workflow.status_updated','workflow.reordered','workflow.status_archived','workflow.status_restored',
            'comment.created','comment.updated','comment.deleted'
        ));

ALTER TABLE audit_logs
    DROP CONSTRAINT audit_logs_event_name_check,
    DROP CONSTRAINT audit_logs_entity_type_check,
    ADD CONSTRAINT audit_logs_entity_type_check
        CHECK (entity_type IN ('workspace','project','member','role','invitation','milestone','user','phase','tag','crew','department','position','assignment','availability','rate','contract','task','workflow','comment','label')),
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
            'contract.created','contract.updated',
            'task.created','task.updated','task.moved','task.status_changed','task.assigned','task.unassigned',
            'task.archived','task.restored','task.dependency_added','task.dependency_removed','task.dependency_overridden',
            'workflow.status_created','workflow.status_updated','workflow.reordered','workflow.status_archived','workflow.status_restored',
            'comment.created','comment.updated','comment.deleted'
        ));

DROP TABLE schedule_baseline_items, schedule_baselines, production_calendar_events, project_schedule_settings, working_calendar_exceptions, working_calendars;

ALTER TABLE tasks
    DROP COLUMN IF EXISTS is_milestone,
    DROP COLUMN IF EXISTS duration_days,
    DROP COLUMN IF EXISTS scheduling_mode;
SQL);
    }
};
