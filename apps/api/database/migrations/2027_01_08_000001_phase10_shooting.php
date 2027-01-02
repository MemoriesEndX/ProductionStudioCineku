<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
-- 1. Shooting units (Main Unit, Second Unit, Custom)
CREATE TABLE shooting_units (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id),
    name text NOT NULL CHECK (btrim(name) <> ''),
    code text NOT NULL CHECK (btrim(code) <> ''),
    unit_type text NOT NULL DEFAULT 'main' CHECK (unit_type IN ('main','second','additional','custom')),
    description text,
    sort_order integer NOT NULL DEFAULT 100,
    archived_at timestamptz,
    archived_by bigint REFERENCES users(id),
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (project_id, code),
    UNIQUE (workspace_id, project_id, id)
);

-- 2. Shooting days (supports multiple units on same local date & overnight shoots)
CREATE TABLE shooting_days (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    shooting_unit_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id),
    FOREIGN KEY (workspace_id, project_id, shooting_unit_id) REFERENCES shooting_units(workspace_id, project_id, id),
    production_location_id uuid,
    FOREIGN KEY (workspace_id, project_id, production_location_id) REFERENCES production_locations(workspace_id, project_id, id) ON DELETE SET NULL,
    day_number integer NOT NULL CHECK (day_number >= 1),
    shooting_date date NOT NULL,
    timezone text NOT NULL DEFAULT 'Asia/Jakarta',
    general_call_at timestamptz,
    estimated_wrap_at timestamptz,
    actual_first_shot_at timestamptz,
    actual_wrap_at timestamptz,
    CHECK (estimated_wrap_at IS NULL OR general_call_at IS NULL OR estimated_wrap_at > general_call_at),
    CHECK (actual_wrap_at IS NULL OR actual_first_shot_at IS NULL OR actual_wrap_at >= actual_first_shot_at),
    notes text,
    status text NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','scheduled','confirmed','in_progress','wrapped','cancelled')),
    version integer NOT NULL DEFAULT 1 CHECK (version >= 1),
    archived_at timestamptz,
    archived_by bigint REFERENCES users(id),
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (shooting_unit_id, day_number),
    UNIQUE (workspace_id, project_id, id)
);

CREATE INDEX shooting_days_project_date_idx ON shooting_days (workspace_id, project_id, archived_at, shooting_date);

-- 3. Shooting stripboard strips (distinct from narrative scene stripboard)
CREATE TABLE shooting_strips (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    shooting_day_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, shooting_day_id) REFERENCES shooting_days(workspace_id, project_id, id),
    scene_id uuid,
    FOREIGN KEY (workspace_id, project_id, scene_id) REFERENCES scenes(workspace_id, project_id, id),
    strip_type text NOT NULL DEFAULT 'scene' CHECK (strip_type IN ('scene','setup','meal_break','company_move','prep','wrap')),
    label text NOT NULL CHECK (btrim(label) <> ''),
    starts_at timestamptz,
    ends_at timestamptz,
    CHECK (ends_at IS NULL OR starts_at IS NULL OR ends_at > starts_at),
    estimated_duration_seconds integer CHECK (estimated_duration_seconds IS NULL OR estimated_duration_seconds >= 0),
    sort_order integer NOT NULL DEFAULT 1000,
    version integer NOT NULL DEFAULT 1 CHECK (version >= 1),
    notes text,
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (workspace_id, project_id, id)
);

-- 4. Planned shots scheduled onto strips
CREATE TABLE shooting_strip_shots (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    strip_id uuid NOT NULL,
    shot_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, strip_id) REFERENCES shooting_strips(workspace_id, project_id, id) ON DELETE CASCADE,
    FOREIGN KEY (workspace_id, project_id, shot_id) REFERENCES shots(workspace_id, project_id, id),
    sort_order integer NOT NULL DEFAULT 1000,
    estimated_setup_seconds integer CHECK (estimated_setup_seconds IS NULL OR estimated_setup_seconds >= 0),
    estimated_shoot_seconds integer CHECK (estimated_shoot_seconds IS NULL OR estimated_shoot_seconds >= 0),
    created_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (strip_id, shot_id)
);

