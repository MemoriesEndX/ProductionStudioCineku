<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE asset_folders (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    parent_id uuid NULL,
    name varchar(160) NOT NULL,
    normalized_name varchar(160) NOT NULL,
    depth integer NOT NULL DEFAULT 0,
    version integer NOT NULL DEFAULT 1,
    created_by bigint NULL REFERENCES users(id),
    archived_at timestamptz NULL,
    archived_by bigint NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (workspace_id, project_id, id),
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id),
    FOREIGN KEY (workspace_id, project_id, parent_id) REFERENCES asset_folders(workspace_id, project_id, id),
    CONSTRAINT asset_folders_no_self_parent CHECK (parent_id IS NULL OR parent_id <> id),
    CONSTRAINT asset_folders_depth_check CHECK (depth >= 0 AND depth <= 12),
    CONSTRAINT asset_folders_version_check CHECK (version >= 1)
);

CREATE UNIQUE INDEX asset_folders_active_sibling_unique
    ON asset_folders (workspace_id, project_id, COALESCE(parent_id, '00000000-0000-0000-0000-000000000000'::uuid), normalized_name)
    WHERE archived_at IS NULL;

CREATE TABLE asset_objects (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    object_key varchar(512) NOT NULL UNIQUE,
    storage_disk varchar(32) NOT NULL DEFAULT 's3',
    expected_byte_size bigint NOT NULL,
    actual_byte_size bigint NULL,
    declared_mime_type varchar(160) NOT NULL,
    detected_mime_type varchar(160) NULL,
    extension varchar(24) NOT NULL,
    checksum_algorithm varchar(16) NOT NULL DEFAULT 'sha256',
    expected_checksum varchar(128) NULL,
    verified_checksum varchar(128) NULL,
    verification_status varchar(24) NOT NULL DEFAULT 'pending',
    verified_at timestamptz NULL,
    scan_status varchar(24) NOT NULL DEFAULT 'not_scanned',
    storage_state varchar(24) NOT NULL DEFAULT 'pending',
    etag varchar(128) NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    purged_at timestamptz NULL,
    UNIQUE (workspace_id, project_id, id),
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id),
    CONSTRAINT asset_objects_expected_bytes_check CHECK (expected_byte_size >= 0),
    CONSTRAINT asset_objects_actual_bytes_check CHECK (actual_byte_size IS NULL OR actual_byte_size >= 0),
    CONSTRAINT asset_objects_checksum_alg_check CHECK (checksum_algorithm IN ('sha256')),
    CONSTRAINT asset_objects_verification_status_check CHECK (verification_status IN ('pending','verified','failed','mismatch')),
    CONSTRAINT asset_objects_scan_status_check CHECK (scan_status IN ('not_scanned','pending','clean','quarantined','rejected')),
    CONSTRAINT asset_objects_storage_state_check CHECK (storage_state IN ('pending','stored','verified','missing','purged','purge_failed'))
);

CREATE TABLE assets (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    folder_id uuid NULL,
    display_name varchar(200) NOT NULL,
    normalized_name varchar(200) NOT NULL,
    original_filename varchar(240) NOT NULL,
    description text NULL,
    category varchar(40) NOT NULL DEFAULT 'other',
    lifecycle_state varchar(24) NOT NULL DEFAULT 'active',
    current_version_id uuid NULL,
    next_version_number integer NOT NULL DEFAULT 1,
    is_sensitive boolean NOT NULL DEFAULT false,
    manual_metadata jsonb NOT NULL DEFAULT '{}'::jsonb,
    version integer NOT NULL DEFAULT 1,
    created_by bigint NULL REFERENCES users(id),
    archived_at timestamptz NULL,
    archived_by bigint NULL REFERENCES users(id),
    trashed_at timestamptz NULL,
    trashed_by bigint NULL REFERENCES users(id),
    purged_at timestamptz NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (workspace_id, project_id, id),
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id),
    FOREIGN KEY (workspace_id, project_id, folder_id) REFERENCES asset_folders(workspace_id, project_id, id),
    CONSTRAINT assets_category_check CHECK (category IN (
        'camera_footage','audio_recording','production_still','reference_image',
        'storyboard','screenplay','production_document','call_sheet','contract_document',
        'editing_output','vfx_output','sound_output','color_grading_output',
        'subtitle','master','promotional_material','other'
    )),
    CONSTRAINT assets_lifecycle_check CHECK (lifecycle_state IN (
        'active','archived','trashed','purge_requested','purging','purged','purge_failed'
    )),
    CONSTRAINT assets_next_version_check CHECK (next_version_number >= 1),
    CONSTRAINT assets_version_check CHECK (version >= 1)
);

