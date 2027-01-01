<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
-- 1. Project-scoped task workflows with atomic task counter
CREATE TABLE task_workflows (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id),
    name text NOT NULL DEFAULT 'Default Production Workflow' CHECK (btrim(name) <> ''),
    next_task_number integer NOT NULL DEFAULT 1 CHECK (next_task_number >= 1),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (project_id),
    UNIQUE (workspace_id, project_id, id)
);

-- 2. Workflow statuses (Kanban columns)
CREATE TABLE task_statuses (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    workflow_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, workflow_id) REFERENCES task_workflows(workspace_id, project_id, id),
    name text NOT NULL CHECK (btrim(name) <> ''),
    code text NOT NULL CHECK (btrim(code) <> ''),
    description text,
    color text NOT NULL DEFAULT 'slate'
        CHECK (color IN ('slate','violet','indigo','blue','emerald','amber','rose','cyan')),
    category text NOT NULL DEFAULT 'not_started'
        CHECK (category IN ('not_started','active','review','completed','cancelled')),
    sort_order integer NOT NULL DEFAULT 0 CHECK (sort_order >= 0),
    is_default boolean NOT NULL DEFAULT false,
    archived_at timestamptz,
    archived_by bigint REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (workflow_id, code),
    UNIQUE (workspace_id, project_id, id)
);

CREATE INDEX task_statuses_workflow_order_idx
    ON task_statuses (workflow_id, archived_at, sort_order);

-- Add composite unique on project_milestones for task FK
ALTER TABLE project_milestones
    ADD CONSTRAINT project_milestones_workspace_project_id_unique UNIQUE (workspace_id, project_id, id);

-- 3. Tasks (supports 1-level subtasks via parent_task_id)
CREATE TABLE tasks (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id),
    workflow_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, workflow_id) REFERENCES task_workflows(workspace_id, project_id, id),
    status_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, status_id) REFERENCES task_statuses(workspace_id, project_id, id),
    task_number integer NOT NULL CHECK (task_number >= 1),
    task_code text NOT NULL CHECK (btrim(task_code) <> ''),
    title text NOT NULL CHECK (btrim(title) <> ''),
    description text,
    priority text NOT NULL DEFAULT 'none'
        CHECK (priority IN ('none','low','medium','high','urgent')),
    production_phase_id uuid,
    FOREIGN KEY (workspace_id, project_id, production_phase_id) REFERENCES production_phases(workspace_id, project_id, id) ON DELETE SET NULL,
    department_id uuid,
    FOREIGN KEY (workspace_id, department_id) REFERENCES departments(workspace_id, id) ON DELETE SET NULL,
    milestone_id uuid,
    FOREIGN KEY (workspace_id, project_id, milestone_id) REFERENCES project_milestones(workspace_id, project_id, id) ON DELETE SET NULL,
    parent_task_id uuid,
    start_date date,
    due_date date,
    CHECK (due_date IS NULL OR start_date IS NULL OR due_date >= start_date),
    completed_at timestamptz,
    position integer NOT NULL DEFAULT 1000 CHECK (position >= 0),
    version integer NOT NULL DEFAULT 1 CHECK (version >= 1),
    idempotency_key text,
    metadata jsonb NOT NULL DEFAULT '{}' CHECK (jsonb_typeof(metadata) = 'object'),
    created_by bigint NOT NULL REFERENCES users(id),
    updated_by bigint REFERENCES users(id),
    archived_at timestamptz,
    archived_by bigint REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    deleted_at timestamptz,
    UNIQUE (project_id, task_number),
    UNIQUE (project_id, task_code),
    UNIQUE (workspace_id, project_id, id),
    CHECK (parent_task_id IS NULL OR parent_task_id <> id)
);

ALTER TABLE tasks
    ADD CONSTRAINT tasks_parent_fkey
    FOREIGN KEY (workspace_id, project_id, parent_task_id) REFERENCES tasks(workspace_id, project_id, id) ON DELETE SET NULL;

CREATE UNIQUE INDEX tasks_workspace_idempotency_key_unique
    ON tasks (workspace_id, idempotency_key)
    WHERE idempotency_key IS NOT NULL;

CREATE INDEX tasks_board_idx
    ON tasks (workspace_id, project_id, status_id, archived_at, position);

CREATE INDEX tasks_project_due_idx
    ON tasks (workspace_id, project_id, due_date, priority);

CREATE INDEX tasks_parent_idx
    ON tasks (workspace_id, project_id, parent_task_id)
    WHERE parent_task_id IS NOT NULL;

-- 4. Task assignees (project member OR crew assignment)
CREATE TABLE task_assignees (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id),
    task_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, task_id) REFERENCES tasks(workspace_id, project_id, id) ON DELETE CASCADE,
    project_member_id uuid,
    FOREIGN KEY (workspace_id, project_member_id) REFERENCES project_members(workspace_id, id) ON DELETE CASCADE,
    crew_assignment_id uuid,
    FOREIGN KEY (workspace_id, project_id, crew_assignment_id) REFERENCES crew_assignments(workspace_id, project_id, id) ON DELETE CASCADE,
    CHECK ((project_member_id IS NOT NULL) <> (crew_assignment_id IS NOT NULL)),
    assigned_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE UNIQUE INDEX task_assignees_member_unique
    ON task_assignees (task_id, project_member_id)
    WHERE project_member_id IS NOT NULL;

