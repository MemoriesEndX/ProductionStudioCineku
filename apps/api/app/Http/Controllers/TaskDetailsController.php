<?php

namespace App\Http\Controllers;

use App\Enums\TagColor;
use App\Http\Controllers\Concerns\ResolvesProject;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\TaskChecklistItem;
use App\Models\TaskComment;
use App\Models\TaskDependency;
use App\Models\TaskLabel;
use App\Services\SecurityAudit;
use App\Services\Tasks\TaskService;
use App\Services\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TaskDetailsController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c) {}

    public function addAssignee(Request $r, TaskService $service, string $workspace, string $projectId, string $taskId)
    {
        abort_unless(Str::isUuid($taskId), 404);
        $data = $r->validate([
            'project_member_id' => ['nullable', 'uuid'],
            'crew_assignment_id' => ['nullable', 'uuid'],
        ]);

        try {
            $assignee = DB::transaction(function () use ($service, $projectId, $taskId, $data, $r) {
                $project = $this->resolveProject($this->c, $projectId, true);
                Gate::authorize('view', $project);
                Gate::authorize('perform', [$this->c->workspace, 'tasks.manage']);
                $task = Task::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($taskId);

                $assignee = $service->addAssignee(
                    $this->c->workspace,
                    $project,
                    $task,
                    $r->user(),
                    $data['project_member_id'] ?? null,
                    $data['crew_assignment_id'] ?? null,
                );

                SecurityAudit::record($this->c->workspace, 'task.assigned', $project->id, [], ['title' => $task->task_code], ['entity_title' => $task->title]);

                return $assignee;
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Assignee is already assigned to this task.');
        }

        return response()->json(['data' => $assignee], 201);
    }

    public function removeAssignee(string $workspace, string $projectId, string $taskId, string $assigneeId)
    {
        abort_unless(Str::isUuid($taskId) && Str::isUuid($assigneeId), 404);
        DB::transaction(function () use ($projectId, $taskId, $assigneeId) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'tasks.manage']);
            $assignee = TaskAssignee::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->where('task_id', $taskId)->findOrFail($assigneeId);
            $assignee->delete();
            SecurityAudit::record($this->c->workspace, 'task.unassigned', $project->id, [], [], ['entity_title' => $project->title]);
        });

        return response()->noContent();
    }

    public function storeChecklist(Request $r, string $workspace, string $projectId, string $taskId)
    {
        abort_unless(Str::isUuid($taskId), 404);
        $data = $r->validate(['title' => ['required', 'string', 'min:1', 'max:200']]);

        $item = DB::transaction(function () use ($projectId, $taskId, $data) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'tasks.manage']);
            $task = Task::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($taskId);

            $maxOrder = (int) $task->checklistItems()->max('sort_order');
            $item = new TaskChecklistItem;
            $item->forceFill([
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'task_id' => $task->id,
                'title' => trim($data['title']),
                'is_completed' => false,
                'sort_order' => $maxOrder + 1,
            ])->save();

            return $item;
        });

        return response()->json(['data' => $item], 201);
    }

    public function updateChecklist(Request $r, string $workspace, string $projectId, string $taskId, string $itemId)
    {
        abort_unless(Str::isUuid($taskId) && Str::isUuid($itemId), 404);
        $data = $r->validate([
            'title' => ['sometimes', 'required', 'string', 'min:1', 'max:200'],
            'is_completed' => ['sometimes', 'boolean'],
        ]);

        $item = DB::transaction(function () use ($projectId, $taskId, $itemId, $data, $r) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'tasks.manage']);

            $item = TaskChecklistItem::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->where('task_id', $taskId)->lockForUpdate()->findOrFail($itemId);
            if (isset($data['title'])) {
                $item->title = trim($data['title']);
            }
            if (array_key_exists('is_completed', $data)) {
                $done = (bool) $data['is_completed'];
                $item->is_completed = $done;
                $item->completed_at = $done ? now() : null;
                $item->completed_by = $done ? $r->user()->id : null;
            }
            $item->save();

            return $item->fresh();
        });

        return ['data' => $item];
    }

    public function deleteChecklist(string $workspace, string $projectId, string $taskId, string $itemId)
    {
        abort_unless(Str::isUuid($taskId) && Str::isUuid($itemId), 404);
        DB::transaction(function () use ($projectId, $taskId, $itemId) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'tasks.manage']);
            TaskChecklistItem::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->where('task_id', $taskId)->findOrFail($itemId)->delete();
        });

        return response()->noContent();
    }

    public function addDependency(Request $r, TaskService $service, string $workspace, string $projectId, string $taskId)
    {
        abort_unless(Str::isUuid($taskId), 404);
        $data = $r->validate(['depends_on_task_id' => ['required', 'uuid']]);

        try {
            $dep = DB::transaction(function () use ($service, $projectId, $taskId, $data, $r) {
                $project = $this->resolveProject($this->c, $projectId, true);
                Gate::authorize('view', $project);
                Gate::authorize('perform', [$this->c->workspace, 'tasks.manage']);
                // Serialize dependency graph mutations per project to prevent concurrent cycles.
                $service->ensureWorkflow($this->c->workspace, $project, true);

                $task = Task::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($taskId);
                $target = Task::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($data['depends_on_task_id']);

                abort_if($service->wouldCreateCycle($this->c->workspace, $project, $task->id, $target->id), 409, 'Adding this dependency would create a circular dependency.');

                $dep = new TaskDependency;
                $dep->forceFill([
                    'workspace_id' => $this->c->workspace->id,
                    'project_id' => $project->id,
                    'task_id' => $task->id,
                    'depends_on_task_id' => $target->id,
                    'created_by' => $r->user()->id,
                ])->save();

                SecurityAudit::record($this->c->workspace, 'task.dependency_added', $project->id, [], ['title' => $task->task_code], ['entity_title' => $task->title]);

                return $dep;
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'This dependency already exists.');
        }

        return response()->json(['data' => $dep], 201);
    }

    public function removeDependency(string $workspace, string $projectId, string $taskId, string $dependencyId)
    {
        abort_unless(Str::isUuid($taskId) && Str::isUuid($dependencyId), 404);
        DB::transaction(function () use ($projectId, $taskId, $dependencyId) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'tasks.manage']);
            TaskDependency::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->where('task_id', $taskId)->findOrFail($dependencyId)->delete();
            SecurityAudit::record($this->c->workspace, 'task.dependency_removed', $project->id, [], [], ['entity_title' => $project->title]);
        });

        return response()->noContent();
    }

    public function storeComment(Request $r, string $workspace, string $projectId, string $taskId)
    {
        abort_unless(Str::isUuid($taskId), 404);
        $data = $r->validate(['body' => ['required', 'string', 'min:1', 'max:2000']]);

        $comment = DB::transaction(function () use ($projectId, $taskId, $data, $r) {
            $project = $this->resolveProject($this->c, $projectId);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'tasks.view']);
            $task = Task::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($taskId);

            $comment = new TaskComment;
            $comment->forceFill([
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'task_id' => $task->id,
                'author_id' => $r->user()->id,
                'body' => trim($data['body']),
            ])->save();

            SecurityAudit::record($this->c->workspace, 'comment.created', $project->id, [], ['title' => $task->task_code], ['entity_title' => $task->title]);

            return $comment->load('author:id,name');
        });

        return response()->json(['data' => [
            'id' => $comment->id,
            'body' => $comment->body,
            'author' => $comment->author ? ['id' => $comment->author->id, 'name' => $comment->author->name] : null,
            'edited_at' => null,
            'created_at' => $comment->created_at?->toIso8601String(),
        ]], 201);
    }

    public function updateComment(Request $r, string $workspace, string $projectId, string $taskId, string $commentId)
    {
        abort_unless(Str::isUuid($taskId) && Str::isUuid($commentId), 404);
        $data = $r->validate(['body' => ['required', 'string', 'min:1', 'max:2000']]);

        $comment = DB::transaction(function () use ($projectId, $taskId, $commentId, $data, $r) {
            $project = $this->resolveProject($this->c, $projectId);
            Gate::authorize('view', $project);
            $comment = TaskComment::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->where('task_id', $taskId)->lockForUpdate()->findOrFail($commentId);
            abort_unless($comment->author_id === $r->user()->id, 403, 'Only the comment author can edit this comment.');

            $comment->forceFill(['body' => trim($data['body']), 'edited_at' => now()])->save();
            SecurityAudit::record($this->c->workspace, 'comment.updated', $project->id, [], [], ['entity_title' => $project->title]);

            return $comment->load('author:id,name');
        });

        return ['data' => [
            'id' => $comment->id,
            'body' => $comment->body,
            'author' => $comment->author ? ['id' => $comment->author->id, 'name' => $comment->author->name] : null,
            'edited_at' => $comment->edited_at?->toIso8601String(),
            'created_at' => $comment->created_at?->toIso8601String(),
        ]];
    }

    public function deleteComment(Request $r, string $workspace, string $projectId, string $taskId, string $commentId)
    {
        abort_unless(Str::isUuid($taskId) && Str::isUuid($commentId), 404);
        DB::transaction(function () use ($projectId, $taskId, $commentId, $r) {
            $project = $this->resolveProject($this->c, $projectId);
            Gate::authorize('view', $project);
            $comment = TaskComment::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->where('task_id', $taskId)->lockForUpdate()->findOrFail($commentId);
            $canModerate = in_array('tasks.manage', $this->c->permissions($this->c->member), true);
            abort_unless($comment->author_id === $r->user()->id || $canModerate, 403);

            $comment->forceFill(['moderated_by' => $r->user()->id])->save();
            $comment->delete();
            SecurityAudit::record($this->c->workspace, 'comment.deleted', $project->id, [], [], ['entity_title' => $project->title]);
        });

        return response()->noContent();
    }

    public function labels(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'tasks.view']);

        $labels = TaskLabel::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->whereNull('archived_at')->orderBy('normalized_name')->get();

        return ['data' => $labels];
    }

    public function storeLabel(Request $r, string $workspace, string $projectId)
    {
        $data = $r->validate([
            'name' => ['required', 'string', 'min:1', 'max:40'],
            'color' => ['nullable', 'string', Rule::enum(TagColor::class)],
            'description' => ['nullable', 'string', 'max:200'],
        ]);

        try {
            $label = DB::transaction(function () use ($projectId, $data) {
                $project = $this->resolveProject($this->c, $projectId, true);
                Gate::authorize('view', $project);
                Gate::authorize('perform', [$this->c->workspace, 'tasks.manage']);

                $label = new TaskLabel;
                $label->forceFill([
                    'workspace_id' => $this->c->workspace->id,
                    'project_id' => $project->id,
                    'name' => trim($data['name']),
                    'color' => $data['color'] ?? TagColor::SLATE->value,
                    'description' => $data['description'] ?? null,
                ])->save();

                return $label->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'A label with this name already exists in this project.');
        }

        return response()->json(['data' => $label], 201);
    }
}