CREATE INDEX assets_project_folder_idx ON assets (workspace_id, project_id, folder_id, lifecycle_state);
CREATE INDEX assets_project_category_idx ON assets (workspace_id, project_id, category, lifecycle_state);
CREATE UNIQUE INDEX assets_active_folder_name_unique
    ON assets (workspace_id, project_id, COALESCE(folder_id, '00000000-0000-0000-0000-000000000000'::uuid), normalized_name)
    WHERE lifecycle_state = 'active';

CREATE TABLE asset_versions (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    asset_id uuid NOT NULL,
    object_id uuid NOT NULL,
    version_number integer NOT NULL,
    original_filename varchar(240) NOT NULL,
    byte_size bigint NOT NULL,
    mime_type varchar(160) NOT NULL,
    extension varchar(24) NOT NULL,
    checksum_sha256 varchar(128) NULL,
    verification_status varchar(24) NOT NULL DEFAULT 'verified',
    scan_status varchar(24) NOT NULL DEFAULT 'not_scanned',
    manual_metadata jsonb NOT NULL DEFAULT '{}'::jsonb,
    notes text NULL,
    uploaded_by bigint NULL REFERENCES users(id),
    finalized_at timestamptz NOT NULL DEFAULT now(),
    created_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (workspace_id, project_id, id),
    UNIQUE (workspace_id, project_id, asset_id, version_number),
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id),
    FOREIGN KEY (workspace_id, project_id, asset_id) REFERENCES assets(workspace_id, project_id, id),
    FOREIGN KEY (workspace_id, project_id, object_id) REFERENCES asset_objects(workspace_id, project_id, id),
    CONSTRAINT asset_versions_number_check CHECK (version_number >= 1),
    CONSTRAINT asset_versions_byte_size_check CHECK (byte_size >= 0),
    CONSTRAINT asset_versions_verification_check CHECK (verification_status IN ('pending','verified','failed','mismatch')),
    CONSTRAINT asset_versions_scan_check CHECK (scan_status IN ('not_scanned','pending','clean','quarantined','rejected'))
);

ALTER TABLE assets
    ADD CONSTRAINT assets_current_version_fk
    FOREIGN KEY (workspace_id, project_id, current_version_id)
    REFERENCES asset_versions(workspace_id, project_id, id);

CREATE TABLE workspace_storage_quotas (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL UNIQUE REFERENCES workspaces(id),
    quota_bytes bigint NULL,
    committed_bytes bigint NOT NULL DEFAULT 0,
    reserved_bytes bigint NOT NULL DEFAULT 0,
    is_unlimited boolean NOT NULL DEFAULT false,
    version integer NOT NULL DEFAULT 1,
    updated_by bigint NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT wsq_quota_bytes_check CHECK (quota_bytes IS NULL OR quota_bytes >= 0),
    CONSTRAINT wsq_committed_bytes_check CHECK (committed_bytes >= 0),
    CONSTRAINT wsq_reserved_bytes_check CHECK (reserved_bytes >= 0),
    CONSTRAINT wsq_capacity_check CHECK (is_unlimited OR (quota_bytes IS NOT NULL AND committed_bytes + reserved_bytes <= quota_bytes)),
    CONSTRAINT wsq_version_check CHECK (version >= 1)
);

CREATE TABLE asset_upload_sessions (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    actor_id bigint NOT NULL REFERENCES users(id),
    asset_id uuid NULL,
    folder_id uuid NULL,
    object_id uuid NOT NULL,
    asset_version_id uuid NULL,
    display_name varchar(200) NOT NULL,
    original_filename varchar(240) NOT NULL,
    category varchar(40) NOT NULL DEFAULT 'other',
    declared_mime_type varchar(160) NOT NULL,
    extension varchar(24) NOT NULL,
    expected_byte_size bigint NOT NULL,
    expected_checksum varchar(128) NULL,
    upload_method varchar(24) NOT NULL,
    s3_upload_id varchar(256) NULL,
    part_size_bytes bigint NULL,
    expected_part_count integer NULL,
    status varchar(24) NOT NULL DEFAULT 'initiated',
    idempotency_key varchar(128) NULL,
    request_fingerprint varchar(64) NULL,
    failure_reason varchar(500) NULL,
    notes text NULL,
    manual_metadata jsonb NOT NULL DEFAULT '{}'::jsonb,
    expires_at timestamptz NOT NULL,
    completed_at timestamptz NULL,
    aborted_at timestamptz NULL,
    version integer NOT NULL DEFAULT 1,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (workspace_id, project_id, id),
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id),
    FOREIGN KEY (workspace_id, project_id, asset_id) REFERENCES assets(workspace_id, project_id, id),
    FOREIGN KEY (workspace_id, project_id, folder_id) REFERENCES asset_folders(workspace_id, project_id, id),
    FOREIGN KEY (workspace_id, project_id, object_id) REFERENCES asset_objects(workspace_id, project_id, id),
    FOREIGN KEY (workspace_id, project_id, asset_version_id) REFERENCES asset_versions(workspace_id, project_id, id),
    CONSTRAINT aus_expected_bytes_check CHECK (expected_byte_size >= 0),
    CONSTRAINT aus_part_size_check CHECK (part_size_bytes IS NULL OR part_size_bytes > 0),
    CONSTRAINT aus_part_count_check CHECK (expected_part_count IS NULL OR expected_part_count >= 1),
    CONSTRAINT aus_method_check CHECK (upload_method IN ('single_part','multipart')),
    CONSTRAINT aus_status_check CHECK (status IN ('initiated','uploading','uploaded','verifying','completed','failed','aborted','expired')),
    CONSTRAINT aus_version_check CHECK (version >= 1)
);