-- 5. Crew & cast call assignments (planned call != attendance)
CREATE TABLE shooting_call_assignments (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    shooting_day_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, shooting_day_id) REFERENCES shooting_days(workspace_id, project_id, id),
    call_type text NOT NULL CHECK (call_type IN ('crew','cast')),
    crew_profile_id uuid,
    FOREIGN KEY (workspace_id, crew_profile_id) REFERENCES crew_profiles(workspace_id, id),
    character_id uuid,
    FOREIGN KEY (workspace_id, project_id, character_id) REFERENCES characters(workspace_id, project_id, id),
    display_name text NOT NULL CHECK (btrim(display_name) <> ''),
    role_label text,
    call_time_at timestamptz,
    hmu_call_at timestamptz,
    wardrobe_call_at timestamptz,
    on_set_at timestamptz,
    estimated_release_at timestamptz,
    reporting_location text,
    instructions text,
    status text NOT NULL DEFAULT 'planned' CHECK (status IN ('planned','confirmed','released','cancelled')),
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

-- 6. Call sheets & immutable published revisions
CREATE TABLE call_sheets (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    shooting_day_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, shooting_day_id) REFERENCES shooting_days(workspace_id, project_id, id),
    title text NOT NULL CHECK (btrim(title) <> ''),
    parking_instructions text,
    emergency_info text,
    general_notes text,
    operational_contacts jsonb NOT NULL DEFAULT '[]'::jsonb CHECK (jsonb_typeof(operational_contacts) = 'array'),
    next_revision_number integer NOT NULL DEFAULT 1 CHECK (next_revision_number >= 1),
    version integer NOT NULL DEFAULT 1 CHECK (version >= 1),
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (shooting_day_id),
    UNIQUE (workspace_id, project_id, id)
);

CREATE TABLE call_sheet_revisions (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    call_sheet_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, call_sheet_id) REFERENCES call_sheets(workspace_id, project_id, id),
    revision_number integer NOT NULL CHECK (revision_number >= 1),
    status text NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','published','superseded','cancelled')),
    timezone text NOT NULL,
    snapshot_json jsonb NOT NULL DEFAULT '{}'::jsonb CHECK (jsonb_typeof(snapshot_json) = 'object'),
    content_hash text NOT NULL,
    published_at timestamptz,
    published_by bigint REFERENCES users(id),
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (call_sheet_id, revision_number)
);

-- 7. Shot executions (distinct from planned shots; supports pickups/reshoots)
CREATE TABLE shot_executions (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    shooting_day_id uuid NOT NULL,
    shot_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, shooting_day_id) REFERENCES shooting_days(workspace_id, project_id, id),
    FOREIGN KEY (workspace_id, project_id, shot_id) REFERENCES shots(workspace_id, project_id, id),
    status text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','setting_up','shooting','completed','deferred','omitted')),
    actual_started_at timestamptz,
    actual_completed_at timestamptz,
    next_take_number integer NOT NULL DEFAULT 1 CHECK (next_take_number >= 1),
    notes text,
    version integer NOT NULL DEFAULT 1 CHECK (version >= 1),
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (workspace_id, project_id, id)
);

-- 8. Takes (immutable take numbering, OK/NG/HOLD, preferred selection)
CREATE TABLE takes (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    shot_execution_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, shot_execution_id) REFERENCES shot_executions(workspace_id, project_id, id),
    take_number integer NOT NULL CHECK (take_number >= 1),
    camera_identifier text,
    slate_identifier text,
    roll_reference text,
    recorded_at timestamptz,
    duration_seconds integer CHECK (duration_seconds IS NULL OR duration_seconds >= 0),
    result text NOT NULL DEFAULT 'pending' CHECK (result IN ('pending','good','no_good','hold')),
    is_preferred boolean NOT NULL DEFAULT false,
    notes text,
    version integer NOT NULL DEFAULT 1 CHECK (version >= 1),
    archived_at timestamptz,
    archived_by bigint REFERENCES users(id),
    recorded_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (shot_execution_id, take_number)
);

