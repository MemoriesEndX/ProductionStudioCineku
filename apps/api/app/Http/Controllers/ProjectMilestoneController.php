<?php

namespace App\Http\Controllers;

use App\Enums\MilestoneStatus;
use App\Http\Controllers\Concerns\ResolvesProject;
use App\Http\Requests\Projects\StoreProjectMilestoneRequest;
use App\Http\Requests\Projects\UpdateProjectMilestoneRequest;
use App\Http\Resources\Projects\ProjectMilestoneResource;
use App\Models\ProjectMilestone;
use App\Services\OutboxService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProjectMilestoneController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c) {}

    private function validateRelations($project, array $data): void
    {
        if (! empty($data['production_phase_id'])) {
            abort_unless(
                $project->phases()->where('id', $data['production_phase_id'])->exists(),
                422,
                'Selected production phase does not belong to this project.',
            );
        }
        if (! empty($data['assigned_project_member_id'])) {
            abort_unless(
                $project->members()->where('id', $data['assigned_project_member_id'])->exists(),
                422,
                'Selected member is not assigned to this project.',
            );
        }
    }

    public function index(Request $r, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);

        $validated = $r->validate([
            'phase_id' => ['nullable', 'uuid'],
            'status' => ['nullable', 'string', Rule::enum(MilestoneStatus::class)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = $project->milestones()
            ->with(['phase:id,code,name', 'assignee.member.user:id,name', 'completedBy:id,name']);

        if (! empty($validated['phase_id'])) {
            $query->where('production_phase_id', $validated['phase_id']);
        }
        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        return ProjectMilestoneResource::collection($query->paginate((int) ($validated['per_page'] ?? 25)));
    }

    public function store(StoreProjectMilestoneRequest $r, string $workspace, string $projectId)
    {
        $data = $r->validated();

        $milestone = DB::transaction(function () use ($projectId, $data) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('update', $project);

            $this->validateRelations($project, $data);

            $maxOrder = (int) $project->milestones()->max('sort_order');
            $milestone = new ProjectMilestone;
            $milestone->forceFill([
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'production_phase_id' => $data['production_phase_id'] ?? null,
                'assigned_project_member_id' => $data['assigned_project_member_id'] ?? null,
                'title' => trim($data['title']),
                'description' => $data['description'] ?? null,
                'due_date' => $data['due_date'],
                'status' => MilestoneStatus::PENDING,
                'sort_order' => $maxOrder + 1,
            ])->save();

            SecurityAudit::record(
                $this->c->workspace,
                'milestone.created',
                $project->id,
                [],
                ['status' => MilestoneStatus::PENDING->value, 'title' => $milestone->title],
                ['entity_title' => $milestone->title],
            );

            return $milestone;
        });

        return (new ProjectMilestoneResource($milestone->load(['phase:id,code,name', 'assignee.member.user:id,name', 'completedBy:id,name'])))
            ->response()
            ->setStatusCode(201);
    }

    public function show(string $workspace, string $projectId, string $milestoneId)
    {
        abort_unless(Str::isUuid($milestoneId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);

        $milestone = $project->milestones()
            ->with(['phase:id,code,name', 'assignee.member.user:id,name', 'completedBy:id,name'])
            ->findOrFail($milestoneId);

        return new ProjectMilestoneResource($milestone);
    }

    public function update(UpdateProjectMilestoneRequest $r, string $workspace, string $projectId, string $milestoneId)
    {
        abort_unless(Str::isUuid($milestoneId), 404);
        $data = $r->validated();

        $milestone = DB::transaction(function () use ($projectId, $milestoneId, $data, $r) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('update', $project);

            $this->validateRelations($project, $data);

            $milestone = $project->milestones()->lockForUpdate()->findOrFail($milestoneId);
            $prevStatus = $milestone->status;
            $nextStatus = isset($data['status']) ? MilestoneStatus::from($data['status']) : $prevStatus;

            $milestone->fill(collect($data)->except('status')->all());

            $eventName = 'milestone.updated';
            if ($nextStatus !== $prevStatus) {
                $milestone->status = $nextStatus;
                if ($nextStatus === MilestoneStatus::COMPLETED) {
                    $milestone->completed_at = now();
                    $milestone->completed_by = $r->user()->id;
                    $eventName = 'milestone.completed';
                } elseif ($prevStatus === MilestoneStatus::COMPLETED) {
                    $milestone->completed_at = null;
                    $milestone->completed_by = null;
                    $eventName = 'milestone.reopened';
                }
            }

            $milestone->save();

            SecurityAudit::record(
                $this->c->workspace,
                $eventName,
                $project->id,
                ['status' => $prevStatus->value],
                ['status' => $milestone->status->value],
                ['entity_title' => $milestone->title],
            );

            if ($eventName === 'milestone.completed') {
                OutboxService::record(
                    $this->c->workspace,
                    'project.milestone_completed',
                    $milestone->id,
                    [
                        'project_id' => $project->id,
                        'milestone_id' => $milestone->id,
                        'title' => $milestone->title,
                        'completed_by' => $r->user()->id,
                    ],
                    $project->id,
                );
            }

            return $milestone;
        });

        return new ProjectMilestoneResource($milestone->load(['phase:id,code,name', 'assignee.member.user:id,name', 'completedBy:id,name']));
    }

    public function destroy(string $workspace, string $projectId, string $milestoneId)
    {
        abort_unless(Str::isUuid($milestoneId), 404);

        DB::transaction(function () use ($projectId, $milestoneId) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('update', $project);

            $milestone = $project->milestones()->lockForUpdate()->findOrFail($milestoneId);
            $title = $milestone->title;
            $prevStatus = $milestone->status->value;

            $milestone->delete();

            SecurityAudit::record(
                $this->c->workspace,
                'milestone.deleted',
                $project->id,
                ['status' => $prevStatus],
                [],
                ['entity_title' => $title],
            );
        });

        return response()->noContent();
    }
}