CREATE UNIQUE INDEX aus_idempotency_unique
    ON asset_upload_sessions (workspace_id, project_id, actor_id, idempotency_key)
    WHERE idempotency_key IS NOT NULL;
CREATE INDEX aus_project_status_idx ON asset_upload_sessions (workspace_id, project_id, status, expires_at);

CREATE TABLE asset_upload_parts (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    session_id uuid NOT NULL,
    part_number integer NOT NULL,
    byte_size bigint NOT NULL,
    etag varchar(128) NOT NULL,
    uploaded_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (session_id, part_number),
    FOREIGN KEY (workspace_id, project_id, session_id) REFERENCES asset_upload_sessions(workspace_id, project_id, id),
    CONSTRAINT aup_part_number_check CHECK (part_number >= 1 AND part_number <= 10000),
    CONSTRAINT aup_byte_size_check CHECK (byte_size > 0)
);

CREATE TABLE storage_reservations (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    session_id uuid NOT NULL UNIQUE,
    reserved_bytes bigint NOT NULL,
    status varchar(24) NOT NULL DEFAULT 'reserved',
    settled_at timestamptz NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (workspace_id, project_id, session_id) REFERENCES asset_upload_sessions(workspace_id, project_id, id),
    CONSTRAINT sr_reserved_bytes_check CHECK (reserved_bytes >= 0),
    CONSTRAINT sr_status_check CHECK (status IN ('reserved','committed','released'))
);

CREATE TABLE asset_tags (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    name varchar(64) NOT NULL,
    normalized_name varchar(64) NOT NULL,
    color varchar(24) NOT NULL DEFAULT 'slate',
    created_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (workspace_id, project_id, id),
    UNIQUE (workspace_id, project_id, normalized_name),
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
);

CREATE TABLE asset_tag_assignments (
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    asset_id uuid NOT NULL,
    tag_id uuid NOT NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (asset_id, tag_id),
    FOREIGN KEY (workspace_id, project_id, asset_id) REFERENCES assets(workspace_id, project_id, id),
    FOREIGN KEY (workspace_id, project_id, tag_id) REFERENCES asset_tags(workspace_id, project_id, id)
);

CREATE TABLE asset_links (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    asset_id uuid NOT NULL,
    asset_version_id uuid NOT NULL,
    entity_type varchar(40) NOT NULL,
    entity_id uuid NOT NULL,
    role varchar(40) NOT NULL DEFAULT 'reference',
    is_protected_reference boolean NOT NULL DEFAULT false,
    notes varchar(500) NULL,
    created_by bigint NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (workspace_id, project_id, asset_version_id, entity_type, entity_id, role),
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id),
    FOREIGN KEY (workspace_id, project_id, asset_id) REFERENCES assets(workspace_id, project_id, id),
    FOREIGN KEY (workspace_id, project_id, asset_version_id) REFERENCES asset_versions(workspace_id, project_id, id),
    CONSTRAINT asset_links_entity_type_check CHECK (entity_type IN (
        'project','screenplay','screenplay_revision','scene','shot',
        'shooting_day','shot_execution','take','task',
        'postproduction_work_item','postproduction_version','deliverable'
    ))
);

CREATE INDEX asset_links_entity_idx ON asset_links (workspace_id, project_id, entity_type, entity_id);

