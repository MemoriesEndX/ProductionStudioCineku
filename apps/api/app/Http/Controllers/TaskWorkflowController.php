<?php

namespace App\Http\Controllers;

use App\Enums\TagColor;
use App\Enums\TaskStatusCategory;
use App\Http\Controllers\Concerns\ResolvesProject;
use App\Models\Task;
use App\Models\TaskStatus;
use App\Models\TaskStatusHistory;
use App\Services\SecurityAudit;
use App\Services\Tasks\TaskService;
use App\Services\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TaskWorkflowController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c) {}

    public function show(TaskService $service, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'tasks.view']);

        $workflow = $service->ensureWorkflow($this->c->workspace, $project);
        $statuses = TaskStatus::forWorkspace($this->c->workspace->id)
            ->where('workflow_id', $workflow->id)
            ->withCount(['tasks as active_tasks_count' => fn ($q) => $q->whereNull('archived_at')])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return [
            'data' => [
                'id' => $workflow->id,
                'name' => $workflow->name,
                'statuses' => $statuses->map(fn (TaskStatus $s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'code' => $s->code,
                    'description' => $s->description,
                    'color' => $s->color,
                    'category' => $s->category?->value ?? $s->category,
                    'sort_order' => (int) $s->sort_order,
                    'is_default' => (bool) $s->is_default,
                    'active_tasks_count' => (int) $s->active_tasks_count,
                    'archived_at' => $s->archived_at?->toIso8601String(),
                ])->values(),
            ],
        ];
    }

    public function storeStatus(Request $r, TaskService $service, string $workspace, string $projectId)
    {
        $data = $r->validate([
            'name' => ['required', 'string', 'min:1', 'max:60'],
            'description' => ['nullable', 'string', 'max:300'],
            'color' => ['nullable', 'string', Rule::enum(TagColor::class)],
            'category' => ['required', 'string', Rule::enum(TaskStatusCategory::class)],
        ]);

        try {
            $status = DB::transaction(function () use ($service, $projectId, $data) {
                $project = $this->resolveProject($this->c, $projectId, true);
                Gate::authorize('view', $project);
                Gate::authorize('perform', [$this->c->workspace, 'tasks.manage']);
                $workflow = $service->ensureWorkflow($this->c->workspace, $project, true);

                $maxOrder = (int) TaskStatus::where('workflow_id', $workflow->id)->max('sort_order');
                $name = trim($data['name']);
                $code = Str::slug($name) ?: 'status-'.Str::uuid7()->toString();

                $status = new TaskStatus;
                $status->forceFill([
                    'workspace_id' => $this->c->workspace->id,
                    'project_id' => $project->id,
                    'workflow_id' => $workflow->id,
                    'name' => $name,
                    'code' => $code,
                    'description' => $data['description'] ?? null,
                    'color' => $data['color'] ?? TagColor::SLATE->value,
                    'category' => $data['category'],
                    'sort_order' => $maxOrder + 1,
                    'is_default' => false,
                ])->save();

                SecurityAudit::record(
                    $this->c->workspace,
                    'workflow.status_created',
                    $project->id,
                    [],
                    ['title' => $status->name],
                    ['entity_title' => $status->name],
                );

                return $status;
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'A workflow status with this name already exists.');
        }

        return ['data' => $status];
    }

    public function updateStatus(Request $r, string $workspace, string $projectId, string $statusId)
    {
        abort_unless(Str::isUuid($statusId), 404);
        $data = $r->validate([
            'name' => ['sometimes', 'required', 'string', 'min:1', 'max:60'],
            'description' => ['nullable', 'string', 'max:300'],
            'color' => ['sometimes', 'required', 'string', Rule::enum(TagColor::class)],
        ]);

        $status = DB::transaction(function () use ($projectId, $statusId, $data) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'tasks.manage']);

            $status = TaskStatus::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->lockForUpdate()
                ->findOrFail($statusId);

            $status->fill($data)->save();

            SecurityAudit::record(
                $this->c->workspace,
                'workflow.status_updated',
                $project->id,
                [],
                ['title' => $status->name],
                ['entity_title' => $status->name],
            );

            return $status->fresh();
        });

        return ['data' => $status];
    }

    public function reorder(Request $r, TaskService $service, string $workspace, string $projectId)
    {
        $data = $r->validate([
            'status_ids' => ['required', 'array', 'min:1'],
            'status_ids.*' => ['required', 'uuid', 'distinct'],
        ]);

        DB::transaction(function () use ($service, $projectId, $data) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'tasks.manage']);

            $workflow = $service->ensureWorkflow($this->c->workspace, $project, true);
            $statuses = TaskStatus::where('workflow_id', $workflow->id)->whereNull('archived_at')->lockForUpdate()->get()->keyBy('id');

            abort_unless(count($data['status_ids']) === $statuses->count(), 422, 'Reorder payload must include all active workflow statuses.');
            foreach ($data['status_ids'] as $order => $id) {
                abort_unless($statuses->has($id), 422, 'Invalid workflow status ID.');
                $statuses->get($id)->forceFill(['sort_order' => $order])->save();
            }

            SecurityAudit::record($this->c->workspace, 'workflow.reordered', $project->id, [], [], ['count' => count($data['status_ids']), 'entity_title' => $project->title]);
        });

        return $this->show($service, $workspace, $projectId);
    }

    public function archiveStatus(Request $r, string $workspace, string $projectId, string $statusId)
    {
        abort_unless(Str::isUuid($statusId), 404);
        $data = $r->validate([
            'replacement_status_id' => ['nullable', 'uuid'],
        ]);

        $status = DB::transaction(function () use ($projectId, $statusId, $data) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'tasks.manage']);

            $status = TaskStatus::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($statusId);
            abort_if($status->archived_at !== null, 409, 'Status is already archived.');

            $activeCount = Task::forWorkspace($this->c->workspace->id)->where('status_id', $status->id)->whereNull('archived_at')->count();
            if ($activeCount > 0) {
                $replacementId = $data['replacement_status_id'] ?? null;
                abort_if(! $replacementId || $replacementId === $status->id, 422, 'Provide a replacement_status_id to migrate existing tasks.');

                $replacement = TaskStatus::forWorkspace($this->c->workspace->id)
                    ->where('project_id', $project->id)
                    ->whereNull('archived_at')
                    ->findOrFail($replacementId);

                $affectedTasks = Task::forWorkspace($this->c->workspace->id)
                    ->where('status_id', $status->id)
                    ->whereNull('archived_at')
                    ->lockForUpdate()
                    ->get();

                $enteringCompleted = $replacement->category === TaskStatusCategory::COMPLETED;
                $leavingCompleted = $status->category === TaskStatusCategory::COMPLETED && ! $enteringCompleted;

                foreach ($affectedTasks as $affected) {
                    $updates = [
                        'status_id' => $replacement->id,
                        'version' => $affected->version + 1,
                        'updated_by' => auth()->id(),
                    ];
                    if ($enteringCompleted && $affected->completed_at === null) {
                        $updates['completed_at'] = now();
                    } elseif ($leavingCompleted) {
                        $updates['completed_at'] = null;
                    }
                    $affected->forceFill($updates)->save();

                    $history = new TaskStatusHistory;
                    $history->forceFill([
                        'workspace_id' => $this->c->workspace->id,
                        'project_id' => $project->id,
                        'task_id' => $affected->id,
                        'from_status_id' => $status->id,
                        'to_status_id' => $replacement->id,
                        'changed_by' => auth()->id(),
                        'reason' => 'Migrated from archived workflow status',
                        'changed_at' => now(),
                    ])->save();
                }
            }

            $status->forceFill(['archived_at' => now(), 'archived_by' => auth()->id()])->save();

            SecurityAudit::record(
                $this->c->workspace,
                'workflow.status_archived',
                $project->id,
                [],
                ['status' => 'archived'],
                ['entity_title' => $status->name],
            );

            return $status->fresh();
        });

        return ['data' => $status];
    }
}
