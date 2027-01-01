<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
-- 1. Screenplays
CREATE TABLE screenplays (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id),
    title text NOT NULL CHECK (btrim(title) <> ''),
    subtitle text,
    author_name text,
    description text,
    language text NOT NULL DEFAULT 'id-ID',
    screenplay_type text NOT NULL DEFAULT 'short_film'
        CHECK (screenplay_type IN ('feature_film','short_film','documentary','web_series','commercial','music_video','student_film','other')),
    status text NOT NULL DEFAULT 'draft'
        CHECK (status IN ('draft','active','locked','archived')),
    next_revision_number integer NOT NULL DEFAULT 1 CHECK (next_revision_number >= 1),
    version integer NOT NULL DEFAULT 1 CHECK (version >= 1),
    archived_at timestamptz,
    archived_by bigint REFERENCES users(id),
    created_by bigint NOT NULL REFERENCES users(id),
    updated_by bigint REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (workspace_id, project_id, id)
);

-- 2. Screenplay revisions (immutable once published)
CREATE TABLE screenplay_revisions (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    screenplay_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, screenplay_id) REFERENCES screenplays(workspace_id, project_id, id),
    revision_number integer NOT NULL CHECK (revision_number >= 1),
    label text NOT NULL CHECK (btrim(label) <> ''),
    notes text,
    source_format text NOT NULL DEFAULT 'fountain' CHECK (source_format IN ('plain_text','fountain')),
    source_text text NOT NULL,
    content_hash text NOT NULL,
    status text NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','published')),
    published_at timestamptz,
    published_by bigint REFERENCES users(id),
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (screenplay_id, revision_number),
    UNIQUE (workspace_id, project_id, id)
);

-- 3. Physical production locations (distinct from fictional story locations)
CREATE TABLE production_locations (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id),
    name text NOT NULL CHECK (btrim(name) <> ''),
    description text,
    address_text text,
    int_ext text NOT NULL DEFAULT 'int' CHECK (int_ext IN ('int','ext','int_ext','ext_int','other')),
    status text NOT NULL DEFAULT 'proposed' CHECK (status IN ('proposed','scouting','under_review','confirmed','unavailable','archived')),
    notes text,
    archived_at timestamptz,
    archived_by bigint REFERENCES users(id),
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (workspace_id, project_id, id)
);

-- 4. Fictional characters & optional cast link to existing crew_profiles
CREATE TABLE characters (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id),
    name text NOT NULL CHECK (btrim(name) <> ''),
    alternate_names text,
    description text,
    character_type text NOT NULL DEFAULT 'supporting' CHECK (character_type IN ('lead','supporting','minor','background','voice','other')),
    crew_profile_id uuid,
    FOREIGN KEY (workspace_id, crew_profile_id) REFERENCES crew_profiles(workspace_id, id),
    casting_status text NOT NULL DEFAULT 'unassigned' CHECK (casting_status IN ('unassigned','proposed','audition_planned','under_consideration','confirmed','released')),
    notes text,
    archived_at timestamptz,
    archived_by bigint REFERENCES users(id),
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (workspace_id, project_id, id)
);

-- 5. Stable scenes (identity independent of revision content)
CREATE TABLE scenes (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    screenplay_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, screenplay_id) REFERENCES screenplays(workspace_id, project_id, id),
    last_revision_id uuid,
    FOREIGN KEY (workspace_id, project_id, last_revision_id) REFERENCES screenplay_revisions(workspace_id, project_id, id),
    production_location_id uuid,
    FOREIGN KEY (workspace_id, project_id, production_location_id) REFERENCES production_locations(workspace_id, project_id, id) ON DELETE SET NULL,
    production_phase_id uuid,
    FOREIGN KEY (workspace_id, project_id, production_phase_id) REFERENCES production_phases(workspace_id, project_id, id) ON DELETE SET NULL,
    scene_number text NOT NULL CHECK (btrim(scene_number) <> ''),
    heading text NOT NULL CHECK (btrim(heading) <> ''),
    int_ext text NOT NULL DEFAULT 'int' CHECK (int_ext IN ('int','ext','int_ext','ext_int','other')),
    story_location text,
    time_of_day text NOT NULL DEFAULT 'day' CHECK (time_of_day IN ('day','night','dawn','dusk','morning','afternoon','evening','continuous','later','other')),
    synopsis text,
    script_text text NOT NULL DEFAULT '',
    sort_order integer NOT NULL DEFAULT 1000,
    estimated_duration_seconds integer CHECK (estimated_duration_seconds IS NULL OR estimated_duration_seconds >= 0),
    page_estimate numeric(5,2) CHECK (page_estimate IS NULL OR page_estimate >= 0),
    status text NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','breakdown_pending','breakdown_in_progress','breakdown_completed','ready_for_review','approved','archived')),
    version integer NOT NULL DEFAULT 1 CHECK (version >= 1),
    archived_at timestamptz,
    archived_by bigint REFERENCES users(id),
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (workspace_id, project_id, id)
);

