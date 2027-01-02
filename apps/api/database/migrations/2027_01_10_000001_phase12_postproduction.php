<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE postproduction_pipelines (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    next_item_number integer NOT NULL DEFAULT 1,
    next_handoff_number integer NOT NULL DEFAULT 1,
    next_deliverable_number integer NOT NULL DEFAULT 1,
    version integer NOT NULL DEFAULT 1,
    created_by bigint REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT pp_pipelines_ws_proj_unique UNIQUE (workspace_id, project_id),
    CONSTRAINT pp_pipelines_ws_proj_id_unique UNIQUE (workspace_id, project_id, id),
    CONSTRAINT pp_pipelines_proj_fk FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id) ON DELETE RESTRICT,
    CONSTRAINT pp_pipelines_counters_check CHECK (next_item_number >= 1 AND next_handoff_number >= 1 AND next_deliverable_number >= 1 AND version >= 1)
);

CREATE TABLE postproduction_stages (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    pipeline_id uuid NOT NULL,
    code varchar(30) NOT NULL,
    name varchar(120) NOT NULL,
    description text,
    department_id uuid,
    sort_order integer NOT NULL DEFAULT 100,
    is_required boolean NOT NULL DEFAULT false,
    archived_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT pp_stages_pipe_code_unique UNIQUE (pipeline_id, code),
    CONSTRAINT pp_stages_ws_proj_id_unique UNIQUE (workspace_id, project_id, id),
    CONSTRAINT pp_stages_pipe_fk FOREIGN KEY (workspace_id, project_id, pipeline_id) REFERENCES postproduction_pipelines(workspace_id, project_id, id) ON DELETE RESTRICT
);

CREATE TABLE postproduction_handoffs (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    pipeline_id uuid NOT NULL,
    handoff_number varchar(40) NOT NULL,
    shooting_day_id uuid,
    title varchar(180) NOT NULL,
    status varchar(24) NOT NULL DEFAULT 'draft',
    snapshot_json jsonb NOT NULL DEFAULT '{}'::jsonb,
    notes text,
    return_reason text,
    submitted_at timestamptz,
    accepted_at timestamptz,
    accepted_by bigint REFERENCES users(id) ON DELETE SET NULL,
    version integer NOT NULL DEFAULT 1,
    created_by bigint REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT pp_handoffs_num_unique UNIQUE (workspace_id, project_id, handoff_number),
    CONSTRAINT pp_handoffs_pipe_fk FOREIGN KEY (workspace_id, project_id, pipeline_id) REFERENCES postproduction_pipelines(workspace_id, project_id, id) ON DELETE RESTRICT,
    CONSTRAINT pp_handoffs_status_check CHECK (status IN ('draft','submitted','accepted','returned'))
);

CREATE TABLE postproduction_work_items (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    pipeline_id uuid NOT NULL,
    stage_id uuid NOT NULL,
    item_code varchar(40) NOT NULL,
    item_type varchar(32) NOT NULL DEFAULT 'sequence_edit',
    title varchar(200) NOT NULL,
    description text,
    department_id uuid,
    scene_id uuid,
    shot_id uuid,
    task_id uuid,
    assignee_id bigint REFERENCES users(id) ON DELETE SET NULL,
    priority varchar(16) NOT NULL DEFAULT 'medium',
    status varchar(28) NOT NULL DEFAULT 'planned',
    is_picture_lock boolean NOT NULL DEFAULT false,
    picture_locked_at timestamptz,
    current_version_id uuid,
    approved_version_id uuid,
    next_version_number integer NOT NULL DEFAULT 1,
    due_date date,
    archived_at timestamptz,
    version integer NOT NULL DEFAULT 1,
    created_by bigint REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT pp_items_code_unique UNIQUE (workspace_id, project_id, item_code),
    CONSTRAINT pp_items_ws_proj_id_unique UNIQUE (workspace_id, project_id, id),
    CONSTRAINT pp_items_pipe_fk FOREIGN KEY (workspace_id, project_id, pipeline_id) REFERENCES postproduction_pipelines(workspace_id, project_id, id) ON DELETE RESTRICT,
    CONSTRAINT pp_items_stage_fk FOREIGN KEY (workspace_id, project_id, stage_id) REFERENCES postproduction_stages(workspace_id, project_id, id) ON DELETE RESTRICT,
    CONSTRAINT pp_items_priority_check CHECK (priority IN ('low','medium','high','urgent')),
    CONSTRAINT pp_items_status_check CHECK (status IN ('planned','ready','in_progress','submitted_for_review','changes_requested','approved','completed','on_hold','cancelled')),
    CONSTRAINT pp_items_version_check CHECK (next_version_number >= 1 AND version >= 1)
);

