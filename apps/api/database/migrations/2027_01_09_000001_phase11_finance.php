<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE project_budgets (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    currency char(3) NOT NULL DEFAULT 'IDR',
    active_version_id uuid,
    next_version_number integer NOT NULL DEFAULT 1,
    next_expense_number integer NOT NULL DEFAULT 1,
    next_commitment_number integer NOT NULL DEFAULT 1,
    next_petty_cash_number integer NOT NULL DEFAULT 1,
    version integer NOT NULL DEFAULT 1,
    created_by bigint REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT project_budgets_ws_proj_unique UNIQUE (workspace_id, project_id),
    CONSTRAINT project_budgets_ws_id_unique UNIQUE (workspace_id, id),
    CONSTRAINT project_budgets_ws_proj_id_unique UNIQUE (workspace_id, project_id, id),
    CONSTRAINT project_budgets_proj_fk FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id) ON DELETE RESTRICT,
    CONSTRAINT project_budgets_currency_check CHECK (currency ~ '^[A-Z]{3}$'),
    CONSTRAINT project_budgets_counters_check CHECK (next_version_number >= 1 AND next_expense_number >= 1 AND next_commitment_number >= 1 AND next_petty_cash_number >= 1 AND version >= 1)
);

CREATE TABLE budget_categories (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    code varchar(30) NOT NULL,
    name varchar(120) NOT NULL,
    sort_order integer NOT NULL DEFAULT 100,
    archived_at timestamptz,
    created_by bigint REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT budget_categories_ws_proj_code_unique UNIQUE (workspace_id, project_id, code),
    CONSTRAINT budget_categories_ws_proj_id_unique UNIQUE (workspace_id, project_id, id),
    CONSTRAINT budget_categories_proj_fk FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id) ON DELETE RESTRICT
);

CREATE TABLE budget_versions (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    project_budget_id uuid NOT NULL,
    version_number integer NOT NULL,
    title varchar(160) NOT NULL,
    status varchar(24) NOT NULL DEFAULT 'draft',
    currency char(3) NOT NULL DEFAULT 'IDR',
    total_amount numeric(20,2) NOT NULL DEFAULT 0.00,
    amendment_reason text,
    rejection_reason text,
    override_reason text,
    submitted_at timestamptz,
    submitted_by bigint REFERENCES users(id) ON DELETE SET NULL,
    approved_at timestamptz,
    approved_by bigint REFERENCES users(id) ON DELETE SET NULL,
    rejected_at timestamptz,
    rejected_by bigint REFERENCES users(id) ON DELETE SET NULL,
    version integer NOT NULL DEFAULT 1,
    created_by bigint REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT budget_versions_num_unique UNIQUE (project_budget_id, version_number),
    CONSTRAINT budget_versions_ws_proj_id_unique UNIQUE (workspace_id, project_id, id),
    CONSTRAINT budget_versions_budget_fk FOREIGN KEY (workspace_id, project_id, project_budget_id) REFERENCES project_budgets(workspace_id, project_id, id) ON DELETE RESTRICT,
    CONSTRAINT budget_versions_status_check CHECK (status IN ('draft','submitted','approved','rejected','superseded','archived')),
    CONSTRAINT budget_versions_currency_check CHECK (currency ~ '^[A-Z]{3}$'),
    CONSTRAINT budget_versions_total_check CHECK (total_amount >= 0),
    CONSTRAINT budget_versions_version_check CHECK (version_number >= 1 AND version >= 1)
);

-- Enforce at most ONE active approved baseline per project budget
CREATE UNIQUE INDEX budget_versions_single_approved_idx
    ON budget_versions (project_budget_id)
    WHERE status = 'approved';

CREATE INDEX budget_versions_lookup_idx ON budget_versions (workspace_id, project_id, status);