CREATE INDEX scenes_screenplay_order_idx ON scenes (workspace_id, project_id, screenplay_id, archived_at, sort_order);

-- 6. Scene <-> Character appearances
CREATE TABLE scene_characters (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    scene_id uuid NOT NULL,
    character_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, scene_id) REFERENCES scenes(workspace_id, project_id, id) ON DELETE CASCADE,
    FOREIGN KEY (workspace_id, project_id, character_id) REFERENCES characters(workspace_id, project_id, id) ON DELETE CASCADE,
    created_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (scene_id, character_id)
);

-- 7. Breakdown categories (project-scoped, idempotent defaults)
CREATE TABLE breakdown_categories (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id),
    department_id uuid REFERENCES departments(id),
    code text NOT NULL CHECK (btrim(code) <> ''),
    name text NOT NULL CHECK (btrim(name) <> ''),
    color text NOT NULL DEFAULT 'violet',
    sort_order integer NOT NULL DEFAULT 0,
    archived_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (project_id, code),
    UNIQUE (workspace_id, project_id, id)
);

-- 8. Reusable breakdown elements
CREATE TABLE breakdown_elements (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    category_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, category_id) REFERENCES breakdown_categories(workspace_id, project_id, id),
    department_id uuid REFERENCES departments(id),
    name text NOT NULL CHECK (btrim(name) <> ''),
    description text,
    default_unit text,
    notes text,
    status text NOT NULL DEFAULT 'active' CHECK (status IN ('active','archived')),
    archived_at timestamptz,
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (workspace_id, project_id, id)
);

-- 9. Scene-specific breakdown associations
CREATE TABLE scene_breakdown_elements (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    scene_id uuid NOT NULL,
    element_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, scene_id) REFERENCES scenes(workspace_id, project_id, id),
    FOREIGN KEY (workspace_id, project_id, element_id) REFERENCES breakdown_elements(workspace_id, project_id, id),
    quantity numeric(10,2) CHECK (quantity IS NULL OR quantity >= 0),
    unit text,
    is_required boolean NOT NULL DEFAULT true,
    notes text,
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (scene_id, element_id)
);

-- 10. Manual screenplay text annotations (UTF-16 / Unicode codepoint safe offset semantics)
CREATE TABLE script_annotations (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    scene_id uuid NOT NULL,
    revision_id uuid,
    element_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, scene_id) REFERENCES scenes(workspace_id, project_id, id),
    FOREIGN KEY (workspace_id, project_id, revision_id) REFERENCES screenplay_revisions(workspace_id, project_id, id),
    FOREIGN KEY (workspace_id, project_id, element_id) REFERENCES breakdown_elements(workspace_id, project_id, id),
    selected_text text NOT NULL CHECK (btrim(selected_text) <> ''),
    start_offset integer NOT NULL CHECK (start_offset >= 0),
    end_offset integer NOT NULL CHECK (end_offset > start_offset),
    is_stale boolean NOT NULL DEFAULT false,
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

