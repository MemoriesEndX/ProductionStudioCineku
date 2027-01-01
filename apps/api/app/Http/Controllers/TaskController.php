<?php

namespace App\Http\Controllers;

use App\Enums\SchedulingMode;
use App\Enums\TaskPriority;
use App\Enums\TaskStatusCategory;
use App\Http\Controllers\Concerns\ResolvesProject;
use App\Http\Resources\Tasks\TaskResource;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskStatus;
use App\Services\OutboxService;
use App\Services\SecurityAudit;
use App\Services\Tasks\TaskService;
use App\Services\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TaskController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c) {}

    private function withBoardRelations(Builder $query): Builder
    {
        return $query
            ->with([
                'status',
                'phase:id,code,name',
                'department:id,name,color',
                'labels',
                'assignees.projectMember.member.user:id,name',
                'assignees.crewAssignment.crewProfile:id,display_name,classification',
            ])
            ->withCount([
                'subtasks',
                'subtasks as completed_subtasks_count' => fn (Builder $q) => $q->whereNotNull('completed_at'),
                'checklistItems',
                'checklistItems as completed_checklist_items_count' => fn (Builder $q) => $q->where('is_completed', true),
                'comments',
                'dependencies as incomplete_dependencies_count' => fn (Builder $q) => $q->whereHas('dependsOn', fn ($d) => $d->whereNull('archived_at')->whereHas('status', fn ($s) => $s->where('category', '!=', TaskStatusCategory::COMPLETED->value))),
            ]);
    }

    public function index(Request $r, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'tasks.view']);

        $validated = $r->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status_id' => ['nullable', 'uuid'],
            'priority' => ['nullable', 'string', Rule::enum(TaskPriority::class)],
            'department_id' => ['nullable', 'uuid'],
            'phase_id' => ['nullable', 'uuid'],
            'label_id' => ['nullable', 'uuid'],
            'archived' => ['nullable', 'boolean'],
            'top_level' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'string', Rule::in(['position', 'due_date', 'priority', 'created_at', 'updated_at', 'task_number'])],
            'direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = $this->withBoardRelations(
            Task::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)
        );

        if (! empty($validated['archived'])) {
            $query->whereNotNull('archived_at');
        } else {
            $query->whereNull('archived_at');
        }
        if (! empty($validated['top_level'])) {
            $query->whereNull('parent_task_id');
        }
        if (! empty($validated['search'])) {
            $term = '%'.addcslashes(trim($validated['search']), '%_\\').'%';
            $query->where(fn (Builder $q) => $q->where('title', 'ilike', $term)->orWhere('task_code', 'ilike', $term));
        }
        if (! empty($validated['status_id'])) {
            $query->where('status_id', $validated['status_id']);
        }
        if (! empty($validated['priority'])) {
            $query->where('priority', $validated['priority']);
        }
        if (! empty($validated['department_id'])) {
            $query->where('department_id', $validated['department_id']);
        }
        if (! empty($validated['phase_id'])) {
            $query->where('production_phase_id', $validated['phase_id']);
        }
        if (! empty($validated['label_id'])) {
            $labelId = $validated['label_id'];
            $query->whereHas('labels', fn ($q) => $q->where('task_labels.id', $labelId));
        }

        $sort = $validated['sort'] ?? 'position';
        $direction = $validated['direction'] ?? 'asc';

        return TaskResource::collection(
            $query->orderBy($sort, $direction)->orderBy('id', 'asc')->paginate((int) ($validated['per_page'] ?? 25))
        );
    }

    public function board(Request $r, TaskService $service, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'tasks.view']);

        $workflow = $service->ensureWorkflow($this->c->workspace, $project);
        $statuses = TaskStatus::forWorkspace($this->c->workspace->id)
            ->where('workflow_id', $workflow->id)
            ->whereNull('archived_at')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $perColumn = min(50, max(5, (int) $r->query('per_column', 30)));
        $search = is_string($r->query('search')) ? trim($r->query('search')) : '';
        $priority = $r->query('priority');
        $departmentId = $r->query('department_id');

        $columns = $statuses->map(function (TaskStatus $status) use ($project, $perColumn, $search, $priority, $departmentId) {
            $base = Task::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->where('status_id', $status->id)
                ->whereNull('archived_at')
                ->whereNull('parent_task_id');

            if ($search !== '') {
                $term = '%'.addcslashes($search, '%_\\').'%';
                $base->where(fn (Builder $q) => $q->where('title', 'ilike', $term)->orWhere('task_code', 'ilike', $term));
            }
            if (is_string($priority) && TaskPriority::tryFrom($priority) !== null) {
                $base->where('priority', $priority);
            }
            if (is_string($departmentId) && Str::isUuid($departmentId)) {
                $base->where('department_id', $departmentId);
            }

            $total = (clone $base)->count();
            $tasks = $this->withBoardRelations($base)
                ->orderBy('position')
                ->orderBy('id')
                ->limit($perColumn)
                ->get();

            return [
                'id' => $status->id,
                'name' => $status->name,
                'code' => $status->code,
                'color' => $status->color,
                'category' => $status->category?->value ?? $status->category,
                'sort_order' => (int) $status->sort_order,
                'total_count' => $total,
                'tasks' => TaskResource::collection($tasks)->resolve(),
            ];
        });

        return [
            'data' => [
                'workflow_id' => $workflow->id,
                'columns' => $columns->values(),
            ],
        ];
    }

    public function myTasks(Request $r)
    {
        $w = $this->c->workspace;
        Gate::authorize('perform', [$w, 'tasks.view']);

        $userId = $r->user()->id;
        $memberId = $this->c->member->id;
        $isOwner = $w->owner_id === $userId;

        $accessibleProjectIds = Project::forWorkspace($w->id)
            ->whereNull('archived_at')
            ->when(! $isOwner, function (Builder $q) use ($memberId) {
                $q->where(function (Builder $sub) use ($memberId) {
                    $sub->where('visibility', 'workspace')
                        ->orWhereExists(function ($ex) use ($memberId) {
                            $ex->selectRaw('1')
                                ->from('project_members')
                                ->whereColumn('project_members.project_id', 'projects.id')
                                ->where('project_members.workspace_member_id', $memberId);
                        });
                });
            })
            ->pluck('id');

        $query = $this->withBoardRelations(
            Task::forWorkspace($w->id)
                ->whereIn('project_id', $accessibleProjectIds)
                ->whereNull('archived_at')
                ->with('project:id,title,project_code')
                ->whereHas('assignees', function (Builder $q) use ($memberId) {
                    $q->whereHas('projectMember', fn ($pm) => $pm->where('workspace_member_id', $memberId))
                        ->orWhereHas('crewAssignment.crewProfile', fn ($cp) => $cp->where('workspace_member_id', $memberId));
                })
        );

        $filter = $r->query('filter', 'all');
        $today = now($w->timezone ?? 'Asia/Jakarta')->toDateString();
        if ($filter === 'completed') {
            $query->whereNotNull('completed_at');
        } elseif ($filter === 'overdue') {
            $query->whereNull('completed_at')->whereNotNull('due_date')->whereDate('due_date', '<', $today);
        } elseif ($filter === 'today') {
            $query->whereNull('completed_at')->whereDate('due_date', $today);
        } elseif ($filter === 'upcoming') {
            $query->whereNull('completed_at')->whereNotNull('due_date')->whereDate('due_date', '>', $today);
        } elseif ($filter === 'in_progress') {
            $query->whereHas('status', fn ($s) => $s->where('category', TaskStatusCategory::ACTIVE->value));
        }

        return TaskResource::collection($query->orderBy('due_date')->orderBy('id')->paginate(25));
    }

    public function store(Request $r, TaskService $service, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'tasks.manage']);

        $data = $r->validate([
            'title' => ['required', 'string', 'min:1', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'status_id' => ['nullable', 'uuid'],
            'priority' => ['nullable', 'string', Rule::enum(TaskPriority::class)],
            'production_phase_id' => ['nullable', 'uuid'],
            'department_id' => ['nullable', 'uuid'],
            'milestone_id' => ['nullable', 'uuid'],
            'parent_task_id' => ['nullable', 'uuid'],
            'start_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'label_ids' => ['nullable', 'array', 'max:10'],
            'label_ids.*' => ['uuid', 'distinct'],
            'assignee_member_ids' => ['nullable', 'array', 'max:15'],
            'assignee_member_ids.*' => ['uuid', 'distinct'],
            'assignee_crew_ids' => ['nullable', 'array', 'max:15'],
            'assignee_crew_ids.*' => ['uuid', 'distinct'],
        ]);

        $idempotencyKey = $r->header('Idempotency-Key');
        if ($idempotencyKey !== null) {
            $idempotencyKey = trim($idempotencyKey);
            abort_if(strlen($idempotencyKey) > 128, 422, 'Idempotency-Key exceeds 128 characters.');
        }

        try {
            $result = $service->createTask($this->c->workspace, $project, $r->user(), $data, $idempotencyKey ?: null);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Conflicting task identifier or idempotency key.');
        }

        return (new TaskResource($result['task']))
            ->response()
            ->setStatusCode($result['created'] ? 201 : 200);
    }

    public function show(string $workspace, string $projectId, string $taskId)
    {
        abort_unless(Str::isUuid($taskId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'tasks.view']);

        $task = $this->withBoardRelations(
            Task::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)
        )
            ->with([
                'subtasks.status',
                'checklistItems.completedBy:id,name',
                'dependencies.dependsOn.status',
                'comments.author:id,name',
                'statusHistories.fromStatus:id,name,color',
                'statusHistories.toStatus:id,name,color',
                'statusHistories.actor:id,name',
            ])
            ->findOrFail($taskId);

        return [
            'data' => array_merge((new TaskResource($task))->resolve(), [
                'subtasks' => TaskResource::collection($task->subtasks)->resolve(),
                'checklist_items' => $task->checklistItems->map(fn ($i) => [
                    'id' => $i->id,
                    'title' => $i->title,
                    'is_completed' => (bool) $i->is_completed,
                    'sort_order' => (int) $i->sort_order,
                    'completed_at' => $i->completed_at?->toIso8601String(),
                ])->values(),
                'dependencies' => $task->dependencies->map(fn ($d) => [
                    'id' => $d->id,
                    'depends_on_task_id' => $d->depends_on_task_id,
                    'task_code' => $d->dependsOn?->task_code,
                    'title' => $d->dependsOn?->title,
                    'status_category' => $d->dependsOn?->status?->category?->value,
                    'status_name' => $d->dependsOn?->status?->name,
                ])->values(),
                'comments' => $task->comments->map(fn ($cm) => [
                    'id' => $cm->id,
                    'body' => $cm->body,
                    'author' => $cm->author ? ['id' => $cm->author->id, 'name' => $cm->author->name] : null,
                    'edited_at' => $cm->edited_at?->toIso8601String(),
                    'created_at' => $cm->created_at?->toIso8601String(),
                ])->values(),
                'status_histories' => $task->statusHistories->map(fn ($h) => [
                    'id' => $h->id,
                    'from_status' => $h->fromStatus ? ['id' => $h->fromStatus->id, 'name' => $h->fromStatus->name, 'color' => $h->fromStatus->color] : null,
                    'to_status' => $h->toStatus ? ['id' => $h->toStatus->id, 'name' => $h->toStatus->name, 'color' => $h->toStatus->color] : null,
                    'actor' => $h->actor ? ['id' => $h->actor->id, 'name' => $h->actor->name] : null,
                    'reason' => $h->reason,
                    'changed_at' => $h->changed_at?->toIso8601String(),
                ])->values(),
            ]),
        ];
    }

    public function update(Request $r, TaskService $service, string $workspace, string $projectId, string $taskId)
    {
        abort_unless(Str::isUuid($taskId), 404);
        $data = $r->validate([
            'title' => ['sometimes', 'required', 'string', 'min:1', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'priority' => ['sometimes', 'required', 'string', Rule::enum(TaskPriority::class)],
            'production_phase_id' => ['nullable', 'uuid'],
            'department_id' => ['nullable', 'uuid'],
            'milestone_id' => ['nullable', 'uuid'],
            'start_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
            'scheduling_mode' => ['sometimes', 'string', Rule::enum(SchedulingMode::class)],
            'duration_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:3650'],
            'is_milestone' => ['sometimes', 'boolean'],
            'expected_version' => ['sometimes', 'integer', 'min:1'],
            'label_ids' => ['sometimes', 'array', 'max:10'],
            'label_ids.*' => ['uuid', 'distinct'],
        ]);

        $task = DB::transaction(function () use ($service, $projectId, $taskId, $data, $r) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'tasks.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify tasks.');

            $task = Task::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($taskId);
            abort_if($task->archived_at !== null, 409, 'Archived tasks cannot be modified.');

            if (isset($data['expected_version']) && $task->version !== (int) $data['expected_version']) {
                abort(409, 'Task has been modified by another user. Please refresh.');
            }
            unset($data['expected_version']);

            $labelIds = $data['label_ids'] ?? null;
            unset($data['label_ids']);

            $startDate = array_key_exists('start_date', $data) ? $data['start_date'] : $task->start_date?->toDateString();
            $dueDate = array_key_exists('due_date', $data) ? $data['due_date'] : $task->due_date?->toDateString();
            abort_if($startDate && $dueDate && $dueDate < $startDate, 422, 'Due date must be on or after start date.');

            $task->fill($data);
            $task->version = $task->version + 1;
            $task->updated_by = $r->user()->id;
            $task->save();

            if ($labelIds !== null) {
                $service->syncLabels($this->c->workspace, $project, $task, $labelIds);
            }

            SecurityAudit::record(
                $this->c->workspace,
                'task.updated',
                $project->id,
                [],
                ['title' => $task->task_code],
                ['entity_title' => $task->title],
            );

            OutboxService::record(
                $this->c->workspace,
                'task.updated',
                $task->id,
                ['project_id' => $project->id, 'task_id' => $task->id],
                $project->id,
            );

            return $this->withBoardRelations(Task::where('id', $task->id))->firstOrFail();
        });

        return new TaskResource($task);
    }

    public function move(Request $r, TaskService $service, string $workspace, string $projectId, string $taskId)
    {
        abort_unless(Str::isUuid($taskId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'tasks.manage']);

        $data = $r->validate([
            'target_status_id' => ['required', 'uuid'],
            'before_task_id' => ['nullable', 'uuid'],
            'after_task_id' => ['nullable', 'uuid'],
            'expected_version' => ['required', 'integer', 'min:1'],
            'override_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $task = $service->moveTask(
            $this->c->workspace,
            $project,
            Task::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($taskId),
            $r->user(),
            $data['target_status_id'],
            $data['before_task_id'] ?? null,
            $data['after_task_id'] ?? null,
            (int) $data['expected_version'],
            $data['override_reason'] ?? null,
        );

        return new TaskResource($task);
    }

    public function archive(string $workspace, string $projectId, string $taskId)
    {
        abort_unless(Str::isUuid($taskId), 404);
        $task = DB::transaction(function () use ($projectId, $taskId) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'tasks.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify tasks.');

            $task = Task::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($taskId);
            abort_if($task->archived_at !== null, 409, 'Task is already archived.');

            $task->forceFill(['archived_at' => now(), 'archived_by' => auth()->id(), 'version' => $task->version + 1])->save();

            SecurityAudit::record(
                $this->c->workspace,
                'task.archived',
                $project->id,
                [],
                ['status' => 'archived'],
                ['entity_title' => $task->title],
            );

            return $this->withBoardRelations(Task::where('id', $task->id))->firstOrFail();
        });

        return new TaskResource($task);
    }

    public function restore(string $workspace, string $projectId, string $taskId)
    {
        abort_unless(Str::isUuid($taskId), 404);
        $task = DB::transaction(function () use ($projectId, $taskId) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'tasks.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot restore tasks.');

            $task = Task::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($taskId);
            abort_if($task->archived_at === null, 409, 'Task is not archived.');

            $task->forceFill(['archived_at' => null, 'archived_by' => null, 'version' => $task->version + 1])->save();

            SecurityAudit::record(
                $this->c->workspace,
                'task.restored',
                $project->id,
                ['status' => 'archived'],
                ['status' => 'active'],
                ['entity_title' => $task->title],
            );

            return $this->withBoardRelations(Task::where('id', $task->id))->firstOrFail();
        });

        return new TaskResource($task);
    }

    public function summary(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'tasks.view']);

        $base = Task::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->whereNull('archived_at');
        $today = now($this->c->workspace->timezone ?? 'Asia/Jakarta')->toDateString();

        $total = (clone $base)->count();
        $completed = (clone $base)->whereNotNull('completed_at')->count();
        $overdue = (clone $base)->whereNull('completed_at')->whereNotNull('due_date')->whereDate('due_date', '<', $today)->count();
        $active = (clone $base)->whereHas('status', fn ($s) => $s->where('category', TaskStatusCategory::ACTIVE->value))->count();

        return [
            'data' => [
                'total_count' => $total,
                'completed_count' => $completed,
                'active_count' => $active,
                'overdue_count' => $overdue,
            ],
        ];
    }
}
