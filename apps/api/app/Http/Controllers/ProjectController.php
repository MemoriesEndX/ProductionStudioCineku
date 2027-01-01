<?php

namespace App\Http\Controllers;

use App\Enums\PhaseCode;
use App\Enums\ProjectStatus;
use App\Enums\ProjectType;
use App\Enums\ProjectVisibility;
use App\Http\Controllers\Concerns\ResolvesProject;
use App\Http\Requests\Projects\StoreProjectRequest;
use App\Http\Requests\Projects\TransitionProjectRequest;
use App\Http\Requests\Projects\UpdateProjectRequest;
use App\Http\Resources\Projects\ProjectMilestoneResource;
use App\Http\Resources\Projects\ProjectResource;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Services\Projects\ProjectService;
use App\Services\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProjectController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c) {}

    private function applyVisibilityScope(Builder $query): Builder
    {
        $w = $this->c->workspace;
        if ($w->owner_id === auth()->id()) {
            return $query;
        }
        $memberId = $this->c->member->id;

        return $query->where(function (Builder $q) use ($memberId) {
            $q->where('visibility', ProjectVisibility::WORKSPACE->value)
                ->orWhereExists(function ($sub) use ($memberId) {
                    $sub->selectRaw('1')
                        ->from('project_members')
                        ->whereColumn('project_members.project_id', 'projects.id')
                        ->where('project_members.workspace_member_id', $memberId);
                });
        });
    }

    public function index(Request $r)
    {
        $w = $this->c->workspace;
        Gate::authorize('viewAny', [Project::class, $w]);

        $validated = $r->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'project_type' => ['nullable', 'string', Rule::enum(ProjectType::class)],
            'status' => ['nullable', 'string', Rule::enum(ProjectStatus::class)],
            'lifecycle_stage' => ['nullable', 'string', Rule::enum(PhaseCode::class)],
            'tag_id' => ['nullable', 'uuid'],
            'archived' => ['nullable', 'boolean'],
            'member_only' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'string', Rule::in(['title', 'created_at', 'updated_at', 'start_date', 'target_completion_date'])],
            'direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = Project::forWorkspace($w->id);
        $this->applyVisibilityScope($query);

        if (! empty($validated['archived'])) {
            $query->whereNotNull('archived_at');
        } else {
            $query->whereNull('archived_at');
        }

        if (! empty($validated['search'])) {
            $term = '%'.addcslashes(trim($validated['search']), '%_\\').'%';
            $query->where(function (Builder $q) use ($term) {
                $q->where('title', 'ilike', $term)
                    ->orWhere('project_code', 'ilike', $term)
                    ->orWhere('logline', 'ilike', $term);
            });
        }

        if (! empty($validated['project_type'])) {
            $query->where('project_type', $validated['project_type']);
        }
        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }
        if (! empty($validated['lifecycle_stage'])) {
            $query->where('lifecycle_stage', $validated['lifecycle_stage']);
        }
        if (! empty($validated['tag_id'])) {
            $tagId = $validated['tag_id'];
            $query->whereExists(function ($sub) use ($tagId) {
                $sub->selectRaw('1')
                    ->from('project_tag_assignments')
                    ->whereColumn('project_tag_assignments.project_id', 'projects.id')
                    ->where('project_tag_assignments.project_tag_id', $tagId);
            });
        }
        if (! empty($validated['member_only'])) {
            $memberId = $this->c->member->id;
            $query->whereExists(function ($sub) use ($memberId) {
                $sub->selectRaw('1')
                    ->from('project_members')
                    ->whereColumn('project_members.project_id', 'projects.id')
                    ->where('project_members.workspace_member_id', $memberId);
            });
        }

        $sort = $validated['sort'] ?? 'updated_at';
        $direction = $validated['direction'] ?? ($sort === 'title' ? 'asc' : 'desc');
        $perPage = (int) ($validated['per_page'] ?? 12);

        $projects = $query
            ->with(['tags', 'creator:id,name'])
            ->withCount([
                'members',
                'milestones',
                'milestones as completed_milestones_count' => fn (Builder $q) => $q->where('status', 'completed'),
            ])
            ->orderBy($sort, $direction)
            ->orderBy('id', 'asc')
            ->paginate($perPage);

        return ProjectResource::collection($projects);
    }

    public function summary()
    {
        $w = $this->c->workspace;
        Gate::authorize('viewAny', [Project::class, $w]);

        $baseQuery = Project::forWorkspace($w->id)->whereNull('archived_at');
        $this->applyVisibilityScope($baseQuery);

        $accessibleCount = (clone $baseQuery)->count();
        $activeCount = (clone $baseQuery)->where('status', ProjectStatus::ACTIVE->value)->count();

        $recentProjects = (clone $baseQuery)
            ->with(['tags', 'creator:id,name'])
            ->withCount([
                'members',
                'milestones',
                'milestones as completed_milestones_count' => fn (Builder $q) => $q->where('status', 'completed'),
            ])
            ->orderByDesc('updated_at')
            ->orderBy('id')
            ->limit(4)
            ->get();

        $upcomingMilestones = ProjectMilestone::forWorkspace($w->id)
            ->whereIn('project_id', (clone $baseQuery)->select('id'))
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->with(['phase:id,code,name'])
            ->orderBy('due_date')
            ->orderBy('id')
            ->limit(5)
            ->get();

        return [
            'data' => [
                'accessible_count' => $accessibleCount,
                'active_count' => $activeCount,
                'recent_projects' => ProjectResource::collection($recentProjects),
                'upcoming_milestones' => ProjectMilestoneResource::collection($upcomingMilestones),
            ],
        ];
    }

    public function store(StoreProjectRequest $r, ProjectService $service)
    {
        $w = $this->c->workspace;
        Gate::authorize('create', [Project::class, $w]);

        $idempotencyKey = $r->header('Idempotency-Key');
        if ($idempotencyKey !== null) {
            $idempotencyKey = trim($idempotencyKey);
            abort_if(strlen($idempotencyKey) > 128, 422, 'Idempotency-Key exceeds 128 characters.');
        }

        try {
            $result = $service->create($w, $r->user(), $r->validated(), $idempotencyKey ?: null);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'A project with this code or idempotency key already exists.');
        }

        $project = $result['project']->loadCount([
            'members',
            'milestones',
            'milestones as completed_milestones_count' => fn (Builder $q) => $q->where('status', 'completed'),
        ]);

        return (new ProjectResource($project))
            ->response()
            ->setStatusCode($result['created'] ? 201 : 200);
    }

    public function show(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);

        $project->load(['creator:id,name', 'settings', 'tags', 'phases'])
            ->loadCount([
                'members',
                'milestones',
                'milestones as completed_milestones_count' => fn (Builder $q) => $q->where('status', 'completed'),
            ]);

        return new ProjectResource($project);
    }

    public function update(UpdateProjectRequest $r, ProjectService $service, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('update', $project);

        $data = $r->validated();
        $startDate = array_key_exists('start_date', $data) ? $data['start_date'] : $project->start_date?->toDateString();
        $targetDate = array_key_exists('target_completion_date', $data) ? $data['target_completion_date'] : $project->target_completion_date?->toDateString();
        if ($startDate && $targetDate && $targetDate < $startDate) {
            abort(422, 'Target completion date must be on or after start date.');
        }

        $actualStart = array_key_exists('actual_start_date', $data) ? $data['actual_start_date'] : $project->actual_start_date?->toDateString();
        $actualEnd = array_key_exists('actual_completion_date', $data) ? $data['actual_completion_date'] : $project->actual_completion_date?->toDateString();
        if ($actualStart && $actualEnd && $actualEnd < $actualStart) {
            abort(422, 'Actual completion date must be on or after actual start date.');
        }

        $updated = $service->update($this->c->workspace, $project, $data);
        $updated->loadCount([
            'members',
            'milestones',
            'milestones as completed_milestones_count' => fn (Builder $q) => $q->where('status', 'completed'),
        ]);

        return new ProjectResource($updated);
    }

    public function transition(TransitionProjectRequest $r, ProjectService $service, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('update', $project);

        $data = $r->validated();
        $nextStatus = isset($data['status']) ? ProjectStatus::from($data['status']) : null;
        $nextLifecycle = isset($data['lifecycle_stage']) ? PhaseCode::from($data['lifecycle_stage']) : null;

        $updated = $service->transition(
            $this->c->workspace,
            $project,
            $r->user(),
            $nextStatus,
            $nextLifecycle,
            $data['reason'] ?? null,
        );

        return new ProjectResource($updated);
    }

    public function archive(ProjectService $service, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('archive', $project);

        $archived = $service->archive($this->c->workspace, $project, auth()->user());

        return new ProjectResource($archived);
    }

    public function restore(ProjectService $service, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('restore', $project);

        $restored = $service->restore($this->c->workspace, $project, auth()->user());

        return new ProjectResource($restored);
    }

    public function resolveId(string $id): string
    {
        abort_unless(Str::isUuid($id), 404);

        return $id;
    }
}