CREATE TABLE budget_line_items (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    budget_version_id uuid NOT NULL,
    logical_key uuid NOT NULL,
    budget_category_id uuid NOT NULL,
    department_id uuid,
    production_phase_id uuid,
    cost_code varchar(40) NOT NULL,
    description varchar(240) NOT NULL,
    unit varchar(20) NOT NULL DEFAULT 'item',
    custom_unit varchar(40),
    quantity numeric(14,4) NOT NULL DEFAULT 1.0000,
    unit_cost numeric(20,2) NOT NULL DEFAULT 0.00,
    estimated_amount numeric(20,2) NOT NULL DEFAULT 0.00,
    crew_rate_snapshot numeric(20,2),
    notes text,
    sort_order integer NOT NULL DEFAULT 1000,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT budget_line_items_ver_key_unique UNIQUE (budget_version_id, logical_key),
    CONSTRAINT budget_line_items_ver_code_unique UNIQUE (budget_version_id, cost_code),
    CONSTRAINT budget_line_items_ver_fk FOREIGN KEY (workspace_id, project_id, budget_version_id) REFERENCES budget_versions(workspace_id, project_id, id) ON DELETE RESTRICT,
    CONSTRAINT budget_line_items_cat_fk FOREIGN KEY (workspace_id, project_id, budget_category_id) REFERENCES budget_categories(workspace_id, project_id, id) ON DELETE RESTRICT,
    CONSTRAINT budget_line_items_unit_check CHECK (unit IN ('item','person','hour','day','week','project','custom')),
    CONSTRAINT budget_line_items_amounts_check CHECK (quantity >= 0 AND unit_cost >= 0 AND estimated_amount >= 0)
);

CREATE INDEX budget_line_items_logical_idx ON budget_line_items (workspace_id, project_id, logical_key);

CREATE TABLE cost_commitments (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    project_budget_id uuid NOT NULL,
    commitment_number varchar(40) NOT NULL,
    budget_line_logical_key uuid,
    budget_category_id uuid NOT NULL,
    department_id uuid,
    shooting_day_id uuid,
    description varchar(240) NOT NULL,
    vendor_name varchar(160),
    currency char(3) NOT NULL DEFAULT 'IDR',
    original_amount numeric(20,2) NOT NULL,
    consumed_amount numeric(20,2) NOT NULL DEFAULT 0.00,
    released_amount numeric(20,2) NOT NULL DEFAULT 0.00,
    status varchar(24) NOT NULL DEFAULT 'active',
    override_reason text,
    version integer NOT NULL DEFAULT 1,
    created_by bigint REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT cost_commitments_num_unique UNIQUE (workspace_id, project_id, commitment_number),
    CONSTRAINT cost_commitments_ws_proj_id_unique UNIQUE (workspace_id, project_id, id),
    CONSTRAINT cost_commitments_budget_fk FOREIGN KEY (workspace_id, project_id, project_budget_id) REFERENCES project_budgets(workspace_id, project_id, id) ON DELETE RESTRICT,
    CONSTRAINT cost_commitments_cat_fk FOREIGN KEY (workspace_id, project_id, budget_category_id) REFERENCES budget_categories(workspace_id, project_id, id) ON DELETE RESTRICT,
    CONSTRAINT cost_commitments_status_check CHECK (status IN ('draft','active','partially_consumed','fully_consumed','released','cancelled')),
    CONSTRAINT cost_commitments_currency_check CHECK (currency ~ '^[A-Z]{3}$'),
    CONSTRAINT cost_commitments_amounts_check CHECK (original_amount > 0 AND consumed_amount >= 0 AND released_amount >= 0 AND (consumed_amount + released_amount) <= original_amount),
    CONSTRAINT cost_commitments_version_check CHECK (version >= 1)
);

CREATE INDEX cost_commitments_lookup_idx ON cost_commitments (workspace_id, project_id, status);

CREATE TABLE expense_requests (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    project_budget_id uuid NOT NULL,
    expense_number varchar(40) NOT NULL,
    budget_line_logical_key uuid,
    budget_category_id uuid NOT NULL,
    department_id uuid,
    shooting_day_id uuid,
    commitment_id uuid,
    requester_id bigint REFERENCES users(id) ON DELETE SET NULL,
    expense_date date NOT NULL,
    description varchar(240) NOT NULL,
    currency char(3) NOT NULL DEFAULT 'IDR',
    amount numeric(20,2) NOT NULL,
    status varchar(24) NOT NULL DEFAULT 'draft',
    notes text,
    rejection_reason text,
    override_reason text,
    settlement_reference varchar(120),
    settlement_date date,
    submitted_at timestamptz,
    approved_at timestamptz,
    approved_by bigint REFERENCES users(id) ON DELETE SET NULL,
    rejected_at timestamptz,
    rejected_by bigint REFERENCES users(id) ON DELETE SET NULL,
    recognized_at timestamptz,
    recognized_by bigint REFERENCES users(id) ON DELETE SET NULL,
    archived_at timestamptz,
    version integer NOT NULL DEFAULT 1,
    created_by bigint REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT expense_requests_num_unique UNIQUE (workspace_id, project_id, expense_number),
    CONSTRAINT expense_requests_ws_proj_id_unique UNIQUE (workspace_id, project_id, id),
    CONSTRAINT expense_requests_budget_fk FOREIGN KEY (workspace_id, project_id, project_budget_id) REFERENCES project_budgets(workspace_id, project_id, id) ON DELETE RESTRICT,
    CONSTRAINT expense_requests_cat_fk FOREIGN KEY (workspace_id, project_id, budget_category_id) REFERENCES budget_categories(workspace_id, project_id, id) ON DELETE RESTRICT,
    CONSTRAINT expense_requests_comm_fk FOREIGN KEY (workspace_id, project_id, commitment_id) REFERENCES cost_commitments(workspace_id, project_id, id) ON DELETE RESTRICT,
    CONSTRAINT expense_requests_status_check CHECK (status IN ('draft','submitted','approved','rejected','returned','recognized','cancelled')),
    CONSTRAINT expense_requests_currency_check CHECK (currency ~ '^[A-Z]{3}$'),
    CONSTRAINT expense_requests_amount_check CHECK (amount > 0),
    CONSTRAINT expense_requests_version_check CHECK (version >= 1)
);

