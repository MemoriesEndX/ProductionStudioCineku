<?php

namespace App\Http\Controllers;

use App\Enums\AvailabilityStatus;
use App\Http\Resources\Crew\CrewAvailabilityResource;
use App\Models\CrewAvailability;
use App\Models\CrewProfile;
use App\Models\Project;
use App\Services\Crew\CrewService;
use App\Services\OutboxService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CrewAvailabilityController
{
    public function __construct(private TenantContext $c) {}

    public function index(Request $r, string $workspace, string $crewId)
    {
        abort_unless(Str::isUuid($crewId), 404);
        Gate::authorize('perform', [$this->c->workspace, 'crew.view']);

        $crew = CrewProfile::forWorkspace($this->c->workspace->id)->findOrFail($crewId);
        $validated = $r->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'status' => ['nullable', 'string', Rule::enum(AvailabilityStatus::class)],
        ]);

        $query = CrewAvailability::forWorkspace($this->c->workspace->id)
            ->where('crew_profile_id', $crew->id)
            ->orderBy('start_date');

        if (! empty($validated['from'])) {
            $query->whereDate('end_date', '>=', $validated['from']);
        }
        if (! empty($validated['to'])) {
            $query->whereDate('start_date', '<=', $validated['to']);
        }
        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        return CrewAvailabilityResource::collection($query->paginate(50));
    }

    public function store(Request $r, string $workspace, string $crewId)
    {
        abort_unless(Str::isUuid($crewId), 404);
        $data = $r->validate([
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'status' => ['required', 'string', Rule::enum(AvailabilityStatus::class)],
            'reason' => ['nullable', 'string', 'max:500'],
            'project_id' => ['nullable', 'uuid'],
        ]);

        $record = DB::transaction(function () use ($crewId, $data, $r) {
            Gate::authorize('perform', [$this->c->workspace, 'crew.manage']);
            $crew = CrewProfile::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($crewId);

            if (! empty($data['project_id'])) {
                abort_unless(Project::forWorkspace($this->c->workspace->id)->where('id', $data['project_id'])->exists(), 422, 'Project does not belong to this workspace.');
            }

            $record = new CrewAvailability;
            $record->forceFill([
                'workspace_id' => $this->c->workspace->id,
                'crew_profile_id' => $crew->id,
                'project_id' => $data['project_id'] ?? null,
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'status' => $data['status'],
                'reason' => $data['reason'] ?? null,
                'created_by' => $r->user()->id,
            ])->save();

            SecurityAudit::record(
                $this->c->workspace,
                'availability.created',
                $crew->id,
                [],
                ['status' => $data['status']],
                ['entity_title' => $crew->display_name],
            );
            OutboxService::record(
                $this->c->workspace,
                'crew.availability_changed',
                $crew->id,
                ['crew_profile_id' => $crew->id, 'status' => $data['status']],
            );

            return $record;
        });

        return (new CrewAvailabilityResource($record))->response()->setStatusCode(201);
    }

    public function update(Request $r, string $workspace, string $crewId, string $availabilityId)
    {
        abort_unless(Str::isUuid($crewId) && Str::isUuid($availabilityId), 404);
        $data = $r->validate([
            'start_date' => ['sometimes', 'required', 'date'],
            'end_date' => ['sometimes', 'required', 'date'],
            'status' => ['sometimes', 'required', 'string', Rule::enum(AvailabilityStatus::class)],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $record = DB::transaction(function () use ($crewId, $availabilityId, $data) {
            Gate::authorize('perform', [$this->c->workspace, 'crew.manage']);
            $crew = CrewProfile::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($crewId);
            $record = CrewAvailability::forWorkspace($this->c->workspace->id)
                ->where('crew_profile_id', $crew->id)
                ->lockForUpdate()
                ->findOrFail($availabilityId);

            $startDate = $data['start_date'] ?? $record->start_date->toDateString();
            $endDate = $data['end_date'] ?? $record->end_date->toDateString();
            abort_if($endDate < $startDate, 422, 'End date must be on or after start date.');

            $record->fill($data)->save();

            SecurityAudit::record(
                $this->c->workspace,
                'availability.updated',
                $crew->id,
                [],
                ['status' => $record->status->value],
                ['entity_title' => $crew->display_name],
            );
            OutboxService::record(
                $this->c->workspace,
                'crew.availability_changed',
                $crew->id,
                ['crew_profile_id' => $crew->id, 'status' => $record->status->value],
            );

            return $record;
        });

        return new CrewAvailabilityResource($record);
    }

    public function destroy(string $workspace, string $crewId, string $availabilityId)
    {
        abort_unless(Str::isUuid($crewId) && Str::isUuid($availabilityId), 404);

        DB::transaction(function () use ($crewId, $availabilityId) {
            Gate::authorize('perform', [$this->c->workspace, 'crew.manage']);
            $crew = CrewProfile::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($crewId);
            $record = CrewAvailability::forWorkspace($this->c->workspace->id)
                ->where('crew_profile_id', $crew->id)
                ->lockForUpdate()
                ->findOrFail($availabilityId);

            $record->delete();

            SecurityAudit::record(
                $this->c->workspace,
                'availability.deleted',
                $crew->id,
                [],
                [],
                ['entity_title' => $crew->display_name],
            );
        });

        return response()->noContent();
    }

    public function conflicts(Request $r, CrewService $service, string $workspace, string $crewId)
    {
        abort_unless(Str::isUuid($crewId), 404);
        Gate::authorize('perform', [$this->c->workspace, 'crew.view']);

        $validated = $r->validate([
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'ignore_assignment_id' => ['nullable', 'uuid'],
        ]);

        $crew = CrewProfile::forWorkspace($this->c->workspace->id)->findOrFail($crewId);
        $result = $service->detectConflicts(
            $this->c->workspace,
            $crew,
            $validated['start_date'],
            $validated['end_date'],
            $validated['ignore_assignment_id'] ?? null,
            $r->user(),
        );

        return ['data' => $result];
    }
}
