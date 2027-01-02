<?php

namespace App\Services;

use App\Models\BudgetCategory;
use App\Models\BudgetVersion;
use App\Models\CostCommitment;
use App\Models\ExpenseRequest;
use App\Models\ExpenseReversal;
use App\Models\FinancialApprovalHistory;
use App\Models\Project;
use App\Models\ProjectBudget;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Authoritative financial ledger calculations and provisioning for Phase 11.
 * All monetary math uses MoneyService (bcmath, scale=2, half-up rounding).
 */
class FinanceService
{
    public const DEFAULT_CATEGORIES = [
        ['code' => 'DEV', 'name' => 'Development', 'sort_order' => 10],
        ['code' => 'PRE', 'name' => 'Pre-production', 'sort_order' => 20],
        ['code' => 'CAST', 'name' => 'Cast and Talent', 'sort_order' => 30],
        ['code' => 'CREW', 'name' => 'Production Crew', 'sort_order' => 40],
        ['code' => 'CAM', 'name' => 'Camera Department', 'sort_order' => 50],
        ['code' => 'LGT', 'name' => 'Lighting and Grip', 'sort_order' => 60],
        ['code' => 'SND', 'name' => 'Sound Department', 'sort_order' => 70],
        ['code' => 'ART', 'name' => 'Art Department', 'sort_order' => 80],
        ['code' => 'WRD', 'name' => 'Wardrobe', 'sort_order' => 90],
        ['code' => 'HMU', 'name' => 'Hair and Makeup', 'sort_order' => 100],
        ['code' => 'LOC', 'name' => 'Locations', 'sort_order' => 110],
        ['code' => 'EQP', 'name' => 'Equipment Rental', 'sort_order' => 120],
        ['code' => 'TRN', 'name' => 'Transportation', 'sort_order' => 130],
        ['code' => 'ACC', 'name' => 'Accommodation', 'sort_order' => 140],
        ['code' => 'CAT', 'name' => 'Catering', 'sort_order' => 150],
        ['code' => 'PST', 'name' => 'Post-production', 'sort_order' => 160],
        ['code' => 'MUS', 'name' => 'Music and Licensing', 'sort_order' => 170],
        ['code' => 'MKT', 'name' => 'Marketing and Distribution', 'sort_order' => 180],
        ['code' => 'INS', 'name' => 'Insurance and Administration', 'sort_order' => 190],
        ['code' => 'CTG', 'name' => 'Contingency', 'sort_order' => 200],
    ];