CREATE INDEX pp_items_lookup_idx ON postproduction_work_items (workspace_id, project_id, status, stage_id);

CREATE TABLE postproduction_versions (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    work_item_id uuid NOT NULL,
    version_number integer NOT NULL,
    label varchar(40) NOT NULL,
    title varchar(200) NOT NULL,
    notes text,
    fps_num integer NOT NULL DEFAULT 24,
    fps_den integer NOT NULL DEFAULT 1,
    duration_frames integer,
    media_reference_url text,
    status varchar(24) NOT NULL DEFAULT 'submitted',
    submitted_by bigint REFERENCES users(id) ON DELETE SET NULL,
    submitted_at timestamptz NOT NULL DEFAULT now(),
    approved_by bigint REFERENCES users(id) ON DELETE SET NULL,
    approved_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT pp_versions_num_unique UNIQUE (work_item_id, version_number),
    CONSTRAINT pp_versions_ws_proj_id_unique UNIQUE (workspace_id, project_id, id),
    CONSTRAINT pp_versions_item_fk FOREIGN KEY (workspace_id, project_id, work_item_id) REFERENCES postproduction_work_items(workspace_id, project_id, id) ON DELETE RESTRICT,
    CONSTRAINT pp_versions_fps_check CHECK (fps_num > 0 AND fps_den > 0 AND (duration_frames IS NULL OR duration_frames >= 0)),
    CONSTRAINT pp_versions_status_check CHECK (status IN ('submitted','in_review','changes_requested','approved','superseded'))
);

CREATE TABLE postproduction_review_rounds (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    work_item_id uuid NOT NULL,
    version_id uuid NOT NULL,
    title varchar(180) NOT NULL,
    instructions text,
    status varchar(24) NOT NULL DEFAULT 'open',
    opened_by bigint REFERENCES users(id) ON DELETE SET NULL,
    opened_at timestamptz NOT NULL DEFAULT now(),
    closed_at timestamptz,
    version integer NOT NULL DEFAULT 1,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT pp_rounds_ws_proj_id_unique UNIQUE (workspace_id, project_id, id),
    CONSTRAINT pp_rounds_item_fk FOREIGN KEY (workspace_id, project_id, work_item_id) REFERENCES postproduction_work_items(workspace_id, project_id, id) ON DELETE RESTRICT,
    CONSTRAINT pp_rounds_ver_fk FOREIGN KEY (workspace_id, project_id, version_id) REFERENCES postproduction_versions(workspace_id, project_id, id) ON DELETE RESTRICT,
    CONSTRAINT pp_rounds_status_check CHECK (status IN ('draft','open','changes_requested','approved','closed','cancelled'))
);

CREATE TABLE postproduction_reviewers (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    review_round_id uuid NOT NULL,
    user_id bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    is_required boolean NOT NULL DEFAULT true,
    decision varchar(24) NOT NULL DEFAULT 'pending',
    decision_reason text,
    decided_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT pp_reviewers_round_user_unique UNIQUE (review_round_id, user_id),
    CONSTRAINT pp_reviewers_round_fk FOREIGN KEY (workspace_id, project_id, review_round_id) REFERENCES postproduction_review_rounds(workspace_id, project_id, id) ON DELETE CASCADE,
    CONSTRAINT pp_reviewers_decision_check CHECK (decision IN ('pending','approved','changes_requested'))
);

CREATE TABLE postproduction_review_comments (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    review_round_id uuid NOT NULL,
    version_id uuid NOT NULL,
    author_id bigint REFERENCES users(id) ON DELETE SET NULL,
    parent_id uuid,
    category varchar(24) NOT NULL DEFAULT 'general',
    priority varchar(16) NOT NULL DEFAULT 'medium',
    body text NOT NULL,
    frame_position integer,
    frame_end integer,
    status varchar(20) NOT NULL DEFAULT 'open',
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT pp_comments_round_fk FOREIGN KEY (workspace_id, project_id, review_round_id) REFERENCES postproduction_review_rounds(workspace_id, project_id, id) ON DELETE CASCADE,
    CONSTRAINT pp_comments_ver_fk FOREIGN KEY (workspace_id, project_id, version_id) REFERENCES postproduction_versions(workspace_id, project_id, id) ON DELETE RESTRICT,
    CONSTRAINT pp_comments_frame_check CHECK ((frame_position IS NULL OR frame_position >= 0) AND (frame_end IS NULL OR frame_end >= 0) AND (frame_position IS NULL OR frame_end IS NULL OR frame_end >= frame_position)),
    CONSTRAINT pp_comments_status_check CHECK (status IN ('open','addressed','resolved','reopened'))
);