-- 11. Shots (scene-scoped cinematography planning)
CREATE TABLE shots (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    scene_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, scene_id) REFERENCES scenes(workspace_id, project_id, id),
    shot_code text NOT NULL CHECK (btrim(shot_code) <> ''),
    description text NOT NULL CHECK (btrim(description) <> ''),
    shot_size text CHECK (shot_size IS NULL OR shot_size IN ('ews','ws','fs','mws','ms','mcu','cu','ecu','insert','two_shot','ots','pov','other')),
    camera_angle text CHECK (camera_angle IS NULL OR camera_angle IN ('eye_level','high','low','overhead','ground','dutch','shoulder','other')),
    camera_movement text CHECK (camera_movement IS NULL OR camera_movement IN ('static','pan','tilt','dolly_in','dolly_out','truck','pedestal','crane','handheld','tracking','orbit','zoom','other')),
    camera_support text CHECK (camera_support IS NULL OR camera_support IN ('tripod','handheld','shoulder_rig','gimbal','dolly','slider','crane','drone','other')),
    focal_length_mm numeric(6,1) CHECK (focal_length_mm IS NULL OR (focal_length_mm >= 4 AND focal_length_mm <= 2000)),
    frame_rate_fps numeric(6,3) CHECK (frame_rate_fps IS NULL OR (frame_rate_fps >= 1 AND frame_rate_fps <= 1000)),
    estimated_duration_seconds integer CHECK (estimated_duration_seconds IS NULL OR estimated_duration_seconds >= 0),
    aspect_ratio text,
    camera_identifier text,
    lens_notes text,
    lighting_notes text,
    audio_notes text,
    production_notes text,
    priority text NOT NULL DEFAULT 'medium' CHECK (priority IN ('none','low','medium','high','urgent')),
    status text NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','planned','in_review','approved','revision_requested','archived')),
    sort_order integer NOT NULL DEFAULT 1000,
    version integer NOT NULL DEFAULT 1 CHECK (version >= 1),
    approved_by bigint REFERENCES users(id),
    approved_at timestamptz,
    archived_at timestamptz,
    archived_by bigint REFERENCES users(id),
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (scene_id, shot_code),
    UNIQUE (workspace_id, project_id, id)
);

CREATE INDEX shots_scene_order_idx ON shots (workspace_id, project_id, scene_id, archived_at, sort_order);

-- 12. Shot status history
CREATE TABLE shot_status_histories (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    shot_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, shot_id) REFERENCES shots(workspace_id, project_id, id),
    from_status text,
    to_status text NOT NULL,
    reason text,
    actor_id bigint NOT NULL REFERENCES users(id),
    changed_at timestamptz NOT NULL DEFAULT now()
);

-- 13. Task integrations (cross-project prevented by composite FKs)
CREATE TABLE scene_task_links (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    scene_id uuid NOT NULL,
    task_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, scene_id) REFERENCES scenes(workspace_id, project_id, id) ON DELETE CASCADE,
    FOREIGN KEY (workspace_id, project_id, task_id) REFERENCES tasks(workspace_id, project_id, id) ON DELETE CASCADE,
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (scene_id, task_id)
);

CREATE TABLE shot_task_links (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    shot_id uuid NOT NULL,
    task_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, shot_id) REFERENCES shots(workspace_id, project_id, id) ON DELETE CASCADE,
    FOREIGN KEY (workspace_id, project_id, task_id) REFERENCES tasks(workspace_id, project_id, id) ON DELETE CASCADE,
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (shot_id, task_id)
);

-- 14. Extend audit_logs & activity_logs constraints with Phase 9 events
ALTER TABLE audit_logs
    DROP CONSTRAINT audit_logs_entity_type_check,
    DROP CONSTRAINT audit_logs_event_name_check,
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

ALTER TABLE activity_logs
    DROP CONSTRAINT activity_logs_entity_type_check,
    DROP CONSTRAINT activity_logs_event_name_check,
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
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE activity_logs
    DROP CONSTRAINT activity_logs_event_name_check,
    DROP CONSTRAINT activity_logs_entity_type_check,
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

ALTER TABLE audit_logs
    DROP CONSTRAINT audit_logs_event_name_check,
    DROP CONSTRAINT audit_logs_entity_type_check,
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

DROP TABLE shot_task_links, scene_task_links, shot_status_histories, shots, script_annotations, scene_breakdown_elements, breakdown_elements, breakdown_categories, scene_characters, scenes, characters, production_locations, screenplay_revisions, screenplays;
SQL);
    }
};