CREATE INDEX expense_requests_lookup_idx ON expense_requests (workspace_id, project_id, status, expense_date);

CREATE TABLE expense_line_items (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    expense_request_id uuid NOT NULL,
    description varchar(240) NOT NULL,
    quantity numeric(14,4) NOT NULL DEFAULT 1.0000,
    unit_cost numeric(20,2) NOT NULL DEFAULT 0.00,
    amount numeric(20,2) NOT NULL DEFAULT 0.00,
    created_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT expense_line_items_exp_fk FOREIGN KEY (workspace_id, project_id, expense_request_id) REFERENCES expense_requests(workspace_id, project_id, id) ON DELETE CASCADE,
    CONSTRAINT expense_line_items_amounts_check CHECK (quantity > 0 AND unit_cost >= 0 AND amount >= 0)
);

CREATE TABLE expense_reversals (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    expense_request_id uuid NOT NULL,
    amount numeric(20,2) NOT NULL,
    reason text NOT NULL,
    commitment_restored boolean NOT NULL DEFAULT false,
    reversed_at timestamptz NOT NULL DEFAULT now(),
    created_by bigint REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT expense_reversals_exp_fk FOREIGN KEY (workspace_id, project_id, expense_request_id) REFERENCES expense_requests(workspace_id, project_id, id) ON DELETE RESTRICT,
    CONSTRAINT expense_reversals_amount_check CHECK (amount > 0)
);

CREATE INDEX expense_reversals_exp_idx ON expense_reversals (workspace_id, project_id, expense_request_id);

CREATE TABLE financial_approval_histories (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    entity_type varchar(32) NOT NULL,
    entity_id uuid NOT NULL,
    from_status varchar(24),
    to_status varchar(24) NOT NULL,
    action varchar(32) NOT NULL,
    reason text,
    actor_id bigint REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT financial_approval_histories_proj_fk FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id) ON DELETE RESTRICT,
    CONSTRAINT financial_approval_histories_entity_check CHECK (entity_type IN ('budget_version','expense_request','cost_commitment'))
);

CREATE INDEX financial_approval_histories_lookup_idx ON financial_approval_histories (workspace_id, project_id, entity_type, entity_id);

CREATE TABLE petty_cash_funds (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    name varchar(120) NOT NULL,
    code varchar(30) NOT NULL,
    currency char(3) NOT NULL DEFAULT 'IDR',
    custodian_id bigint REFERENCES users(id) ON DELETE SET NULL,
    opening_balance numeric(20,2) NOT NULL DEFAULT 0.00,
    current_balance numeric(20,2) NOT NULL DEFAULT 0.00,
    status varchar(20) NOT NULL DEFAULT 'open',
    reconciled_at timestamptz,
    closed_at timestamptz,
    version integer NOT NULL DEFAULT 1,
    created_by bigint REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT petty_cash_funds_ws_proj_code_unique UNIQUE (workspace_id, project_id, code),
    CONSTRAINT petty_cash_funds_ws_proj_id_unique UNIQUE (workspace_id, project_id, id),
    CONSTRAINT petty_cash_funds_proj_fk FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id) ON DELETE RESTRICT,
    CONSTRAINT petty_cash_funds_currency_check CHECK (currency ~ '^[A-Z]{3}$'),
    CONSTRAINT petty_cash_funds_status_check CHECK (status IN ('open','reconciled','closed')),
    CONSTRAINT petty_cash_funds_balance_check CHECK (opening_balance >= 0 AND current_balance >= 0),
    CONSTRAINT petty_cash_funds_version_check CHECK (version >= 1)
);