CREATE UNIQUE INDEX task_assignees_crew_unique
    ON task_assignees (task_id, crew_assignment_id)
    WHERE crew_assignment_id IS NOT NULL;

-- 5. Task checklist items
CREATE TABLE task_checklist_items (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    task_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, task_id) REFERENCES tasks(workspace_id, project_id, id) ON DELETE CASCADE,
    title text NOT NULL CHECK (btrim(title) <> ''),
    is_completed boolean NOT NULL DEFAULT false,
    sort_order integer NOT NULL DEFAULT 0 CHECK (sort_order >= 0),
    completed_by bigint REFERENCES users(id),
    completed_at timestamptz,
    CHECK (is_completed = (completed_at IS NOT NULL)),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX task_checklist_items_task_order_idx
    ON task_checklist_items (task_id, sort_order);

-- 6. Directed finish-to-start dependencies
CREATE TABLE task_dependencies (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    task_id uuid NOT NULL,
    depends_on_task_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, task_id) REFERENCES tasks(workspace_id, project_id, id) ON DELETE CASCADE,
    FOREIGN KEY (workspace_id, project_id, depends_on_task_id) REFERENCES tasks(workspace_id, project_id, id) ON DELETE CASCADE,
    CHECK (task_id <> depends_on_task_id),
    UNIQUE (task_id, depends_on_task_id),
    created_by bigint NOT NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX task_dependencies_depends_on_idx
    ON task_dependencies (project_id, depends_on_task_id);

-- 7. Project-scoped task labels (distinct from workspace project_tags)
CREATE TABLE task_labels (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id),
    name text NOT NULL CHECK (btrim(name) <> ''),
    normalized_name text GENERATED ALWAYS AS (lower(btrim(name))) STORED,
    color text NOT NULL DEFAULT 'slate'
        CHECK (color IN ('slate','violet','indigo','blue','emerald','amber','rose','cyan')),
    description text,
    archived_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (project_id, normalized_name),
    UNIQUE (workspace_id, project_id, id)
);

CREATE TABLE task_label_assignments (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    task_id uuid NOT NULL,
    task_label_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, task_id) REFERENCES tasks(workspace_id, project_id, id) ON DELETE CASCADE,
    FOREIGN KEY (workspace_id, project_id, task_label_id) REFERENCES task_labels(workspace_id, project_id, id) ON DELETE CASCADE,
    UNIQUE (task_id, task_label_id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

-- 8. Plain-text task comments
CREATE TABLE task_comments (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    task_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, task_id) REFERENCES tasks(workspace_id, project_id, id) ON DELETE CASCADE,
    author_id bigint NOT NULL REFERENCES users(id),
    body text NOT NULL CHECK (btrim(body) <> ''),
    edited_at timestamptz,
    moderated_by bigint REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    deleted_at timestamptz
);

CREATE INDEX task_comments_task_created_idx
    ON task_comments (task_id, created_at);

-- 9. Task status transition histories
CREATE TABLE task_status_histories (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    task_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, task_id) REFERENCES tasks(workspace_id, project_id, id) ON DELETE CASCADE,
    from_status_id uuid,
    to_status_id uuid NOT NULL,
    FOREIGN KEY (workspace_id, project_id, from_status_id) REFERENCES task_statuses(workspace_id, project_id, id),
    FOREIGN KEY (workspace_id, project_id, to_status_id) REFERENCES task_statuses(workspace_id, project_id, id),
    changed_by bigint NOT NULL REFERENCES users(id),
    reason text,
    changed_at timestamptz NOT NULL DEFAULT now(),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX task_status_histories_task_changed_idx
    ON task_status_histories (task_id, changed_at);

-- 10. Extend audit_logs & activity_logs constraints with Phase 7 task events
ALTER TABLE audit_logs
    DROP CONSTRAINT audit_logs_entity_type_check,
    DROP CONSTRAINT audit_logs_event_name_check,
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

ALTER TABLE activity_logs
    DROP CONSTRAINT activity_logs_entity_type_check,
    DROP CONSTRAINT activity_logs_event_name_check,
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
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE activity_logs
    DROP CONSTRAINT activity_logs_event_name_check,
    DROP CONSTRAINT activity_logs_entity_type_check,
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
        ));

ALTER TABLE audit_logs
    DROP CONSTRAINT audit_logs_event_name_check,
    DROP CONSTRAINT audit_logs_entity_type_check,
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
        ));

DROP TABLE task_status_histories, task_comments, task_label_assignments, task_labels, task_dependencies, task_checklist_items, task_assignees, tasks, task_statuses, task_workflows;

ALTER TABLE project_milestones
    DROP CONSTRAINT IF EXISTS project_milestones_workspace_project_id_unique;
SQL);
    }
};