    public function ensureBudget(string $workspaceId, Project $project, ?string $currency = null): ProjectBudget
    {
        $budget = ProjectBudget::forWorkspace($workspaceId)->where('project_id', $project->id)->first();
        if (! $budget) {
            $curr = strtoupper($currency ?: ($project->currency ?: 'IDR'));
            if (! preg_match('/^[A-Z]{3}$/', $curr)) {
                $curr = 'IDR';
            }
            $now = now();
            // Atomic INSERT ... ON CONFLICT DO NOTHING — safe inside PostgreSQL transactions and concurrent requests
            DB::table('project_budgets')->insertOrIgnore([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $workspaceId,
                'project_id' => $project->id,
                'currency' => $curr,
                'next_version_number' => 1,
                'next_expense_number' => 1,
                'next_commitment_number' => 1,
                'next_petty_cash_number' => 1,
                'version' => 1,
                'created_by' => auth()->id(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $budget = ProjectBudget::forWorkspace($workspaceId)->where('project_id', $project->id)->firstOrFail();
        }

        $existingCount = BudgetCategory::forWorkspace($workspaceId)->where('project_id', $project->id)->count();
        if ($existingCount < count(self::DEFAULT_CATEGORIES)) {
            $now = now();
            $rows = [];
            foreach (self::DEFAULT_CATEGORIES as $tpl) {
                $rows[] = [
                    'id' => Str::uuid7()->toString(),
                    'workspace_id' => $workspaceId,
                    'project_id' => $project->id,
                    'code' => $tpl['code'],
                    'name' => $tpl['name'],
                    'sort_order' => $tpl['sort_order'],
                    'created_by' => auth()->id(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            DB::table('budget_categories')->insertOrIgnore($rows);
        }

        return $budget;
    }

    /**
     * Authoritative Budget Availability formula:
     *   A = B - E - C - R
     * where:
     *   B = active approved baseline total
     *   E = recognized expenses minus valid reversals
     *   C = active/partially_consumed commitments: SUM(original - consumed - released)
     *   R = approved expenses NOT linked to a commitment and NOT yet recognized
     *
     * @return array<string, string|int|null>
     */
    public function summary(string $workspaceId, Project $project): array
    {
        $budget = $this->ensureBudget($workspaceId, $project);
        $activeVersion = $budget->active_version_id
            ? BudgetVersion::forWorkspace($workspaceId)->where('project_id', $project->id)->find($budget->active_version_id)
            : null;

        $approvedBudget = $activeVersion ? MoneyService::norm($activeVersion->total_amount) : '0.00';

        // Recognized expenses
        $recognizedRaw = (string) (ExpenseRequest::forWorkspace($workspaceId)
            ->where('project_id', $project->id)
            ->where('status', 'recognized')
            ->whereNull('archived_at')
            ->sum('amount') ?? '0.00');
        $reversalsRaw = (string) (ExpenseReversal::forWorkspace($workspaceId)
            ->where('project_id', $project->id)
            ->sum('amount') ?? '0.00');
        $actualExpenses = MoneyService::sub($recognizedRaw, $reversalsRaw);

        // Outstanding commitments (only active / partially_consumed)
        $commitments = CostCommitment::forWorkspace($workspaceId)
            ->where('project_id', $project->id)
            ->whereIn('status', ['active', 'partially_consumed'])
            ->get(['original_amount', 'consumed_amount', 'released_amount']);
        $outstandingCommitments = '0.00';
        foreach ($commitments as $c) {
            $rem = MoneyService::sub(MoneyService::sub($c->original_amount, $c->consumed_amount), $c->released_amount);
            $outstandingCommitments = MoneyService::add($outstandingCommitments, $rem);
        }

        // Additional approved reservations (approved expenses NOT linked to a commitment)
        $additionalReserved = MoneyService::norm((string) (ExpenseRequest::forWorkspace($workspaceId)
            ->where('project_id', $project->id)
            ->where('status', 'approved')
            ->whereNull('commitment_id')
            ->whereNull('archived_at')
            ->sum('amount') ?? '0.00'));

        // Pending (submitted) requests — informational only, NOT subtracted from available
        $pendingSubmitted = MoneyService::norm((string) (ExpenseRequest::forWorkspace($workspaceId)
            ->where('project_id', $project->id)
            ->where('status', 'submitted')
            ->whereNull('archived_at')
            ->sum('amount') ?? '0.00'));

        // A = B - E - C - R (never silently clamped to zero!)
        $committedPlusReserved = MoneyService::add($outstandingCommitments, $additionalReserved);
        $totalEncumbered = MoneyService::add($actualExpenses, $committedPlusReserved);
        $availableBudget = MoneyService::sub($approvedBudget, $totalEncumbered);

        return [
            'budget_id' => $budget->id,
            'active_version_id' => $activeVersion?->id,
            'active_version_number' => $activeVersion?->version_number,
            'currency' => $budget->currency,
            'approved_budget' => $approvedBudget,
            'actual_expenses' => $actualExpenses,
            'gross_recognized_expenses' => MoneyService::norm($recognizedRaw),
            'total_reversals' => MoneyService::norm($reversalsRaw),
            'outstanding_commitments' => $outstandingCommitments,
            'additional_approved_reservations' => $additionalReserved,
            'pending_submitted_requests' => $pendingSubmitted,
            'available_budget' => $availableBudget,
            'actual_utilization_percent' => MoneyService::pct($actualExpenses, $approvedBudget),
            'combined_utilization_percent' => MoneyService::pct($totalEncumbered, $approvedBudget),
        ];
    }

    public function recordHistory(
        string $workspaceId,
        string $projectId,
        string $entityType,
        string $entityId,
        ?string $fromStatus,
        string $toStatus,
        string $action,
        ?string $reason = null,
    ): void {
        $hist = new FinancialApprovalHistory;
        $hist->forceFill([
            'id' => Str::uuid7()->toString(),
            'workspace_id' => $workspaceId,
            'project_id' => $projectId,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'action' => $action,
            'reason' => $reason,
            'actor_id' => auth()->id(),
            'created_at' => now(),
        ])->save();
    }
}
