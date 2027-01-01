<?php

namespace App\Http\Controllers;

use App\Enums\ContractStatus;
use App\Enums\RateUnit;
use App\Http\Controllers\Concerns\ResolvesProject;
use App\Http\Resources\Crew\CrewContractResource;
use App\Http\Resources\Crew\CrewRateResource;
use App\Models\CrewAssignment;
use App\Models\CrewContract;
use App\Models\CrewPosition;
use App\Models\CrewProfile;
use App\Models\CrewRate;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CrewRateContractController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c) {}

    public function rates(string $workspace, string $crewId)
    {
        abort_unless(Str::isUuid($crewId), 404);
        Gate::authorize('perform', [$this->c->workspace, 'crew.rates.view']);

        $crew = CrewProfile::forWorkspace($this->c->workspace->id)->findOrFail($crewId);
        $rates = CrewRate::forWorkspace($this->c->workspace->id)
            ->where('crew_profile_id', $crew->id)
            ->with('position:id,name')
            ->orderByDesc('effective_from')
            ->get();

        return CrewRateResource::collection($rates);
    }

    public function storeRate(Request $r, string $workspace, string $crewId)
    {
        abort_unless(Str::isUuid($crewId), 404);
        $data = $r->validate([
            'crew_position_id' => ['nullable', 'uuid'],
            'amount' => ['required', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'rate_unit' => ['required', 'string', Rule::enum(RateUnit::class)],
            'effective_from' => ['required', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $rate = DB::transaction(function () use ($crewId, $data, $r) {
            Gate::authorize('perform', [$this->c->workspace, 'crew.rates.manage']);
            $crew = CrewProfile::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($crewId);

            if (! empty($data['crew_position_id'])) {
                abort_unless(CrewPosition::forWorkspace($this->c->workspace->id)->where('id', $data['crew_position_id'])->exists(), 422, 'Position does not belong to this workspace.');
            }

            $rate = new CrewRate;
            $rate->forceFill([
                'workspace_id' => $this->c->workspace->id,
                'crew_profile_id' => $crew->id,
                'crew_position_id' => $data['crew_position_id'] ?? null,
                'amount' => $data['amount'],
                'currency' => $data['currency'] ?? $this->c->workspace->default_currency,
                'rate_unit' => $data['rate_unit'],
                'effective_from' => $data['effective_from'],
                'effective_until' => $data['effective_until'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $r->user()->id,
            ])->save();

            // Audit never stores raw monetary amount in general activity feed.
            SecurityAudit::record(
                $this->c->workspace,
                'rate.created',
                $crew->id,
                [],
                [],
                ['entity_title' => $crew->display_name],
            );

            return $rate->load('position:id,name');
        });

        return (new CrewRateResource($rate))->response()->setStatusCode(201);
    }

    public function updateRate(Request $r, string $workspace, string $crewId, string $rateId)
    {
        abort_unless(Str::isUuid($crewId) && Str::isUuid($rateId), 404);
        $data = $r->validate([
            'amount' => ['sometimes', 'required', 'numeric', 'min:0'],
            'currency' => ['sometimes', 'required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'rate_unit' => ['sometimes', 'required', 'string', Rule::enum(RateUnit::class)],
            'effective_from' => ['sometimes', 'required', 'date'],
            'effective_until' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'archive' => ['sometimes', 'boolean'],
        ]);

        $rate = DB::transaction(function () use ($crewId, $rateId, $data) {
            Gate::authorize('perform', [$this->c->workspace, 'crew.rates.manage']);
            $crew = CrewProfile::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($crewId);
            $rate = CrewRate::forWorkspace($this->c->workspace->id)
                ->where('crew_profile_id', $crew->id)
                ->lockForUpdate()
                ->findOrFail($rateId);

            $effectiveFrom = $data['effective_from'] ?? $rate->effective_from->toDateString();
            $effectiveUntil = array_key_exists('effective_until', $data) ? $data['effective_until'] : $rate->effective_until?->toDateString();
            abort_if($effectiveUntil !== null && $effectiveUntil < $effectiveFrom, 422, 'Effective until must be on or after effective from.');

            $isArchiving = ! empty($data['archive']);
            unset($data['archive']);
            $rate->fill($data);
            if ($isArchiving && $rate->archived_at === null) {
                $rate->archived_at = now();
            }
            $rate->save();

            SecurityAudit::record(
                $this->c->workspace,
                $isArchiving ? 'rate.archived' : 'rate.updated',
                $crew->id,
                [],
                [],
                ['entity_title' => $crew->display_name],
            );

            return $rate->fresh('position:id,name');
        });

        return new CrewRateResource($rate);
    }

    public function contracts(string $workspace, string $projectId, string $assignmentId)
    {
        abort_unless(Str::isUuid($assignmentId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'crew.contracts.view']);

        $assignment = CrewAssignment::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->findOrFail($assignmentId);

        $contracts = CrewContract::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->where('crew_assignment_id', $assignment->id)
            ->orderByDesc('created_at')
            ->get();

        return CrewContractResource::collection($contracts);
    }

    public function storeContract(Request $r, string $workspace, string $projectId, string $assignmentId)
    {
        abort_unless(Str::isUuid($assignmentId), 404);
        $data = $r->validate([
            'reference_number' => ['required', 'string', 'min:1', 'max:80'],
            'title' => ['required', 'string', 'min:1', 'max:160'],
            'status' => ['nullable', 'string', Rule::enum(ContractStatus::class)],
            'effective_date' => ['nullable', 'date'],
            'expiration_date' => ['nullable', 'date', 'after_or_equal:effective_date'],
            'signed_date' => ['nullable', 'date'],
            'agreed_amount' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'rate_unit' => ['nullable', 'string', Rule::enum(RateUnit::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $contract = DB::transaction(function () use ($projectId, $assignmentId, $data, $r) {
                $project = $this->resolveProject($this->c, $projectId, true);
                Gate::authorize('view', $project);
                Gate::authorize('perform', [$this->c->workspace, 'crew.contracts.manage']);
                abort_if($project->archived_at !== null, 409, 'Cannot add contracts to an archived project.');

                $assignment = CrewAssignment::forWorkspace($this->c->workspace->id)
                    ->where('project_id', $project->id)
                    ->lockForUpdate()
                    ->findOrFail($assignmentId);

                $canManageRates = in_array('crew.rates.manage', $this->c->permissions($this->c->member), true);

                $contract = new CrewContract;
                $contract->forceFill([
                    'workspace_id' => $this->c->workspace->id,
                    'project_id' => $project->id,
                    'crew_assignment_id' => $assignment->id,
                    'reference_number' => trim($data['reference_number']),
                    'title' => trim($data['title']),
                    'status' => $data['status'] ?? ContractStatus::DRAFT->value,
                    'effective_date' => $data['effective_date'] ?? null,
                    'expiration_date' => $data['expiration_date'] ?? null,
                    'signed_date' => $data['signed_date'] ?? null,
                    'agreed_amount' => $canManageRates ? ($data['agreed_amount'] ?? null) : null,
                    'currency' => $canManageRates ? ($data['currency'] ?? (isset($data['agreed_amount']) ? $this->c->workspace->default_currency : null)) : null,
                    'rate_unit' => $canManageRates ? ($data['rate_unit'] ?? null) : null,
                    'notes' => $data['notes'] ?? null,
                    'created_by' => $r->user()->id,
                ])->save();

                SecurityAudit::record(
                    $this->c->workspace,
                    'contract.created',
                    $project->id,
                    [],
                    ['status' => $contract->status->value],
                    ['entity_title' => $contract->reference_number],
                );

                return $contract;
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'A contract with this reference number already exists in the workspace.');
        }

        return (new CrewContractResource($contract))->response()->setStatusCode(201);
    }

    public function updateContract(Request $r, string $workspace, string $projectId, string $assignmentId, string $contractId)
    {
        abort_unless(Str::isUuid($assignmentId) && Str::isUuid($contractId), 404);
        $data = $r->validate([
            'title' => ['sometimes', 'required', 'string', 'min:1', 'max:160'],
            'status' => ['sometimes', 'required', 'string', Rule::enum(ContractStatus::class)],
            'effective_date' => ['nullable', 'date'],
            'expiration_date' => ['nullable', 'date'],
            'signed_date' => ['nullable', 'date'],
            'agreed_amount' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'rate_unit' => ['nullable', 'string', Rule::enum(RateUnit::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $contract = DB::transaction(function () use ($projectId, $assignmentId, $contractId, $data) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'crew.contracts.manage']);
            abort_if($project->archived_at !== null, 409, 'Cannot modify contracts on an archived project.');

            $contract = CrewContract::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->where('crew_assignment_id', $assignmentId)
                ->lockForUpdate()
                ->findOrFail($contractId);

            $effective = array_key_exists('effective_date', $data) ? $data['effective_date'] : $contract->effective_date?->toDateString();
            $expiration = array_key_exists('expiration_date', $data) ? $data['expiration_date'] : $contract->expiration_date?->toDateString();
            abort_if($effective && $expiration && $expiration < $effective, 422, 'Expiration date must be on or after effective date.');

            $canManageRates = in_array('crew.rates.manage', $this->c->permissions($this->c->member), true);
            if (! $canManageRates) {
                unset($data['agreed_amount'], $data['currency'], $data['rate_unit']);
            }

            $prevStatus = $contract->status->value;
            $contract->fill($data)->save();

            SecurityAudit::record(
                $this->c->workspace,
                'contract.updated',
                $project->id,
                ['status' => $prevStatus],
                ['status' => $contract->status->value],
                ['entity_title' => $contract->reference_number],
            );

            return $contract->fresh();
        });

        return new CrewContractResource($contract);
    }
}
