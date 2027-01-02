<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesProject;
use App\Models\BudgetCategory;
use App\Models\BudgetLineItem;
use App\Models\BudgetVersion;
use App\Models\CrewRate;
use App\Models\Department;
use App\Models\ProductionPhase;
use App\Models\ProjectBudget;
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

class BudgetController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c, private FinanceService $finance) {}

    public function overview(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'budgets.view']);

        return response()->json(['data' => $this->finance->summary($this->c->workspace->id, $project)]);
    }

    public function categories(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'budgets.view']);

        $this->finance->ensureBudget($this->c->workspace->id, $project);
        $rows = BudgetCategory::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->whereNull('archived_at')
            ->orderBy('sort_order')
            ->orderBy('code')
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function versions(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'budgets.view']);

        $budget = $this->finance->ensureBudget($this->c->workspace->id, $project);
        $versions = BudgetVersion::forWorkspace($this->c->workspace->id)
            ->where('project_budget_id', $budget->id)
            ->withCount('lines')
            ->orderByDesc('version_number')
            ->get();

        return response()->json(['data' => $versions]);
    }

    public function showVersion(string $workspace, string $projectId, string $versionId)
    {
        abort_unless(Str::isUuid($versionId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'budgets.view']);

        $version = BudgetVersion::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->with('lines.category:id,code,name')
            ->findOrFail($versionId);

        // Hide crew_rate_snapshot from actors without crew.rates.view
        if (! Gate::allows('perform', [$this->c->workspace, 'crew.rates.view'])) {
            $version->lines->each(fn ($line) => $line->makeHidden('crew_rate_snapshot'));
        }

        return response()->json(['data' => $version]);
    }

    public function storeVersion(Request $r, string $workspace, string $projectId)
    {
        $validated = $r->validate([
            'title' => ['required', 'string', 'max:160'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'amendment_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $version = DB::transaction(function () use ($projectId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'budgets.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot create budget versions.');

            $budget = $this->finance->ensureBudget($this->c->workspace->id, $project, $validated['currency'] ?? null);
            $budget = ProjectBudget::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($budget->id);

            if (! empty($validated['currency']) && $validated['currency'] !== $budget->currency) {
                abort(422, "Budget currency must match project budget currency ({$budget->currency}).");
            }

            $verNum = (int) $budget->next_version_number;
            $budget->next_version_number = $verNum + 1;
            $budget->save();

            $version = new BudgetVersion;
            $version->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'project_budget_id' => $budget->id,
                'version_number' => $verNum,
                'title' => trim($validated['title']),
                'status' => 'draft',
                'currency' => $budget->currency,
                'total_amount' => '0.00',
                'amendment_reason' => $validated['amendment_reason'] ?? null,
                'version' => 1,
                'created_by' => auth()->id(),
            ])->save();

            $this->finance->recordHistory($this->c->workspace->id, $project->id, 'budget_version', $version->id, null, 'draft', 'created');
            SecurityAudit::record($this->c->workspace, 'budget.version_created', $version->id, [], ['title' => $version->title], ['entity_title' => $version->title, 'count' => $verNum]);

            return $version->load('lines');
        });

        return response()->json(['data' => $version], 201);
    }

    public function amendVersion(Request $r, string $workspace, string $projectId, string $sourceVersionId)
    {
        abort_unless(Str::isUuid($sourceVersionId), 404);
        $validated = $r->validate([
            'title' => ['nullable', 'string', 'max:160'],
            'amendment_reason' => ['required', 'string', 'max:1000'],
        ]);

        $newVersion = DB::transaction(function () use ($projectId, $sourceVersionId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'budgets.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot amend budgets.');

            $source = BudgetVersion::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->with('lines')
                ->lockForUpdate()
                ->findOrFail($sourceVersionId);
            abort_if(! in_array($source->status, ['approved', 'superseded'], true), 409, 'Only approved or superseded baselines can be amended.');

            $budget = ProjectBudget::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($source->project_budget_id);
            $verNum = (int) $budget->next_version_number;
            $budget->next_version_number = $verNum + 1;
            $budget->save();

            $newVersion = new BudgetVersion;
            $newVersion->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'project_budget_id' => $budget->id,
                'version_number' => $verNum,
                'title' => trim($validated['title'] ?? "{$source->title} (Amendment v{$verNum})"),
                'status' => 'draft',
                'currency' => $budget->currency,
                'total_amount' => $source->total_amount,
                'amendment_reason' => trim($validated['amendment_reason']),
                'version' => 1,
                'created_by' => auth()->id(),
            ])->save();

            foreach ($source->lines as $line) {
                $copy = new BudgetLineItem;
                $copy->forceFill([
                    'id' => Str::uuid7()->toString(),
                    'workspace_id' => $this->c->workspace->id,
                    'project_id' => $project->id,
                    'budget_version_id' => $newVersion->id,
                    'logical_key' => $line->logical_key,
                    'budget_category_id' => $line->budget_category_id,
                    'department_id' => $line->department_id,
                    'production_phase_id' => $line->production_phase_id,
                    'cost_code' => $line->cost_code,
                    'description' => $line->description,
                    'unit' => $line->unit,
                    'custom_unit' => $line->custom_unit,
                    'quantity' => $line->quantity,
                    'unit_cost' => $line->unit_cost,
                    'estimated_amount' => $line->estimated_amount,
                    'crew_rate_snapshot' => $line->crew_rate_snapshot,
                    'notes' => $line->notes,
                    'sort_order' => $line->sort_order,
                ])->save();
            }

            $this->finance->recordHistory($this->c->workspace->id, $project->id, 'budget_version', $newVersion->id, null, 'draft', 'amended', $validated['amendment_reason']);
            SecurityAudit::record($this->c->workspace, 'budget.amended', $newVersion->id, [], ['title' => $newVersion->title], ['entity_title' => $newVersion->title, 'count' => $verNum]);

            return $newVersion->load('lines');
        });

        return response()->json(['data' => $newVersion], 201);
    }

    public function storeLine(Request $r, string $workspace, string $projectId, string $versionId)
    {
        abort_unless(Str::isUuid($versionId), 404);
        $validated = $r->validate([
            'budget_category_id' => ['required', 'uuid'],
            'department_id' => ['nullable', 'uuid'],
            'production_phase_id' => ['nullable', 'uuid'],
            'crew_rate_id' => ['nullable', 'uuid'],
            'cost_code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_.-]+$/'],
            'description' => ['required', 'string', 'max:240'],
            'unit' => ['nullable', 'string', Rule::in(['item', 'person', 'hour', 'day', 'week', 'project', 'custom'])],
            'custom_unit' => ['nullable', 'string', 'max:40'],
            'quantity' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'unit_cost' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $line = DB::transaction(function () use ($projectId, $versionId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'budgets.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify budget lines.');

            $version = BudgetVersion::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($versionId);
            abort_if($version->status !== 'draft', 409, 'Only draft budget versions can be edited.');

            BudgetCategory::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($validated['budget_category_id']);
            if (! empty($validated['department_id'])) {
                Department::forWorkspace($this->c->workspace->id)->findOrFail($validated['department_id']);
            }
            if (! empty($validated['production_phase_id'])) {
                ProductionPhase::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($validated['production_phase_id']);
            }

            $rateSnapshot = null;
            if (! empty($validated['crew_rate_id'])) {
                Gate::authorize('perform', [$this->c->workspace, 'crew.rates.view']);
                $rate = CrewRate::forWorkspace($this->c->workspace->id)->findOrFail($validated['crew_rate_id']);
                abort_if($rate->currency !== $version->currency, 422, 'Crew rate currency does not match budget currency.');
                $rateSnapshot = MoneyService::norm($rate->amount);
            }

            $qty = MoneyService::norm($validated['quantity'], MoneyService::QTY_SCALE);
            $unitCost = MoneyService::norm($validated['unit_cost']);
            $estimated = MoneyService::mulLine($qty, $unitCost);
            $code = strtoupper(trim($validated['cost_code']));

            $dup = BudgetLineItem::forWorkspace($this->c->workspace->id)->where('budget_version_id', $version->id)->where('cost_code', $code)->exists();
            abort_if($dup, 409, 'Cost code already exists in this budget version.');

            $line = new BudgetLineItem;
            $line->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'budget_version_id' => $version->id,
                'logical_key' => Str::uuid7()->toString(),
                'budget_category_id' => $validated['budget_category_id'],
                'department_id' => $validated['department_id'] ?? null,
                'production_phase_id' => $validated['production_phase_id'] ?? null,
                'cost_code' => $code,
                'description' => trim($validated['description']),
                'unit' => $validated['unit'] ?? 'item',
                'custom_unit' => $validated['custom_unit'] ?? null,
                'quantity' => $qty,
                'unit_cost' => $unitCost,
                'estimated_amount' => $estimated,
                'crew_rate_snapshot' => $rateSnapshot,
                'notes' => $validated['notes'] ?? null,
                'sort_order' => ((int) BudgetLineItem::forWorkspace($this->c->workspace->id)->where('budget_version_id', $version->id)->max('sort_order')) + 1000,
            ])->save();

            $this->recalculateVersionTotal($version);
            SecurityAudit::record($this->c->workspace, 'budget.line_updated', $line->id, [], ['title' => $line->description], ['entity_title' => $code]);

            return $line->load('category:id,code,name');
        });

        return response()->json(['data' => $line], 201);
    }

    public function submitVersion(Request $r, string $workspace, string $projectId, string $versionId)
    {
        abort_unless(Str::isUuid($versionId), 404);
        $validated = $r->validate(['expected_version' => ['required', 'integer', 'min:1']]);

        $version = DB::transaction(function () use ($projectId, $versionId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'budgets.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot submit budgets.');

            $version = BudgetVersion::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($versionId);
            abort_if((int) $version->version !== (int) $validated['expected_version'], 409, 'Budget version conflict.');
            abort_if($version->status !== 'draft', 409, 'Only draft budget versions can be submitted.');
            abort_if(MoneyService::cmp($version->total_amount, '0.00') <= 0, 422, 'Cannot submit an empty or zero-total budget version.');

            $version->status = 'submitted';
            $version->submitted_at = now();
            $version->submitted_by = auth()->id();
            $version->version = (int) $version->version + 1;
            $version->save();

            $this->finance->recordHistory($this->c->workspace->id, $project->id, 'budget_version', $version->id, 'draft', 'submitted', 'submitted');
            SecurityAudit::record($this->c->workspace, 'budget.submitted', $version->id, [], [], ['entity_title' => $version->title]);
            OutboxService::record($this->c->workspace, 'budget.submitted', $version->id, ['project_id' => $project->id, 'budget_version_id' => $version->id], $project->id);

            return $version;
        });

        return response()->json(['data' => $version]);
    }

    public function approveVersion(Request $r, string $workspace, string $projectId, string $versionId)
    {
        abort_unless(Str::isUuid($versionId), 404);
        $validated = $r->validate([
            'expected_version' => ['required', 'integer', 'min:1'],
            'self_approval_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $version = DB::transaction(function () use ($projectId, $versionId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'budgets.approve']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot approve budgets.');

            $budget = ProjectBudget::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->firstOrFail();
            $version = BudgetVersion::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($versionId);
            abort_if((int) $version->version !== (int) $validated['expected_version'], 409, 'Budget version conflict.');
            abort_if($version->status !== 'submitted', 409, 'Only submitted budget versions can be approved.');

            // Strict separation of duties: requester cannot approve own submission unless explicit owner exception with reason
            $isSelf = (int) $version->submitted_by === (int) auth()->id();
            $overrideReason = null;
            if ($isSelf) {
                $isOwner = $this->c->workspace->owner_id === auth()->id();
                $reason = trim((string) ($validated['self_approval_reason'] ?? ''));
                if (! $isOwner || $reason === '') {
                    abort(403, 'Separation of duties: submitter cannot approve their own budget version without explicit owner exception and reason.');
                }
                $overrideReason = $reason;
            }

            // Supersede any existing approved baseline
            BudgetVersion::forWorkspace($this->c->workspace->id)
                ->where('project_budget_id', $budget->id)
                ->where('status', 'approved')
                ->update(['status' => 'superseded']);

            $version->status = 'approved';
            $version->approved_at = now();
            $version->approved_by = auth()->id();
            $version->override_reason = $overrideReason;
            $version->version = (int) $version->version + 1;
            $version->save();

            $budget->active_version_id = $version->id;
            $budget->version = (int) $budget->version + 1;
            $budget->save();

            $this->finance->recordHistory($this->c->workspace->id, $project->id, 'budget_version', $version->id, 'submitted', 'approved', 'approved', $overrideReason);
            SecurityAudit::record($this->c->workspace, 'budget.approved', $version->id, [], [], ['entity_title' => $version->title, 'reason' => $overrideReason ?? '']);
            OutboxService::record($this->c->workspace, 'budget.approved', $version->id, ['project_id' => $project->id, 'budget_version_id' => $version->id], $project->id);

            return $version;
        });

        return response()->json(['data' => $version]);
    }

    public function rejectVersion(Request $r, string $workspace, string $projectId, string $versionId)
    {
        abort_unless(Str::isUuid($versionId), 404);
        $validated = $r->validate([
            'expected_version' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $version = DB::transaction(function () use ($projectId, $versionId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'budgets.approve']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot reject budgets.');

            $version = BudgetVersion::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($versionId);
            abort_if((int) $version->version !== (int) $validated['expected_version'], 409, 'Budget version conflict.');
            abort_if($version->status !== 'submitted', 409, 'Only submitted budget versions can be rejected.');

            $version->status = 'rejected';
            $version->rejection_reason = trim($validated['reason']);
            $version->rejected_at = now();
            $version->rejected_by = auth()->id();
            $version->version = (int) $version->version + 1;
            $version->save();

            $this->finance->recordHistory($this->c->workspace->id, $project->id, 'budget_version', $version->id, 'submitted', 'rejected', 'rejected', $validated['reason']);
            SecurityAudit::record($this->c->workspace, 'budget.rejected', $version->id, [], [], ['entity_title' => $version->title, 'reason' => $validated['reason']]);

            return $version;
        });

        return response()->json(['data' => $version]);
    }

    private function recalculateVersionTotal(BudgetVersion $version): void
    {
        $lines = BudgetLineItem::forWorkspace($version->workspace_id)
            ->where('budget_version_id', $version->id)
            ->get(['estimated_amount']);
        $total = '0.00';
        foreach ($lines as $l) {
            $total = MoneyService::add($total, $l->estimated_amount);
        }
        $version->total_amount = $total;
        $version->version = (int) $version->version + 1;
        $version->save();
    }
}
