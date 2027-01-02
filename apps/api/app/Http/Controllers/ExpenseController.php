<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesProject;
use App\Models\BudgetCategory;
use App\Models\CostCommitment;
use App\Models\Department;
use App\Models\ExpenseLineItem;
use App\Models\ExpenseRequest;
use App\Models\ExpenseReversal;
use App\Models\ProjectBudget;
use App\Models\ShootingDay;
use App\Services\FinanceService;
use App\Services\MoneyService;
use App\Services\OutboxService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ExpenseController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c, private FinanceService $finance) {}

    public function commitments(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'budgets.view']);

        $rows = CostCommitment::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->with('category:id,code,name')
            ->orderByDesc('created_at')
            ->get()
            ->map(function ($c) {
                $outstanding = MoneyService::sub(MoneyService::sub($c->original_amount, $c->consumed_amount), $c->released_amount);
                $c->setAttribute('outstanding_amount', $outstanding);

                return $c;
            });

        return response()->json(['data' => $rows]);
    }

    public function storeCommitment(Request $r, string $workspace, string $projectId)
    {
        $validated = $r->validate([
            'budget_category_id' => ['required', 'uuid'],
            'budget_line_logical_key' => ['nullable', 'uuid'],
            'department_id' => ['nullable', 'uuid'],
            'shooting_day_id' => ['nullable', 'uuid'],
            'description' => ['required', 'string', 'max:240'],
            'vendor_name' => ['nullable', 'string', 'max:160'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'amount' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'override_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $comm = DB::transaction(function () use ($projectId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'commitments.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot create commitments.');

            $budget = $this->finance->ensureBudget($this->c->workspace->id, $project);
            $budget = ProjectBudget::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($budget->id);
            if (! empty($validated['currency']) && $validated['currency'] !== $budget->currency) {
                abort(422, "Currency must match project budget currency ({$budget->currency}).");
            }

            BudgetCategory::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($validated['budget_category_id']);
            if (! empty($validated['department_id'])) {
                Department::forWorkspace($this->c->workspace->id)->findOrFail($validated['department_id']);
            }
            if (! empty($validated['shooting_day_id'])) {
                ShootingDay::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($validated['shooting_day_id']);
            }

            $amount = MoneyService::norm($validated['amount']);
            abort_if(MoneyService::cmp($amount, '0.00') <= 0, 422, 'Commitment amount must be greater than zero.');

            $overrideReason = $this->enforceBudgetLimit($project, $amount, $validated['override_reason'] ?? null);

            $num = (int) $budget->next_commitment_number;
            $budget->next_commitment_number = $num + 1;
            $budget->save();

            $comm = new CostCommitment;
            $comm->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'project_budget_id' => $budget->id,
                'commitment_number' => sprintf('CMT-%04d', $num),
                'budget_line_logical_key' => $validated['budget_line_logical_key'] ?? null,
                'budget_category_id' => $validated['budget_category_id'],
                'department_id' => $validated['department_id'] ?? null,
                'shooting_day_id' => $validated['shooting_day_id'] ?? null,
                'description' => trim($validated['description']),
                'vendor_name' => $validated['vendor_name'] ?? null,
                'currency' => $budget->currency,
                'original_amount' => $amount,
                'consumed_amount' => '0.00',
                'released_amount' => '0.00',
                'status' => 'active',
                'override_reason' => $overrideReason,
                'version' => 1,
                'created_by' => auth()->id(),
            ])->save();

            $comm->setAttribute('outstanding_amount', $amount);
            $this->finance->recordHistory($this->c->workspace->id, $project->id, 'cost_commitment', $comm->id, null, 'active', 'created', $overrideReason);
            SecurityAudit::record($this->c->workspace, 'commitment.created', $comm->id, [], ['title' => $comm->description], ['entity_title' => $comm->commitment_number]);
            OutboxService::record($this->c->workspace, 'commitment.created', $comm->id, ['project_id' => $project->id, 'commitment_id' => $comm->id], $project->id);

            return $comm->load('category:id,code,name');
        });

        return response()->json(['data' => $comm], 201);
    }

    public function releaseCommitment(Request $r, string $workspace, string $projectId, string $commitmentId)
    {
        abort_unless(Str::isUuid($commitmentId), 404);
        $validated = $r->validate([
            'amount' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $comm = DB::transaction(function () use ($projectId, $commitmentId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'commitments.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot release commitments.');

            $comm = CostCommitment::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($commitmentId);
            abort_if(! in_array($comm->status, ['active', 'partially_consumed'], true), 409, 'Only active or partially consumed commitments can be released.');

            $release = MoneyService::norm($validated['amount']);
            abort_if(MoneyService::cmp($release, '0.00') <= 0, 422, 'Release amount must be greater than zero.');

            $outstanding = MoneyService::sub(MoneyService::sub($comm->original_amount, $comm->consumed_amount), $comm->released_amount);
            abort_if(MoneyService::cmp($release, $outstanding) > 0, 422, 'Release amount exceeds outstanding commitment balance.');

            $prevStatus = $comm->status;
            $comm->released_amount = MoneyService::add($comm->released_amount, $release);
            $newOutstanding = MoneyService::sub($outstanding, $release);
            if (MoneyService::cmp($newOutstanding, '0.00') === 0) {
                $comm->status = MoneyService::cmp($comm->consumed_amount, '0.00') > 0 ? 'fully_consumed' : 'released';
            }
            $comm->version = (int) $comm->version + 1;
            $comm->save();

            $comm->setAttribute('outstanding_amount', $newOutstanding);
            $this->finance->recordHistory($this->c->workspace->id, $project->id, 'cost_commitment', $comm->id, $prevStatus, $comm->status, 'released', $validated['reason'] ?? null);
            SecurityAudit::record($this->c->workspace, 'commitment.released', $comm->id, [], [], ['entity_title' => $comm->commitment_number, 'reason' => $validated['reason'] ?? '']);

            return $comm;
        });

        return response()->json(['data' => $comm]);
    }

    public function index(Request $r, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'expenses.view']);

        $query = ExpenseRequest::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->whereNull('archived_at')
            ->with(['category:id,code,name', 'commitment:id,commitment_number,status', 'reversals'])
            ->orderByDesc('created_at');

        if ($r->filled('status')) {
            $query->where('status', (string) $r->query('status'));
        }
        if ($r->filled('budget_category_id') && Str::isUuid((string) $r->query('budget_category_id'))) {
            $query->where('budget_category_id', $r->query('budget_category_id'));
        }

        $limit = min(max((int) $r->query('per_page', 50), 1), 100);

        return response()->json(['data' => $query->paginate($limit)]);
    }

    public function show(string $workspace, string $projectId, string $expenseId)
    {
        abort_unless(Str::isUuid($expenseId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'expenses.view']);

        $expense = ExpenseRequest::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->with(['category:id,code,name', 'commitment:id,commitment_number,original_amount,consumed_amount,released_amount,status', 'lineItems', 'reversals'])
            ->findOrFail($expenseId);

        return response()->json(['data' => $expense]);
    }

    public function store(Request $r, string $workspace, string $projectId)
    {
        $validated = $r->validate([
            'budget_category_id' => ['required', 'uuid'],
            'budget_line_logical_key' => ['nullable', 'uuid'],
            'department_id' => ['nullable', 'uuid'],
            'shooting_day_id' => ['nullable', 'uuid'],
            'commitment_id' => ['nullable', 'uuid'],
            'expense_date' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:240'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'amount' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['nullable', 'array', 'max:50'],
            'lines.*.description' => ['required_with:lines', 'string', 'max:240'],
            'lines.*.quantity' => ['required_with:lines', 'regex:/^\d+(\.\d{1,4})?$/'],
            'lines.*.unit_cost' => ['required_with:lines', 'regex:/^\d+(\.\d{1,2})?$/'],
        ]);

        $expense = DB::transaction(function () use ($projectId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'expenses.create']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot create expenses.');

            $budget = $this->finance->ensureBudget($this->c->workspace->id, $project);
            $budget = ProjectBudget::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($budget->id);
            if (! empty($validated['currency']) && $validated['currency'] !== $budget->currency) {
                abort(422, "Expense currency must match project budget currency ({$budget->currency}).");
            }

            BudgetCategory::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($validated['budget_category_id']);
            if (! empty($validated['commitment_id'])) {
                $comm = CostCommitment::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($validated['commitment_id']);
                abort_if(! in_array($comm->status, ['active', 'partially_consumed'], true), 409, 'Linked commitment is not active.');
            }
            if (! empty($validated['department_id'])) {
                Department::forWorkspace($this->c->workspace->id)->findOrFail($validated['department_id']);
            }
            if (! empty($validated['shooting_day_id'])) {
                ShootingDay::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($validated['shooting_day_id']);
            }

            $total = '0.00';
            $preparedLines = [];
            if (! empty($validated['lines'])) {
                foreach ($validated['lines'] as $l) {
                    $qty = MoneyService::norm($l['quantity'], MoneyService::QTY_SCALE);
                    $uc = MoneyService::norm($l['unit_cost']);
                    $amt = MoneyService::mulLine($qty, $uc);
                    $total = MoneyService::add($total, $amt);
                    $preparedLines[] = ['description' => trim($l['description']), 'quantity' => $qty, 'unit_cost' => $uc, 'amount' => $amt];
                }
            } elseif (isset($validated['amount'])) {
                $total = MoneyService::norm($validated['amount']);
            }
            abort_if(MoneyService::cmp($total, '0.00') <= 0, 422, 'Expense amount must be greater than zero.');

            $num = (int) $budget->next_expense_number;
            $budget->next_expense_number = $num + 1;
            $budget->save();

            $expense = new ExpenseRequest;
            $expense->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'project_budget_id' => $budget->id,
                'expense_number' => sprintf('EXP-%04d', $num),
                'budget_line_logical_key' => $validated['budget_line_logical_key'] ?? null,
                'budget_category_id' => $validated['budget_category_id'],
                'department_id' => $validated['department_id'] ?? null,
                'shooting_day_id' => $validated['shooting_day_id'] ?? null,
                'commitment_id' => $validated['commitment_id'] ?? null,
                'requester_id' => auth()->id(),
                'expense_date' => $validated['expense_date'],
                'description' => trim($validated['description']),
                'currency' => $budget->currency,
                'amount' => $total,
                'status' => 'draft',
                'notes' => $validated['notes'] ?? null,
                'version' => 1,
                'created_by' => auth()->id(),
            ])->save();

            foreach ($preparedLines as $pl) {
                $li = new ExpenseLineItem;
                $li->forceFill([
                    'id' => Str::uuid7()->toString(),
                    'workspace_id' => $this->c->workspace->id,
                    'project_id' => $project->id,
                    'expense_request_id' => $expense->id,
                    ...$pl,
                    'created_at' => now(),
                ])->save();
            }

            $this->finance->recordHistory($this->c->workspace->id, $project->id, 'expense_request', $expense->id, null, 'draft', 'created');
            SecurityAudit::record($this->c->workspace, 'expense.created', $expense->id, [], ['title' => $expense->description], ['entity_title' => $expense->expense_number]);

            return $expense->load(['category:id,code,name', 'lineItems']);
        });

        return response()->json(['data' => $expense], 201);
    }

    public function submit(Request $r, string $workspace, string $projectId, string $expenseId)
    {
        abort_unless(Str::isUuid($expenseId), 404);
        $validated = $r->validate(['expected_version' => ['required', 'integer', 'min:1']]);

        $expense = DB::transaction(function () use ($projectId, $expenseId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'expenses.create']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot submit expenses.');

            $expense = ExpenseRequest::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($expenseId);
            abort_if((int) $expense->version !== (int) $validated['expected_version'], 409, 'Expense version conflict.');
            abort_if(! in_array($expense->status, ['draft', 'returned'], true), 409, 'Only draft or returned expenses can be submitted.');

            $prev = $expense->status;
            $expense->status = 'submitted';
            $expense->submitted_at = now();
            $expense->version = (int) $expense->version + 1;
            $expense->save();

            $this->finance->recordHistory($this->c->workspace->id, $project->id, 'expense_request', $expense->id, $prev, 'submitted', 'submitted');
            SecurityAudit::record($this->c->workspace, 'expense.submitted', $expense->id, [], [], ['entity_title' => $expense->expense_number]);

            return $expense;
        });

        return response()->json(['data' => $expense]);
    }

    public function approve(Request $r, string $workspace, string $projectId, string $expenseId)
    {
        abort_unless(Str::isUuid($expenseId), 404);
        $validated = $r->validate([
            'expected_version' => ['required', 'integer', 'min:1'],
            'override_reason' => ['nullable', 'string', 'max:500'],
            'self_approval_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $expense = DB::transaction(function () use ($projectId, $expenseId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'expenses.approve']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot approve expenses.');

            ProjectBudget::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->firstOrFail();
            $expense = ExpenseRequest::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($expenseId);
            abort_if((int) $expense->version !== (int) $validated['expected_version'], 409, 'Expense version conflict.');
            abort_if($expense->status !== 'submitted', 409, 'Only submitted expenses can be approved.');

            // Strict separation of duties
            $isSelf = (int) $expense->requester_id === (int) auth()->id();
            $selfReason = null;
            if ($isSelf) {
                $isOwner = $this->c->workspace->owner_id === auth()->id();
                $reason = trim((string) ($validated['self_approval_reason'] ?? ''));
                if (! $isOwner || $reason === '') {
                    abort(403, 'Separation of duties: requester cannot approve their own expense without explicit owner exception and reason.');
                }
                $selfReason = $reason;
            }

            // If NOT linked to a commitment, reserve budget availability now (over-budget protection)
            $overrideReason = $selfReason;
            if (! $expense->commitment_id) {
                $budgetOverride = $this->enforceBudgetLimit($project, $expense->amount, $validated['override_reason'] ?? null);
                $overrideReason = $budgetOverride ?: $overrideReason;
            } else {
                $comm = CostCommitment::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($expense->commitment_id);
                $outstanding = MoneyService::sub(MoneyService::sub($comm->original_amount, $comm->consumed_amount), $comm->released_amount);
                abort_if(MoneyService::cmp($expense->amount, $outstanding) > 0, 409, 'Expense amount exceeds linked commitment outstanding balance.');
            }

            $expense->status = 'approved';
            $expense->approved_at = now();
            $expense->approved_by = auth()->id();
            $expense->override_reason = $overrideReason;
            $expense->version = (int) $expense->version + 1;
            $expense->save();

            $this->finance->recordHistory($this->c->workspace->id, $project->id, 'expense_request', $expense->id, 'submitted', 'approved', 'approved', $overrideReason);
            SecurityAudit::record($this->c->workspace, 'expense.approved', $expense->id, [], [], ['entity_title' => $expense->expense_number, 'reason' => $overrideReason ?? '']);
            OutboxService::record($this->c->workspace, 'expense.approved', $expense->id, ['project_id' => $project->id, 'expense_id' => $expense->id], $project->id);

            return $expense;
        });

        return response()->json(['data' => $expense]);
    }

    public function reject(Request $r, string $workspace, string $projectId, string $expenseId)
    {
        abort_unless(Str::isUuid($expenseId), 404);
        $validated = $r->validate([
            'expected_version' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            'action' => ['nullable', 'string', Rule::in(['reject', 'return'])],
        ]);

        $expense = DB::transaction(function () use ($projectId, $expenseId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'expenses.approve']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot reject expenses.');

            $expense = ExpenseRequest::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($expenseId);
            abort_if((int) $expense->version !== (int) $validated['expected_version'], 409, 'Expense version conflict.');
            abort_if($expense->status !== 'submitted', 409, 'Only submitted expenses can be rejected or returned.');

            $toStatus = ($validated['action'] ?? 'reject') === 'return' ? 'returned' : 'rejected';
            $expense->status = $toStatus;
            $expense->rejection_reason = trim($validated['reason']);
            $expense->rejected_at = now();
            $expense->rejected_by = auth()->id();
            $expense->version = (int) $expense->version + 1;
            $expense->save();

            $this->finance->recordHistory($this->c->workspace->id, $project->id, 'expense_request', $expense->id, 'submitted', $toStatus, $toStatus, $validated['reason']);
            SecurityAudit::record($this->c->workspace, $toStatus === 'returned' ? 'expense.returned' : 'expense.rejected', $expense->id, [], [], ['entity_title' => $expense->expense_number, 'reason' => $validated['reason']]);

            return $expense;
        });

        return response()->json(['data' => $expense]);
    }

    /**
     * Atomically recognize an approved expense as an actual production cost.
     * If linked to a commitment, consumes the exact amount from outstanding commitment (no double counting).
     */
    public function recognize(Request $r, string $workspace, string $projectId, string $expenseId)
    {
        abort_unless(Str::isUuid($expenseId), 404);
        $validated = $r->validate([
            'expected_version' => ['required', 'integer', 'min:1'],
            'settlement_reference' => ['nullable', 'string', 'max:120'],
            'settlement_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $expense = DB::transaction(function () use ($projectId, $expenseId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'expenses.recognize']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot recognize expenses.');

            ProjectBudget::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->firstOrFail();
            $expense = ExpenseRequest::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($expenseId);
            abort_if((int) $expense->version !== (int) $validated['expected_version'], 409, 'Expense version conflict.');
            abort_if($expense->status !== 'approved', 409, 'Only approved expenses can be recognized as actual costs.');

            if ($expense->commitment_id) {
                $comm = CostCommitment::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($expense->commitment_id);
                $outstanding = MoneyService::sub(MoneyService::sub($comm->original_amount, $comm->consumed_amount), $comm->released_amount);
                abort_if(MoneyService::cmp($expense->amount, $outstanding) > 0, 409, 'Expense amount exceeds outstanding commitment balance.');

                $comm->consumed_amount = MoneyService::add($comm->consumed_amount, $expense->amount);
                $newOutstanding = MoneyService::sub($outstanding, $expense->amount);
                $comm->status = MoneyService::cmp($newOutstanding, '0.00') === 0 ? 'fully_consumed' : 'partially_consumed';
                $comm->version = (int) $comm->version + 1;
                $comm->save();

                SecurityAudit::record($this->c->workspace, 'commitment.consumed', $comm->id, [], [], ['entity_title' => $comm->commitment_number]);
            }

            $expense->status = 'recognized';
            $expense->recognized_at = now();
            $expense->recognized_by = auth()->id();
            $expense->settlement_reference = $validated['settlement_reference'] ?? null;
            $expense->settlement_date = $validated['settlement_date'] ?? now()->toDateString();
            $expense->version = (int) $expense->version + 1;
            $expense->save();

            $this->finance->recordHistory($this->c->workspace->id, $project->id, 'expense_request', $expense->id, 'approved', 'recognized', 'recognized');
            SecurityAudit::record($this->c->workspace, 'expense.recognized', $expense->id, [], [], ['entity_title' => $expense->expense_number]);
            OutboxService::record($this->c->workspace, 'expense.recognized', $expense->id, ['project_id' => $project->id, 'expense_id' => $expense->id], $project->id);

            return $expense->load('commitment:id,commitment_number,original_amount,consumed_amount,released_amount,status');
        });

        return response()->json(['data' => $expense]);
    }

    public function reverse(Request $r, string $workspace, string $projectId, string $expenseId)
    {
        abort_unless(Str::isUuid($expenseId), 404);
        $validated = $r->validate([
            'amount' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            'restore_commitment' => ['nullable', 'boolean'],
        ]);

        $reversal = DB::transaction(function () use ($projectId, $expenseId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'expenses.reverse']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot reverse expenses.');

            $expense = ExpenseRequest::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($expenseId);
            abort_if($expense->status !== 'recognized', 409, 'Only recognized expenses can be reversed.');

            $amt = MoneyService::norm($validated['amount']);
            abort_if(MoneyService::cmp($amt, '0.00') <= 0, 422, 'Reversal amount must be greater than zero.');

            $alreadyReversed = MoneyService::norm((string) (ExpenseReversal::forWorkspace($this->c->workspace->id)->where('expense_request_id', $expense->id)->sum('amount') ?? '0.00'));
            $remaining = MoneyService::sub($expense->amount, $alreadyReversed);
            abort_if(MoneyService::cmp($amt, $remaining) > 0, 409, 'Cumulative reversal amount exceeds recognized expense amount.');

            $restoreComm = (bool) ($validated['restore_commitment'] ?? false) && $expense->commitment_id !== null;
            if ($restoreComm) {
                $comm = CostCommitment::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($expense->commitment_id);
                abort_if(MoneyService::cmp($amt, $comm->consumed_amount) > 0, 409, 'Cannot restore more than consumed commitment amount.');
                $comm->consumed_amount = MoneyService::sub($comm->consumed_amount, $amt);
                $comm->status = MoneyService::cmp($comm->consumed_amount, '0.00') === 0 ? 'active' : 'partially_consumed';
                $comm->version = (int) $comm->version + 1;
                $comm->save();
            }

            $reversal = new ExpenseReversal;
            $reversal->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'expense_request_id' => $expense->id,
                'amount' => $amt,
                'reason' => trim($validated['reason']),
                'commitment_restored' => $restoreComm,
                'reversed_at' => now(),
                'created_by' => auth()->id(),
                'created_at' => now(),
            ])->save();

            $this->finance->recordHistory($this->c->workspace->id, $project->id, 'expense_request', $expense->id, 'recognized', 'recognized', 'reversed', $validated['reason']);
            SecurityAudit::record($this->c->workspace, 'expense.reversed', $reversal->id, [], [], ['entity_title' => $expense->expense_number, 'reason' => $validated['reason']]);

            return $reversal;
        });

        return response()->json(['data' => $reversal], 201);
    }

    private function enforceBudgetLimit($project, string $amount, ?string $overrideReason): ?string
    {
        $summary = $this->finance->summary($this->c->workspace->id, $project);
        if (MoneyService::cmp($amount, (string) $summary['available_budget']) <= 0) {
            return null;
        }

        $reason = trim((string) ($overrideReason ?? ''));
        if (! Gate::allows('perform', [$this->c->workspace, 'finance.override_budget']) || $reason === '') {
            abort(409, 'Insufficient available budget. An authorized budget override with reason is required.');
        }

        SecurityAudit::record($this->c->workspace, 'finance.budget_override', $project->id, [], [], ['entity_title' => $project->project_code, 'reason' => $reason]);

        return $reason;
    }
}