-- 9. Continuity notes (plain text, safe rendering)
CREATE TABLE continuity_notes (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    shooting_day_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, shooting_day_id) REFERENCES shooting_days(workspace_id, project_id, id),
    scene_id uuid,
    FOREIGN KEY (workspace_id, project_id, scene_id) REFERENCES scenes(workspace_id, project_id, id),
    shot_execution_id uuid,
    FOREIGN KEY (workspace_id, project_id, shot_execution_id) REFERENCES shot_executions(workspace_id, project_id, id),
    category text NOT NULL DEFAULT 'general' CHECK (category IN ('wardrobe','makeup_hair','props','blocking','performance','camera','lighting','general')),
    body text NOT NULL CHECK (btrim(body) <> ''),
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

-- 10. Production issues
CREATE TABLE production_issues (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    shooting_day_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, shooting_day_id) REFERENCES shooting_days(workspace_id, project_id, id),
    task_id uuid,
    FOREIGN KEY (workspace_id, project_id, task_id) REFERENCES tasks(workspace_id, project_id, id),
    category text NOT NULL DEFAULT 'other' CHECK (category IN ('equipment','location','weather','cast','crew','schedule','continuity','safety','other')),
    severity text NOT NULL DEFAULT 'medium' CHECK (severity IN ('low','medium','high','critical')),
    description text NOT NULL CHECK (btrim(description) <> ''),
    status text NOT NULL DEFAULT 'open' CHECK (status IN ('open','in_progress','resolved','dismissed')),
    resolution_notes text,
    resolved_at timestamptz,
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

-- 11. Daily production reports (DPR) with immutable finalized snapshot
CREATE TABLE daily_production_reports (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    shooting_day_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, shooting_day_id) REFERENCES shooting_days(workspace_id, project_id, id),
    revision_number integer NOT NULL DEFAULT 1 CHECK (revision_number >= 1),
    status text NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','finalized')),
    notes text,
    snapshot_json jsonb NOT NULL DEFAULT '{}'::jsonb CHECK (jsonb_typeof(snapshot_json) = 'object'),
    finalized_at timestamptz,
    finalized_by bigint REFERENCES users(id),
    version integer NOT NULL DEFAULT 1 CHECK (version >= 1),
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (shooting_day_id, revision_number)
);

-- 12. Extend audit_logs & activity_logs constraints with Phase 10 events
ALTER TABLE audit_logs
    DROP CONSTRAINT audit_logs_entity_type_check,
    DROP CONSTRAINT audit_logs_event_name_check,
    ADD CONSTRAINT audit_logs_entity_type_check
        CHECK (entity_type IN ('workspace','project','member','role','invitation','milestone','user','phase','tag','crew','department','position','assignment','availability','rate','contract','task','workflow','comment','label','schedule','calendar','baseline','screenplay','scene','character','location','breakdown','shot','shooting_unit','shooting_day','shooting_strip','call_sheet','shot_execution','take','continuity_note','production_issue','production_report')),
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
            'baseline.created','baseline.archived',
            'screenplay.created','screenplay.updated','screenplay.archived','screenplay.revision_created','screenplay.revision_published','screenplay.import_applied',
            'scene.created','scene.updated','scene.reordered','scene.archived',
            'character.created','character.updated','character.archived',
            'location.created','location.updated','location.archived',
            'breakdown.category_created','breakdown.element_created','breakdown.element_updated','breakdown.updated',
            'shot.created','shot.updated','shot.status_changed','shot.approved','shot.reordered','shot.archived',
            'shooting_unit.created','shooting_unit.archived',
            'shooting_day.created','shooting_day.updated','shooting_day.status_changed','shooting_day.wrapped',
            'shooting_strip.created','shooting_strip.reordered',
            'call_sheet.created','call_sheet.updated','call_sheet.published',
            'shot_execution.created','shot_execution.updated',
            'take.created','take.updated','take.selected',
            'continuity_note.created',
            'production_issue.created','production_issue.resolved',
            'production_report.finalized'
        ));