CREATE INDEX pp_comments_lookup_idx ON postproduction_review_comments (workspace_id, project_id, review_round_id, frame_position);

CREATE TABLE postproduction_status_histories (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    entity_type varchar(32) NOT NULL,
    entity_id uuid NOT NULL,
    from_status varchar(28),
    to_status varchar(28) NOT NULL,
    reason text,
    actor_id bigint REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT pp_histories_proj_fk FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id) ON DELETE RESTRICT
);

CREATE TABLE deliverables (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    pipeline_id uuid NOT NULL,
    deliverable_code varchar(40) NOT NULL,
    title varchar(200) NOT NULL,
    deliverable_type varchar(32) NOT NULL DEFAULT 'picture_master',
    source_version_id uuid,
    department_id uuid,
    due_date date,
    status varchar(28) NOT NULL DEFAULT 'planned',
    spec_json jsonb NOT NULL DEFAULT '{}'::jsonb,
    spec_verification_status varchar(20) NOT NULL DEFAULT 'required',
    archived_at timestamptz,
    version integer NOT NULL DEFAULT 1,
    created_by bigint REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT deliverables_code_unique UNIQUE (workspace_id, project_id, deliverable_code),
    CONSTRAINT deliverables_ws_proj_id_unique UNIQUE (workspace_id, project_id, id),
    CONSTRAINT deliverables_pipe_fk FOREIGN KEY (workspace_id, project_id, pipeline_id) REFERENCES postproduction_pipelines(workspace_id, project_id, id) ON DELETE RESTRICT,
    CONSTRAINT deliverables_ver_fk FOREIGN KEY (workspace_id, project_id, source_version_id) REFERENCES postproduction_versions(workspace_id, project_id, id) ON DELETE RESTRICT,
    CONSTRAINT deliverables_status_check CHECK (status IN ('planned','in_progress','ready_for_qc','qc_failed','ready_for_delivery','delivered','accepted','returned','cancelled')),
    CONSTRAINT deliverables_spec_status_check CHECK (spec_verification_status IN ('required','reported','verified'))
);

CREATE TABLE deliverable_quality_checks (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    deliverable_id uuid NOT NULL,
    check_code varchar(30) NOT NULL,
    label varchar(160) NOT NULL,
    is_required boolean NOT NULL DEFAULT true,
    status varchar(20) NOT NULL DEFAULT 'pending',
    notes text,
    checked_by bigint REFERENCES users(id) ON DELETE SET NULL,
    checked_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT dqc_deliv_code_unique UNIQUE (deliverable_id, check_code),
    CONSTRAINT dqc_deliv_fk FOREIGN KEY (workspace_id, project_id, deliverable_id) REFERENCES deliverables(workspace_id, project_id, id) ON DELETE CASCADE,
    CONSTRAINT dqc_status_check CHECK (status IN ('pending','passed','failed','not_applicable'))
);

CREATE TABLE deliverable_deliveries (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    deliverable_id uuid NOT NULL,
    source_version_id uuid,
    recipient_label varchar(160) NOT NULL,
    delivery_method varchar(80),
    reference_code varchar(120),
    status varchar(20) NOT NULL DEFAULT 'delivered',
    return_reason text,
    delivered_by bigint REFERENCES users(id) ON DELETE SET NULL,
    delivered_at timestamptz NOT NULL DEFAULT now(),
    accepted_by bigint REFERENCES users(id) ON DELETE SET NULL,
    accepted_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT dd_deliv_fk FOREIGN KEY (workspace_id, project_id, deliverable_id) REFERENCES deliverables(workspace_id, project_id, id) ON DELETE RESTRICT,
    CONSTRAINT dd_status_check CHECK (status IN ('delivered','accepted','returned'))
);

