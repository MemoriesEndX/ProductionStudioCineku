<?php

namespace App\Http\Controllers;

use App\Enums\PhaseStatus;
use App\Http\Controllers\Concerns\ResolvesProject;
use App\Http\Requests\Projects\StoreProductionPhaseRequest;
use App\Http\Requests\Projects\UpdateProductionPhaseRequest;
use App\Http\Resources\Projects\ProductionPhaseResource;
use App\Models\ProductionPhase;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ProductionPhaseController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c) {}

    public function index(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);

        return ProductionPhaseResource::collection($project->phases()->get());
    }

    public function store(StoreProductionPhaseRequest $r, string $workspace, string $projectId)
    {
        $data = $r->validated();

        $phase = DB::transaction(function () use ($projectId, $data) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('update', $project);

            $maxOrder = (int) $project->phases()->max('sort_order');
            $phase = new ProductionPhase;
            $phase->forceFill([
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'code' => 'custom-'.Str::uuid7()->toString(),
                'name' => trim($data['name']),
                'phase_type' => 'custom',
                'status' => $data['status'] ?? PhaseStatus::PENDING->value,
                'start_date' => $data['start_date'] ?? null,
                'end_date' => $data['end_date'] ?? null,
                'actual_start_date' => $data['actual_start_date'] ?? null,
                'actual_end_date' => $data['actual_end_date'] ?? null,
                'notes' => $data['notes'] ?? null,
                'sort_order' => $maxOrder + 1,
            ])->save();

            SecurityAudit::record(
                $this->c->workspace,
                'phase.created',
                $project->id,
                [],
                ['status' => $phase->status->value, 'title' => $phase->name],
                ['entity_title' => $phase->name],
            );

            return $phase;
        });

        return (new ProductionPhaseResource($phase))->response()->setStatusCode(201);
    }

    public function update(UpdateProductionPhaseRequest $r, string $workspace, string $projectId, string $phaseId)
    {
        abort_unless(Str::isUuid($phaseId), 404);
        $data = $r->validated();

        $phase = DB::transaction(function () use ($projectId, $phaseId, $data) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('update', $project);

            $phase = $project->phases()->lockForUpdate()->findOrFail($phaseId);

            $startDate = array_key_exists('start_date', $data) ? $data['start_date'] : $phase->start_date?->toDateString();
            $endDate = array_key_exists('end_date', $data) ? $data['end_date'] : $phase->end_date?->toDateString();
            if ($startDate && $endDate && $endDate < $startDate) {
                abort(422, 'Phase end date must be on or after start date.');
            }

            $actualStart = array_key_exists('actual_start_date', $data) ? $data['actual_start_date'] : $phase->actual_start_date?->toDateString();
            $actualEnd = array_key_exists('actual_end_date', $data) ? $data['actual_end_date'] : $phase->actual_end_date?->toDateString();
            if ($actualStart && $actualEnd && $actualEnd < $actualStart) {
                abort(422, 'Phase actual end date must be on or after actual start date.');
            }

            $prevStatus = $phase->status->value;
            $phase->fill($data);
            $phase->save();

            SecurityAudit::record(
                $this->c->workspace,
                'phase.updated',
                $project->id,
                ['status' => $prevStatus],
                ['status' => $phase->status->value],
                ['entity_title' => $phase->name ?? $phase->code],
            );

            return $phase->fresh();
        });

        return new ProductionPhaseResource($phase);
    }

    public function reorder(Request $r, string $workspace, string $projectId)
    {
        $data = $r->validate([
            'phase_ids' => ['required', 'array', 'min:1'],
            'phase_ids.*' => ['required', 'uuid', 'distinct'],
        ]);

        $phases = DB::transaction(function () use ($projectId, $data) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('update', $project);

            $locked = $project->phases()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $submitted = $data['phase_ids'];

            if (count($submitted) !== $locked->count()) {
                abort(422, 'Phase reorder payload must include every phase of this project.');
            }
            foreach ($submitted as $id) {
                if (! $locked->has($id)) {
                    abort(422, 'One or more phase IDs do not belong to this project.');
                }
            }

            foreach ($submitted as $order => $id) {
                $phase = $locked->get($id);
                if ($phase->sort_order !== $order) {
                    $phase->forceFill(['sort_order' => $order])->save();
                }
            }

            SecurityAudit::record(
                $this->c->workspace,
                'phase.reordered',
                $project->id,
                [],
                [],
                ['count' => count($submitted), 'entity_title' => $project->title],
            );

            return $project->phases()->get();
        });

        return ProductionPhaseResource::collection($phases);
    }

    public function destroy(string $workspace, string $projectId, string $phaseId)
    {
        abort_unless(Str::isUuid($phaseId), 404);

        DB::transaction(function () use ($projectId, $phaseId) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('update', $project);

            $phase = $project->phases()->lockForUpdate()->findOrFail($phaseId);
            abort_if($phase->phase_type !== 'custom', 409, 'Standard production phases cannot be deleted.');
            abort_if($phase->milestones()->exists(), 409, 'Cannot delete a phase that still has milestones.');

            $name = $phase->name ?? $phase->code;
            $phase->delete();

            SecurityAudit::record(
                $this->c->workspace,
                'phase.deleted',
                $project->id,
                [],
                [],
                ['entity_title' => $name],
            );
        });

        return response()->noContent();
    }
}
