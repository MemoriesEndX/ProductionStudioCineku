<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesProject;
use App\Models\BudgetCategory;
use App\Models\ExpenseRequest;
use App\Models\ExpenseReversal;
use App\Models\PettyCashFund;
use App\Models\PettyCashTransaction;
use App\Models\ProjectBudget;
use App\Services\FinanceService;
use App\Services\MoneyService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PettyCashController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c, private FinanceService $finance) {}

    public function funds(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'budgets.view']);

        $funds = PettyCashFund::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->with('transactions')
            ->orderBy('code')
            ->get();

        return response()->json(['data' => $funds]);
    }

    public function storeFund(Request $r, string $workspace, string $projectId)
    {
        $validated = $r->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/'],
            'opening_balance' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'custodian_id' => ['nullable', 'integer'],
        ]);

        $fund = DB::transaction(function () use ($projectId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'petty_cash.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot open petty cash funds.');

            $budget = $this->finance->ensureBudget($this->c->workspace->id, $project);
            $budget = ProjectBudget::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($budget->id);
            $code = strtoupper(trim($validated['code']));
            abort_if(PettyCashFund::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->where('code', $code)->exists(), 409, 'Petty cash fund code already exists.');

            $opening = MoneyService::norm($validated['opening_balance']);
            $fund = new PettyCashFund;
            $fund->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'name' => trim($validated['name']),
                'code' => $code,
                'currency' => $budget->currency,
                'custodian_id' => $validated['custodian_id'] ?? auth()->id(),
                'opening_balance' => $opening,
                'current_balance' => $opening,
                'status' => 'open',
                'version' => 1,
                'created_by' => auth()->id(),
            ])->save();

            // Opening allocation is a cash transfer — NOT an actual production expense!
            if (MoneyService::cmp($opening, '0.00') > 0) {
                $txNum = (int) $budget->next_petty_cash_number;
                $budget->next_petty_cash_number = $txNum + 1;
                $budget->save();

                $tx = new PettyCashTransaction;
                $tx->forceFill([
                    'id' => Str::uuid7()->toString(),
                    'workspace_id' => $this->c->workspace->id,
                    'project_id' => $project->id,
                    'petty_cash_fund_id' => $fund->id,
                    'transaction_number' => sprintf('PC-%04d', $txNum),
                    'transaction_type' => 'opening',
                    'amount' => $opening,
                    'balance_after' => $opening,
                    'description' => "Opening allocation for {$fund->name}",
                    'occurred_at' => now(),
                    'created_by' => auth()->id(),
                    'created_at' => now(),
                ])->save();
            }

            SecurityAudit::record($this->c->workspace, 'petty_cash.created', $fund->id, [], ['title' => $fund->name], ['entity_title' => $code]);

            return $fund->load('transactions');
        });

        return response()->json(['data' => $fund], 201);
    }

    public function recordTransaction(Request $r, string $workspace, string $projectId, string $fundId)
    {
        abort_unless(Str::isUuid($fundId), 404);
        $validated = $r->validate([
            'transaction_type' => ['required', 'string', Rule::in(['replenishment', 'disbursement', 'cash_return'])],
            'amount' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'expense_request_id' => ['nullable', 'uuid'],
            'description' => ['required', 'string', 'max:240'],
        ]);

        $tx = DB::transaction(function () use ($projectId, $fundId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'petty_cash.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify petty cash.');

            $budget = ProjectBudget::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->firstOrFail();
            $fund = PettyCashFund::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($fundId);
            abort_if($fund->status === 'closed', 409, 'Closed petty cash funds cannot record transactions.');

            $amount = MoneyService::norm($validated['amount']);
            abort_if(MoneyService::cmp($amount, '0.00') <= 0, 422, 'Transaction amount must be greater than zero.');

            if (! empty($validated['expense_request_id'])) {
                $exp = ExpenseRequest::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($validated['expense_request_id']);
                abort_if($exp->currency !== $fund->currency, 422, 'Expense currency does not match fund currency.');
            }

            $type = $validated['transaction_type'];
            $newBalance = match ($type) {
                'replenishment' => MoneyService::add($fund->current_balance, $amount),
                'disbursement', 'cash_return' => MoneyService::sub($fund->current_balance, $amount),
            };

            abort_if(MoneyService::cmp($newBalance, '0.00') < 0, 409, 'Insufficient petty cash balance (overdraft rejected).');

            $txNum = (int) $budget->next_petty_cash_number;
            $budget->next_petty_cash_number = $txNum + 1;
            $budget->save();

            $fund->current_balance = $newBalance;
            $fund->version = (int) $fund->version + 1;
            $fund->save();

            $tx = new PettyCashTransaction;
            $tx->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'petty_cash_fund_id' => $fund->id,
                'transaction_number' => sprintf('PC-%04d', $txNum),
                'transaction_type' => $type,
                'amount' => $amount,
                'balance_after' => $newBalance,
                'expense_request_id' => $validated['expense_request_id'] ?? null,
                'description' => trim($validated['description']),
                'occurred_at' => now(),
                'created_by' => auth()->id(),
                'created_at' => now(),
            ])->save();

            SecurityAudit::record($this->c->workspace, 'petty_cash.transaction_recorded', $tx->id, [], [], ['entity_title' => $tx->transaction_number]);

            return $tx;
        });

        return response()->json(['data' => $tx], 201);
    }

    public function reconcile(Request $r, string $workspace, string $projectId, string $fundId)
    {
        abort_unless(Str::isUuid($fundId), 404);
        $validated = $r->validate([
            'notes' => ['nullable', 'string', 'max:500'],
            'close' => ['nullable', 'boolean'],
        ]);

        $fund = DB::transaction(function () use ($projectId, $fundId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'petty_cash.reconcile']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot reconcile petty cash.');

            $budget = ProjectBudget::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->firstOrFail();
            $fund = PettyCashFund::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($fundId);
            abort_if($fund->status === 'closed', 409, 'Petty cash fund is already closed.');

            $txNum = (int) $budget->next_petty_cash_number;
            $budget->next_petty_cash_number = $txNum + 1;
            $budget->save();

            $fund->status = ($validated['close'] ?? false) ? 'closed' : 'reconciled';
            $fund->reconciled_at = now();
            if ($fund->status === 'closed') {
                $fund->closed_at = now();
            }
            $fund->version = (int) $fund->version + 1;
            $fund->save();

            $tx = new PettyCashTransaction;
            $tx->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'petty_cash_fund_id' => $fund->id,
                'transaction_number' => sprintf('PC-%04d', $txNum),
                'transaction_type' => 'reconciliation',
                'amount' => '0.00',
                'balance_after' => $fund->current_balance,
                'description' => trim($validated['notes'] ?? 'Fund reconciled'),
                'occurred_at' => now(),
                'created_by' => auth()->id(),
                'created_at' => now(),
            ])->save();

            SecurityAudit::record($this->c->workspace, $fund->status === 'closed' ? 'petty_cash.closed' : 'petty_cash.reconciled', $fund->id, [], [], ['entity_title' => $fund->code]);

            return $fund->load('transactions');
        });

        return response()->json(['data' => $fund]);
    }

    public function reports(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'budgets.view']);

        $wsId = $this->c->workspace->id;
        $summary = $this->finance->summary($wsId, $project);

        $categories = BudgetCategory::forWorkspace($wsId)->where('project_id', $project->id)->orderBy('sort_order')->get()->keyBy('id');
        $recognized = ExpenseRequest::forWorkspace($wsId)->where('project_id', $project->id)->where('status', 'recognized')->whereNull('archived_at')->get(['id', 'budget_category_id', 'amount']);
        $reversals = ExpenseReversal::forWorkspace($wsId)->where('project_id', $project->id)->get(['expense_request_id', 'amount'])->groupBy('expense_request_id');

        $byCategory = [];
        foreach ($recognized as $exp) {
            $revSum = '0.00';
            foreach ($reversals->get($exp->id, collect()) as $rev) {
                $revSum = MoneyService::add($revSum, $rev->amount);
            }
            $net = MoneyService::sub($exp->amount, $revSum);
            $catId = $exp->budget_category_id;
            if (! isset($byCategory[$catId])) {
                $cat = $categories->get($catId);
                $byCategory[$catId] = [
                    'category_id' => $catId,
                    'code' => $cat?->code ?? 'OTHER',
                    'name' => $cat?->name ?? 'Other',
                    'actual_amount' => '0.00',
                ];
            }
            $byCategory[$catId]['actual_amount'] = MoneyService::add($byCategory[$catId]['actual_amount'], $net);
        }

        $lifecycle = ExpenseRequest::forWorkspace($wsId)
            ->where('project_id', $project->id)
            ->whereNull('archived_at')
            ->selectRaw('status, count(*) as count, coalesce(sum(amount), 0) as total')
            ->groupBy('status')
            ->get()
            ->map(fn ($row) => [
                'status' => $row->status,
                'count' => (int) $row->count,
                'total' => MoneyService::norm((string) $row->total),
            ]);

        return response()->json(['data' => [
            'summary' => $summary,
            'by_category' => array_values($byCategory),
            'lifecycle' => $lifecycle,
        ]]);
    }
}