ALTER TABLE activity_logs
    DROP CONSTRAINT activity_logs_entity_type_check,
    DROP CONSTRAINT activity_logs_event_name_check,
    ADD CONSTRAINT activity_logs_entity_type_check
        CHECK (entity_type IN ('workspace','project','member','role','invitation','milestone','user','phase','tag','crew','department','position','assignment','availability','rate','contract','task','workflow','comment','label','schedule','calendar','baseline','screenplay','scene','character','location','breakdown','shot','shooting_unit','shooting_day','shooting_strip','call_sheet','shot_execution','take','continuity_note','production_issue','production_report')),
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
            'baseline.created','baseline.archived',
            'screenplay.created','screenplay.updated','screenplay.archived','screenplay.revision_created','screenplay.revision_published','screenplay.import_applied',
            'scene.created','scene.updated','scene.reordered','scene.archived',
            'character.created','character.updated','character.archived',
            'location.created','location.updated','location.archived',
            'breakdown.category_created','breakdown.element_created','breakdown.element_updated','breakdown.updated',
            'shot.created','shot.updated','shot.status_changed','shot.approved','shot.reordered','shot.archived',
            'shooting_unit.created','shooting_unit.archived',
            'shooting_day.created','shooting_day.updated','shooting_day.status_changed','shooting_day.wrapped',
            'shooting_strip.created','shooting_strip.reordered',
            'call_sheet.created','call_sheet.updated','call_sheet.published',
            'shot_execution.created','shot_execution.updated',
            'take.created','take.updated','take.selected',
            'continuity_note.created',
            'production_issue.created','production_issue.resolved',
            'production_report.finalized'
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
        CHECK (entity_type IN ('workspace','project','member','role','invitation','milestone','user','phase','tag','crew','department','position','assignment','availability','rate','contract','task','workflow','comment','label','schedule','calendar','baseline','screenplay','scene','character','location','breakdown','shot')),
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
            'baseline.created','baseline.archived',
            'screenplay.created','screenplay.updated','screenplay.archived','screenplay.revision_created','screenplay.revision_published','screenplay.import_applied',
            'scene.created','scene.updated','scene.reordered','scene.archived',
            'character.created','character.updated','character.archived',
            'location.created','location.updated','location.archived',
            'breakdown.category_created','breakdown.element_created','breakdown.element_updated','breakdown.updated',
            'shot.created','shot.updated','shot.status_changed','shot.approved','shot.reordered','shot.archived'
        ));

ALTER TABLE audit_logs
    DROP CONSTRAINT audit_logs_event_name_check,
    DROP CONSTRAINT audit_logs_entity_type_check,
    ADD CONSTRAINT audit_logs_entity_type_check
        CHECK (entity_type IN ('workspace','project','member','role','invitation','milestone','user','phase','tag','crew','department','position','assignment','availability','rate','contract','task','workflow','comment','label','schedule','calendar','baseline','screenplay','scene','character','location','breakdown','shot')),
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
            'baseline.created','baseline.archived',
            'screenplay.created','screenplay.updated','screenplay.archived','screenplay.revision_created','screenplay.revision_published','screenplay.import_applied',
            'scene.created','scene.updated','scene.reordered','scene.archived',
            'character.created','character.updated','character.archived',
            'location.created','location.updated','location.archived',
            'breakdown.category_created','breakdown.element_created','breakdown.element_updated','breakdown.updated',
            'shot.created','shot.updated','shot.status_changed','shot.approved','shot.reordered','shot.archived'
        ));

DROP TABLE daily_production_reports, production_issues, continuity_notes, takes, shot_executions, call_sheet_revisions, call_sheets, shooting_call_assignments, shooting_strip_shots, shooting_strips, shooting_days, shooting_units;
SQL);
    }
};
