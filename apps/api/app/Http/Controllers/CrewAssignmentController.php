<?php

namespace App\Http\Controllers;

use App\Enums\AssignmentStatus;
use App\Enums\RateUnit;
use App\Http\Controllers\Concerns\ResolvesProject;
use App\Http\Resources\Crew\CrewAssignmentResource;
use App\Models\CrewAssignment;
use App\Models\CrewProfile;
use App\Services\Crew\CrewService;
use App\Services\OutboxService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CrewAssignmentController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c) {}

    public function index(Request $r, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'crew.view']);

        $validated = $r->validate([
            'department_id' => ['nullable', 'uuid'],
            'status' => ['nullable', 'string', Rule::enum(AssignmentStatus::class)],
            'position_id' => ['nullable', 'uuid'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = CrewAssignment::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->with(['crewProfile.primaryDepartment', 'crewProfile.primaryPosition', 'department', 'position'])
            ->orderByDesc('is_department_head')
            ->orderBy('created_at');

        if (! empty($validated['department_id'])) {
            $query->where('department_id', $validated['department_id']);
        }
        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }
        if (! empty($validated['position_id'])) {
            $query->where('crew_position_id', $validated['position_id']);
        }
        if (! empty($validated['search'])) {
            $term = '%'.addcslashes(trim($validated['search']), '%_\\').'%';
            $query->whereHas('crewProfile', fn ($q) => $q->where('display_name', 'ilike', $term)->orWhere('professional_name', 'ilike', $term));
        }

        return CrewAssignmentResource::collection($query->paginate((int) ($validated['per_page'] ?? 50)));
    }

    public function show(string $workspace, string $projectId, string $assignmentId)
    {
        abort_unless(Str::isUuid($assignmentId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'crew.view']);

        $assignment = CrewAssignment::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->with(['crewProfile.primaryDepartment', 'crewProfile.primaryPosition', 'department', 'position', 'project:id,title,project_code'])
            ->findOrFail($assignmentId);

        return new CrewAssignmentResource($assignment);
    }

    public function store(Request $r, CrewService $service, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'crew.manage']);

        $data = $r->validate([
            'crew_profile_id' => ['required', 'uuid'],
            'department_id' => ['required', 'uuid'],
            'crew_position_id' => ['required', 'uuid'],
            'status' => ['nullable', 'string', Rule::enum(AssignmentStatus::class)],
            'is_department_head' => ['nullable', 'boolean'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'responsibilities' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'negotiated_rate' => ['nullable', 'numeric', 'min:0'],
            'rate_currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'rate_unit' => ['nullable', 'string', Rule::enum(RateUnit::class)],
            'override_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $canManageRates = in_array('crew.rates.manage', $this->c->permissions($this->c->member), true);
        $idempotencyKey = $r->header('Idempotency-Key');
        if ($idempotencyKey !== null) {
            $idempotencyKey = trim($idempotencyKey);
            abort_if(strlen($idempotencyKey) > 128, 422, 'Idempotency-Key exceeds 128 characters.');
        }

        try {
            $result = $service->createAssignment($this->c->workspace, $project, $r->user(), $data, $canManageRates, $idempotencyKey ?: null);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'A conflicting department head or idempotency key already exists.');
        }

        return (new CrewAssignmentResource($result['assignment']))
            ->additional(['conflicts' => $result['conflicts']])
            ->response()
            ->setStatusCode($result['created'] ? 201 : 200);
    }

    public function update(Request $r, CrewService $service, string $workspace, string $projectId, string $assignmentId)
    {
        abort_unless(Str::isUuid($assignmentId), 404);
        $data = $r->validate([
            'department_id' => ['sometimes', 'required', 'uuid'],
            'crew_position_id' => ['sometimes', 'required', 'uuid'],
            'is_department_head' => ['sometimes', 'boolean'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'actual_start_date' => ['nullable', 'date'],
            'actual_end_date' => ['nullable', 'date'],
            'responsibilities' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'negotiated_rate' => ['nullable', 'numeric', 'min:0'],
            'rate_currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'rate_unit' => ['nullable', 'string', Rule::enum(RateUnit::class)],
        ]);

        $assignment = DB::transaction(function () use ($service, $projectId, $assignmentId, $data) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'crew.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify crew assignments.');

            $assignment = CrewAssignment::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->lockForUpdate()
                ->findOrFail($assignmentId);

            $deptId = $data['department_id'] ?? $assignment->department_id;
            $posId = $data['crew_position_id'] ?? $assignment->crew_position_id;
            $service->validateDepartmentAndPosition($this->c->workspace, $deptId, $posId, false);

            $startDate = array_key_exists('start_date', $data) ? $data['start_date'] : $assignment->start_date?->toDateString();
            $endDate = array_key_exists('end_date', $data) ? $data['end_date'] : $assignment->end_date?->toDateString();
            if ($startDate && $endDate && $endDate < $startDate) {
                abort(422, 'End date must be on or after start date.');
            }

            $canManageRates = in_array('crew.rates.manage', $this->c->permissions($this->c->member), true);
            if (! $canManageRates) {
                unset($data['negotiated_rate'], $data['rate_currency'], $data['rate_unit']);
            }

            $wasDeptHead = $assignment->is_department_head;
            $wantsDeptHead = array_key_exists('is_department_head', $data) ? (bool) $data['is_department_head'] : $wasDeptHead;

            if ($wantsDeptHead && $assignment->status->isActive()) {
                $service->demoteExistingDepartmentHead($this->c->workspace, $project, $deptId, $assignment->id);
            }

            $assignment->fill($data);
            $assignment->save();

            SecurityAudit::record(
                $this->c->workspace,
                'assignment.updated',
                $project->id,
                [],
                ['status' => $assignment->status->value],
                ['entity_title' => $assignment->crewProfile?->display_name ?? $project->title],
            );

            if ($wantsDeptHead && ! $wasDeptHead) {
                SecurityAudit::record(
                    $this->c->workspace,
                    'department.leadership_changed',
                    $project->id,
                    [],
                    ['title' => $assignment->crewProfile?->display_name ?? $project->title],
                    ['entity_title' => $assignment->crewProfile?->display_name ?? $project->title],
                );
                OutboxService::record(
                    $this->c->workspace,
                    'department.leadership_changed',
                    $project->id,
                    ['project_id' => $project->id, 'department_id' => $deptId, 'assignment_id' => $assignment->id],
                    $project->id,
                );
            }

            OutboxService::record(
                $this->c->workspace,
                'crew.assignment_updated',
                $assignment->id,
                ['project_id' => $project->id, 'assignment_id' => $assignment->id],
                $project->id,
            );

            return $assignment->fresh(['crewProfile', 'department', 'position']);
        });

        return new CrewAssignmentResource($assignment);
    }

    public function transition(Request $r, CrewService $service, string $workspace, string $projectId, string $assignmentId)
    {
        abort_unless(Str::isUuid($assignmentId), 404);
        $data = $r->validate([
            'status' => ['required', 'string', Rule::enum(AssignmentStatus::class)],
            'reason' => ['nullable', 'string', 'max:500'],
            'override_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $assignment = DB::transaction(function () use ($service, $projectId, $assignmentId, $data, $r) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'crew.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot transition crew assignments.');

            $assignment = CrewAssignment::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->lockForUpdate()
                ->findOrFail($assignmentId);

            $crew = CrewProfile::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($assignment->crew_profile_id);
            $prevStatus = $assignment->status;
            $nextStatus = AssignmentStatus::from($data['status']);

            if ($nextStatus === $prevStatus) {
                abort(422, 'Assignment is already in the requested status.');
            }
            if (! $prevStatus->canTransitionTo($nextStatus)) {
                abort(409, "Invalid assignment transition from {$prevStatus->value} to {$nextStatus->value}.");
            }

            if (in_array($nextStatus, [AssignmentStatus::CONFIRMED, AssignmentStatus::IN_PROGRESS], true)) {
                $conflict = $service->detectConflicts(
                    $this->c->workspace,
                    $crew,
                    $assignment->start_date?->toDateString(),
                    $assignment->end_date?->toDateString(),
                    $assignment->id,
                    $r->user(),
                );
                if ($conflict['has_blocking']) {
                    $override = isset($data['override_reason']) ? trim($data['override_reason']) : '';
                    if ($override === '') {
                        abort(409, 'Scheduling or availability conflict detected. Provide override_reason to confirm.');
                    }
                    SecurityAudit::record(
                        $this->c->workspace,
                        'availability.conflict_overridden',
                        $project->id,
                        [],
                        ['status' => $nextStatus->value],
                        ['reason' => $override, 'entity_title' => $crew->display_name],
                    );
                }
            }

            $updates = ['status' => $nextStatus];
            if ($nextStatus === AssignmentStatus::CANCELLED) {
                $updates['cancelled_at'] = now();
                $updates['cancelled_by'] = $r->user()->id;
                $updates['cancellation_reason'] = $data['reason'] ?? null;
                $updates['is_department_head'] = false;
            } elseif ($prevStatus === AssignmentStatus::CANCELLED) {
                $updates['cancelled_at'] = null;
                $updates['cancelled_by'] = null;
                $updates['cancellation_reason'] = null;
            }

            $assignment->forceFill($updates)->save();

            SecurityAudit::record(
                $this->c->workspace,
                $nextStatus === AssignmentStatus::CANCELLED ? 'assignment.cancelled' : 'assignment.status_changed',
                $project->id,
                ['status' => $prevStatus->value],
                ['status' => $nextStatus->value],
                array_filter(['reason' => $data['reason'] ?? null, 'entity_title' => $crew->display_name]),
            );

            OutboxService::record(
                $this->c->workspace,
                $nextStatus === AssignmentStatus::CANCELLED ? 'crew.assignment_cancelled' : 'crew.assignment_status_changed',
                $assignment->id,
                [
                    'project_id' => $project->id,
                    'assignment_id' => $assignment->id,
                    'from_status' => $prevStatus->value,
                    'to_status' => $nextStatus->value,
                ],
                $project->id,
            );

            return $assignment->fresh(['crewProfile', 'department', 'position']);
        });

        return new CrewAssignmentResource($assignment);
    }

    public function cancel(Request $r, CrewService $service, string $workspace, string $projectId, string $assignmentId)
    {
        $r->merge(['status' => AssignmentStatus::CANCELLED->value]);

        return $this->transition($r, $service, $workspace, $projectId, $assignmentId);
    }
}