CREATE TABLE asset_lifecycle_histories (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    asset_id uuid NOT NULL,
    from_state varchar(24) NULL,
    to_state varchar(24) NOT NULL,
    reason varchar(500) NULL,
    actor_id bigint NULL REFERENCES users(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (workspace_id, project_id, asset_id) REFERENCES assets(workspace_id, project_id, id)
);

CREATE TABLE asset_purge_requests (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    asset_id uuid NOT NULL,
    object_id uuid NOT NULL,
    requested_by bigint NOT NULL REFERENCES users(id),
    reason varchar(500) NOT NULL,
    status varchar(24) NOT NULL DEFAULT 'requested',
    idempotency_key varchar(128) NULL,
    freed_bytes bigint NOT NULL DEFAULT 0,
    error_message varchar(500) NULL,
    executed_at timestamptz NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (workspace_id, project_id, asset_id) REFERENCES assets(workspace_id, project_id, id),
    FOREIGN KEY (workspace_id, project_id, object_id) REFERENCES asset_objects(workspace_id, project_id, id),
    CONSTRAINT apr_status_check CHECK (status IN ('requested','purging','purged','failed','rejected')),
    CONSTRAINT apr_freed_bytes_check CHECK (freed_bytes >= 0)
);

CREATE UNIQUE INDEX apr_active_object_unique
    ON asset_purge_requests (object_id)
    WHERE status IN ('requested','purging','purged');

ALTER TABLE audit_logs
    DROP CONSTRAINT audit_logs_event_name_check,
    DROP CONSTRAINT audit_logs_entity_type_check,
    ADD CONSTRAINT audit_logs_entity_type_check
        CHECK (entity_type IN ('workspace','project','member','role','invitation','milestone','user','phase','tag','crew','department','position','assignment','availability','rate','contract','task','workflow','comment','label','schedule','calendar','baseline','screenplay','scene','character','location','breakdown','shot','shooting_unit','shooting_day','shooting_strip','call_sheet','shot_execution','take','continuity_note','production_issue','production_report','budget','budget_version','budget_line','commitment','cost_commitment','expense','expense_reversal','petty_cash','finance','postproduction','deliverable','asset','asset_folder','asset_version','storage')),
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
            'deliverable.created','deliverable.spec_updated','deliverable.qc_updated','deliverable.delivered','deliverable.accepted','deliverable.returned',
            'asset.created','asset.updated','asset.upload_initiated','asset.upload_completed','asset.upload_failed','asset.upload_aborted',
            'asset.version_created','asset.version_promoted','asset.linked','asset.unlinked',
            'asset.archived','asset.trashed','asset.restored','asset.purge_requested','asset.purged','asset.purge_failed',
            'asset_folder.created','asset_folder.updated','asset_folder.archived','asset_folder.restored',
            'storage.quota_updated','storage.reconciliation_detected'
        ));

ALTER TABLE activity_logs
    DROP CONSTRAINT activity_logs_event_name_check,
    DROP CONSTRAINT activity_logs_entity_type_check,
    ADD CONSTRAINT activity_logs_entity_type_check
        CHECK (entity_type IN ('workspace','project','member','role','invitation','milestone','user','phase','tag','crew','department','position','assignment','availability','rate','contract','task','workflow','comment','label','schedule','calendar','baseline','screenplay','scene','character','location','breakdown','shot','shooting_unit','shooting_day','shooting_strip','call_sheet','shot_execution','take','continuity_note','production_issue','production_report','budget','budget_version','budget_line','commitment','cost_commitment','expense','expense_reversal','petty_cash','finance','postproduction','deliverable','asset','asset_folder','asset_version','storage')),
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
            'deliverable.created','deliverable.spec_updated','deliverable.qc_updated','deliverable.delivered','deliverable.accepted','deliverable.returned',
            'asset.created','asset.updated','asset.upload_initiated','asset.upload_completed','asset.upload_failed','asset.upload_aborted',
            'asset.version_created','asset.version_promoted','asset.linked','asset.unlinked',
            'asset.archived','asset.trashed','asset.restored','asset.purge_requested','asset.purged','asset.purge_failed',
            'asset_folder.created','asset_folder.updated','asset_folder.archived','asset_folder.restored',
            'storage.quota_updated','storage.reconciliation_detected'
        ));
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE assets DROP CONSTRAINT IF EXISTS assets_current_version_fk;
DROP TABLE IF EXISTS asset_purge_requests, asset_lifecycle_histories, asset_links, asset_tag_assignments, asset_tags, storage_reservations, asset_upload_parts, asset_upload_sessions, workspace_storage_quotas, asset_versions, assets, asset_objects, asset_folders;
SQL);
    }
};