ALTER TABLE audit_logs
    DROP CONSTRAINT audit_logs_event_name_check,
    DROP CONSTRAINT audit_logs_entity_type_check,
    ADD CONSTRAINT audit_logs_entity_type_check
        CHECK (entity_type IN ('workspace','project','member','role','invitation','milestone','user','phase','tag','crew','department','position','assignment','availability','rate','contract','task','workflow','comment','label','schedule','calendar','baseline','screenplay','scene','character','location','breakdown','shot','shooting_unit','shooting_day','shooting_strip','call_sheet','shot_execution','take','continuity_note','production_issue','production_report','budget','budget_version','budget_line','commitment','cost_commitment','expense','expense_reversal','petty_cash','finance','postproduction','deliverable')),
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
            'shooting_unit.created','shooting_unit.updated','shooting_unit.archived',
            'shooting_day.created','shooting_day.updated','shooting_day.status_changed','shooting_day.wrapped','shooting_day.archived',
            'shooting_strip.created','shooting_strip.reordered','shooting_strip.deleted',
            'call_sheet.created','call_sheet.updated','call_sheet.published',
            'shot_execution.created','shot_execution.updated',
            'take.created','take.updated','take.selected',
            'continuity_note.created','production_issue.created','production_issue.updated',
            'production_report.finalized',
            'budget.created','budget.version_created','budget.line_updated','budget.submitted','budget.approved','budget.rejected','budget.amended',
            'commitment.created','commitment.consumed','commitment.released','commitment.cancelled',
            'expense.created','expense.updated','expense.submitted','expense.approved','expense.rejected','expense.returned','expense.recognized','expense.cancelled','expense.reversed',
            'petty_cash.created','petty_cash.transaction_recorded','petty_cash.reconciled','petty_cash.closed',
            'finance.budget_override',
            'postproduction.handoff_created','postproduction.handoff_submitted','postproduction.handoff_accepted','postproduction.handoff_returned',
            'postproduction.work_item_created','postproduction.work_item_transitioned','postproduction.work_item_archived',
            'postproduction.version_submitted','postproduction.version_approved','postproduction.picture_lock_reopened',
            'postproduction.review_opened','postproduction.review_decision_recorded','postproduction.comment_added','postproduction.comment_status_changed',
            'deliverable.created','deliverable.spec_updated','deliverable.qc_updated','deliverable.delivered','deliverable.accepted','deliverable.returned'
        ));

ALTER TABLE activity_logs
    DROP CONSTRAINT activity_logs_event_name_check,
    DROP CONSTRAINT activity_logs_entity_type_check,
    ADD CONSTRAINT activity_logs_entity_type_check
        CHECK (entity_type IN ('workspace','project','member','role','invitation','milestone','user','phase','tag','crew','department','position','assignment','availability','rate','contract','task','workflow','comment','label','schedule','calendar','baseline','screenplay','scene','character','location','breakdown','shot','shooting_unit','shooting_day','shooting_strip','call_sheet','shot_execution','take','continuity_note','production_issue','production_report','budget','budget_version','budget_line','commitment','cost_commitment','expense','expense_reversal','petty_cash','finance','postproduction','deliverable')),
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
            'shooting_unit.created','shooting_unit.updated','shooting_unit.archived',
            'shooting_day.created','shooting_day.updated','shooting_day.status_changed','shooting_day.wrapped','shooting_day.archived',
            'shooting_strip.created','shooting_strip.reordered','shooting_strip.deleted',
            'call_sheet.created','call_sheet.updated','call_sheet.published',
            'shot_execution.created','shot_execution.updated',
            'take.created','take.updated','take.selected',
            'continuity_note.created','production_issue.created','production_issue.updated',
            'production_report.finalized',
            'budget.created','budget.version_created','budget.line_updated','budget.submitted','budget.approved','budget.rejected','budget.amended',
            'commitment.created','commitment.consumed','commitment.released','commitment.cancelled',
            'expense.created','expense.updated','expense.submitted','expense.approved','expense.rejected','expense.returned','expense.recognized','expense.cancelled','expense.reversed',
            'petty_cash.created','petty_cash.transaction_recorded','petty_cash.reconciled','petty_cash.closed',
            'finance.budget_override',
            'postproduction.handoff_created','postproduction.handoff_submitted','postproduction.handoff_accepted','postproduction.handoff_returned',
            'postproduction.work_item_created','postproduction.work_item_transitioned','postproduction.work_item_archived',
            'postproduction.version_submitted','postproduction.version_approved','postproduction.picture_lock_reopened',
            'postproduction.review_opened','postproduction.review_decision_recorded','postproduction.comment_added','postproduction.comment_status_changed',
            'deliverable.created','deliverable.spec_updated','deliverable.qc_updated','deliverable.delivered','deliverable.accepted','deliverable.returned'
        ));
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TABLE deliverable_deliveries, deliverable_quality_checks, deliverables, postproduction_status_histories, postproduction_review_comments, postproduction_reviewers, postproduction_review_rounds, postproduction_versions, postproduction_work_items, postproduction_handoffs, postproduction_stages, postproduction_pipelines;
SQL);
    }
};