CREATE TABLE petty_cash_transactions (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL,
    project_id uuid NOT NULL,
    petty_cash_fund_id uuid NOT NULL,
    transaction_number varchar(40) NOT NULL,
    transaction_type varchar(24) NOT NULL,
    amount numeric(20,2) NOT NULL,
    balance_after numeric(20,2) NOT NULL,
    expense_request_id uuid,
    description varchar(240) NOT NULL,
    occurred_at timestamptz NOT NULL DEFAULT now(),
    created_by bigint REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT petty_cash_tx_num_unique UNIQUE (workspace_id, project_id, transaction_number),
    CONSTRAINT petty_cash_tx_fund_fk FOREIGN KEY (workspace_id, project_id, petty_cash_fund_id) REFERENCES petty_cash_funds(workspace_id, project_id, id) ON DELETE RESTRICT,
    CONSTRAINT petty_cash_tx_exp_fk FOREIGN KEY (workspace_id, project_id, expense_request_id) REFERENCES expense_requests(workspace_id, project_id, id) ON DELETE RESTRICT,
    CONSTRAINT petty_cash_tx_type_check CHECK (transaction_type IN ('opening','replenishment','disbursement','cash_return','reconciliation')),
    CONSTRAINT petty_cash_tx_amounts_check CHECK (amount >= 0 AND balance_after >= 0)
);

CREATE INDEX petty_cash_tx_fund_idx ON petty_cash_transactions (workspace_id, project_id, petty_cash_fund_id, occurred_at);

ALTER TABLE audit_logs
    DROP CONSTRAINT audit_logs_event_name_check,
    DROP CONSTRAINT audit_logs_entity_type_check,
    ADD CONSTRAINT audit_logs_entity_type_check
        CHECK (entity_type IN ('workspace','project','member','role','invitation','milestone','user','phase','tag','crew','department','position','assignment','availability','rate','contract','task','workflow','comment','label','schedule','calendar','baseline','screenplay','scene','character','location','breakdown','shot','shooting_unit','shooting_day','shooting_strip','call_sheet','shot_execution','take','continuity_note','production_issue','production_report','budget','budget_version','budget_line','commitment','cost_commitment','expense','expense_reversal','petty_cash','finance')),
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
            'finance.budget_override'
        ));

ALTER TABLE activity_logs
    DROP CONSTRAINT activity_logs_event_name_check,
    DROP CONSTRAINT activity_logs_entity_type_check,
    ADD CONSTRAINT activity_logs_entity_type_check
        CHECK (entity_type IN ('workspace','project','member','role','invitation','milestone','user','phase','tag','crew','department','position','assignment','availability','rate','contract','task','workflow','comment','label','schedule','calendar','baseline','screenplay','scene','character','location','breakdown','shot','shooting_unit','shooting_day','shooting_strip','call_sheet','shot_execution','take','continuity_note','production_issue','production_report','budget','budget_version','budget_line','commitment','cost_commitment','expense','expense_reversal','petty_cash','finance')),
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
            'finance.budget_override'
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
            'shooting_unit.created','shooting_unit.updated','shooting_unit.archived',
            'shooting_day.created','shooting_day.updated','shooting_day.status_changed','shooting_day.wrapped','shooting_day.archived',
            'shooting_strip.created','shooting_strip.reordered','shooting_strip.deleted',
            'call_sheet.created','call_sheet.updated','call_sheet.published',
            'shot_execution.created','shot_execution.updated',
            'take.created','take.updated','take.selected',
            'continuity_note.created','production_issue.created','production_issue.updated',
            'production_report.finalized'
        ));

ALTER TABLE audit_logs
    DROP CONSTRAINT audit_logs_event_name_check,
    DROP CONSTRAINT audit_logs_entity_type_check,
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
            'shooting_unit.created','shooting_unit.updated','shooting_unit.archived',
            'shooting_day.created','shooting_day.updated','shooting_day.status_changed','shooting_day.wrapped','shooting_day.archived',
            'shooting_strip.created','shooting_strip.reordered','shooting_strip.deleted',
            'call_sheet.created','call_sheet.updated','call_sheet.published',
            'shot_execution.created','shot_execution.updated',
            'take.created','take.updated','take.selected',
            'continuity_note.created','production_issue.created','production_issue.updated',
            'production_report.finalized'
        ));

DROP TABLE petty_cash_transactions, petty_cash_funds, financial_approval_histories, expense_reversals, expense_line_items, expense_requests, cost_commitments, budget_line_items, budget_versions, budget_categories, project_budgets;
SQL);
    }
};
