<?php

namespace App\Services\Tasks;

use App\Enums\TaskPriority;
use App\Enums\TaskStatusCategory;
use App\Models\CrewAssignment;
use App\Models\Department;
use App\Models\ProductionPhase;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\ProjectMilestone;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\TaskDependency;
use App\Models\TaskStatus;
use App\Models\TaskStatusHistory;
use App\Models\TaskWorkflow;
use App\Models\User;
use App\Models\Workspace;
use App\Services\OutboxService;
use App\Services\SecurityAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TaskService
{
    public const POSITION_GAP = 1000;

    private const DEFAULT_STATUSES = [
        ['name' => 'Backlog', 'code' => 'backlog', 'color' => 'slate', 'category' => 'not_started', 'sort_order' => 0, 'is_default' => true],
        ['name' => 'To Do', 'code' => 'todo', 'color' => 'blue', 'category' => 'not_started', 'sort_order' => 1, 'is_default' => true],
        ['name' => 'In Progress', 'code' => 'in_progress', 'color' => 'violet', 'category' => 'active', 'sort_order' => 2, 'is_default' => true],
        ['name' => 'In Review', 'code' => 'in_review', 'color' => 'amber', 'category' => 'review', 'sort_order' => 3, 'is_default' => true],
        ['name' => 'Done', 'code' => 'done', 'color' => 'emerald', 'category' => 'completed', 'sort_order' => 4, 'is_default' => true],
    ];

    public function ensureWorkflow(Workspace $workspace, Project $project, bool $lock = false): TaskWorkflow
    {
        $query = TaskWorkflow::forWorkspace($workspace->id)->where('project_id', $project->id);
        if ($lock) {
            $query->lockForUpdate();
        }
        $workflow = $query->first();
        if ($workflow !== null) {
            return $workflow;
        }

        return DB::transaction(function () use ($workspace, $project) {
            $existing = TaskWorkflow::forWorkspace($workspace->id)->where('project_id', $project->id)->lockForUpdate()->first();
            if ($existing !== null) {
                return $existing;
            }

            $workflow = new TaskWorkflow;
            $workflow->forceFill([
                'workspace_id' => $workspace->id,
                'project_id' => $project->id,
                'name' => 'Default Production Workflow',
                'next_task_number' => 1,
            ])->save();

            foreach (self::DEFAULT_STATUSES as $spec) {
                $status = new TaskStatus;
                $status->forceFill([
                    'workspace_id' => $workspace->id,
                    'project_id' => $project->id,
                    'workflow_id' => $workflow->id,
                ] + $spec)->save();
            }

            return $workflow->fresh('statuses');
        });
    }

    /**
     * @return array{task: Task, created: bool}
     */
    public function createTask(Workspace $workspace, Project $project, User $actor, array $data, ?string $idempotencyKey = null): array
    {
        return DB::transaction(function () use ($workspace, $project, $actor, $data, $idempotencyKey) {
            $lockedProject = Project::forWorkspace($workspace->id)->lockForUpdate()->findOrFail($project->id);
            abort_if($lockedProject->archived_at !== null, 409, 'Cannot create tasks in an archived project.');

            $workflow = $this->ensureWorkflow($workspace, $lockedProject, true);

            $payloadHash = null;
            if ($idempotencyKey !== null && $idempotencyKey !== '') {
                $canonical = $data;
                ksort($canonical);
                $payloadHash = hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));

                $existing = Task::forWorkspace($workspace->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();
                if ($existing !== null) {
                    if ($existing->created_by !== $actor->id || $existing->project_id !== $lockedProject->id) {
                        abort(409, 'Idempotency key is already used by another request.');
                    }
                    $storedHash = $existing->metadata['idempotency_payload_hash'] ?? null;
                    if ($storedHash !== null && ! hash_equals($storedHash, $payloadHash)) {
                        abort(409, 'Idempotency key was already used with a different payload.');
                    }

                    return ['task' => $existing->load(['status', 'phase:id,code,name', 'department:id,name,color', 'labels']), 'created' => false];
                }
            }

            $status = isset($data['status_id'])
                ? TaskStatus::forWorkspace($workspace->id)->where('project_id', $lockedProject->id)->whereNull('archived_at')->findOrFail($data['status_id'])
                : TaskStatus::forWorkspace($workspace->id)->where('workflow_id', $workflow->id)->whereNull('archived_at')->orderBy('sort_order')->firstOrFail();

            $this->validateRelations($workspace, $lockedProject, $data);

            $taskNumber = $workflow->next_task_number;
            $workflow->forceFill(['next_task_number' => $taskNumber + 1])->save();
            $taskCode = sprintf('%s-T%03d', $lockedProject->project_code, $taskNumber);

            $maxPos = (int) Task::forWorkspace($workspace->id)
                ->where('project_id', $lockedProject->id)
                ->where('status_id', $status->id)
                ->whereNull('archived_at')
                ->max('position');

            $task = new Task;
            $task->forceFill([
                'workspace_id' => $workspace->id,
                'project_id' => $lockedProject->id,
                'workflow_id' => $workflow->id,
                'status_id' => $status->id,
                'task_number' => $taskNumber,
                'task_code' => $taskCode,
                'title' => trim($data['title']),
                'description' => $data['description'] ?? null,
                'priority' => $data['priority'] ?? TaskPriority::NONE->value,
                'production_phase_id' => $data['production_phase_id'] ?? null,
                'department_id' => $data['department_id'] ?? null,
                'milestone_id' => $data['milestone_id'] ?? null,
                'parent_task_id' => $data['parent_task_id'] ?? null,
                'start_date' => $data['start_date'] ?? null,
                'due_date' => $data['due_date'] ?? null,
                'completed_at' => $status->category === TaskStatusCategory::COMPLETED ? now() : null,
                'position' => $maxPos + self::POSITION_GAP,
                'version' => 1,
                'idempotency_key' => $idempotencyKey,
                'metadata' => $payloadHash !== null
                    ? ['idempotency_payload_hash' => $payloadHash]
                    : new \stdClass,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ])->save();

            $history = new TaskStatusHistory;
            $history->forceFill([
                'workspace_id' => $workspace->id,
                'project_id' => $lockedProject->id,
                'task_id' => $task->id,
                'from_status_id' => null,
                'to_status_id' => $status->id,
                'changed_by' => $actor->id,
                'changed_at' => now(),
            ])->save();

            if (! empty($data['label_ids'])) {
                $this->syncLabels($workspace, $lockedProject, $task, $data['label_ids']);
            }
            if (! empty($data['assignee_member_ids'])) {
                foreach ($data['assignee_member_ids'] as $memberId) {
                    $this->addAssignee($workspace, $lockedProject, $task, $actor, $memberId, null);
                }
            }
            if (! empty($data['assignee_crew_ids'])) {
                foreach ($data['assignee_crew_ids'] as $crewAssignmentId) {
                    $this->addAssignee($workspace, $lockedProject, $task, $actor, null, $crewAssignmentId);
                }
            }

            SecurityAudit::record(
                $workspace,
                'task.created',
                $lockedProject->id,
                [],
                ['title' => $task->task_code],
                ['entity_title' => $task->title],
            );

            OutboxService::record(
                $workspace,
                'task.created',
                $task->id,
                ['project_id' => $lockedProject->id, 'task_id' => $task->id, 'task_code' => $task->task_code],
                $lockedProject->id,
            );

            return ['task' => $task->fresh(['status', 'phase:id,code,name', 'department:id,name,color', 'labels', 'assignees.projectMember.member.user:id,name', 'assignees.crewAssignment.crewProfile:id,display_name,classification']), 'created' => true];
        });
    }

    public function moveTask(
        Workspace $workspace,
        Project $project,
        Task $task,
        User $actor,
        string $targetStatusId,
        ?string $beforeTaskId,
        ?string $afterTaskId,
        int $expectedVersion,
        ?string $overrideReason = null,
    ): Task {
        return DB::transaction(function () use ($workspace, $project, $task, $actor, $targetStatusId, $beforeTaskId, $afterTaskId, $expectedVersion, $overrideReason) {
            $lockedProject = Project::forWorkspace($workspace->id)->lockForUpdate()->findOrFail($project->id);
            abort_if($lockedProject->archived_at !== null, 409, 'Cannot move tasks in an archived project.');

            $lockedTask = Task::forWorkspace($workspace->id)
                ->where('project_id', $lockedProject->id)
                ->lockForUpdate()
                ->findOrFail($task->id);

            abort_if($lockedTask->archived_at !== null, 409, 'Cannot move an archived task.');
            abort_if($lockedTask->version !== $expectedVersion, 409, 'Task has been modified by another user. Please refresh and try again.');

            $targetStatus = TaskStatus::forWorkspace($workspace->id)
                ->where('project_id', $lockedProject->id)
                ->whereNull('archived_at')
                ->findOrFail($targetStatusId);

            $prevStatusId = $lockedTask->status_id;
            $statusChanged = $prevStatusId !== $targetStatus->id;

            // Check dependency block when moving into active/review/completed status
            if ($statusChanged && in_array($targetStatus->category, [TaskStatusCategory::ACTIVE, TaskStatusCategory::REVIEW, TaskStatusCategory::COMPLETED], true)) {
                $isBlocked = $this->isBlocked($lockedTask);
                if ($isBlocked) {
                    $reason = trim((string) $overrideReason);
                    if ($reason === '') {
                        abort(409, 'Task is blocked by incomplete dependencies. Provide override_reason to proceed.');
                    }
                    SecurityAudit::record(
                        $workspace,
                        'task.dependency_overridden',
                        $lockedProject->id,
                        [],
                        ['title' => $lockedTask->task_code],
                        ['reason' => $reason, 'entity_title' => $lockedTask->title],
                    );
                }
            }

            $newPosition = $this->computePosition($workspace, $lockedProject, $targetStatus->id, $lockedTask->id, $beforeTaskId, $afterTaskId);

            $updates = [
                'status_id' => $targetStatus->id,
                'position' => $newPosition,
                'version' => $lockedTask->version + 1,
                'updated_by' => $actor->id,
            ];

            if ($statusChanged) {
                $prevStatus = TaskStatus::find($prevStatusId);
                if ($targetStatus->category === TaskStatusCategory::COMPLETED) {
                    $updates['completed_at'] = now();
                } elseif ($prevStatus?->category === TaskStatusCategory::COMPLETED) {
                    $updates['completed_at'] = null;
                }

                $history = new TaskStatusHistory;
                $history->forceFill([
                    'workspace_id' => $workspace->id,
                    'project_id' => $lockedProject->id,
                    'task_id' => $lockedTask->id,
                    'from_status_id' => $prevStatusId,
                    'to_status_id' => $targetStatus->id,
                    'changed_by' => $actor->id,
                    'reason' => $overrideReason ? trim($overrideReason) : null,
                    'changed_at' => now(),
                ])->save();
            }

            $lockedTask->forceFill($updates)->save();

            SecurityAudit::record(
                $workspace,
                $statusChanged ? 'task.status_changed' : 'task.moved',
                $lockedProject->id,
                [],
                ['title' => $lockedTask->task_code],
                ['entity_title' => $lockedTask->title],
            );

            OutboxService::record(
                $workspace,
                $statusChanged ? 'task.status_changed' : 'task.updated',
                $lockedTask->id,
                ['project_id' => $lockedProject->id, 'task_id' => $lockedTask->id, 'status_id' => $targetStatus->id],
                $lockedProject->id,
            );

            return $lockedTask->fresh(['status', 'phase:id,code,name', 'department:id,name,color', 'labels', 'assignees.projectMember.member.user:id,name', 'assignees.crewAssignment.crewProfile:id,display_name,classification']);
        });
    }

    public function wouldCreateCycle(Workspace $workspace, Project $project, string $taskId, string $dependsOnId): bool
    {
        if ($taskId === $dependsOnId) {
            return true;
        }

        // Bounded BFS starting from dependsOnId following outgoing depends_on_task_id edges.
        // If we reach taskId, adding taskId -> dependsOnId would introduce a cycle.
        $edges = TaskDependency::forWorkspace($workspace->id)
            ->where('project_id', $project->id)
            ->get(['task_id', 'depends_on_task_id'])
            ->groupBy('task_id');

        $visited = [];
        $queue = [$dependsOnId];
        $steps = 0;

        while ($queue !== [] && $steps < 500) {
            $current = array_shift($queue);
            $steps++;
            if ($current === $taskId) {
                return true;
            }
            if (isset($visited[$current])) {
                continue;
            }
            $visited[$current] = true;
            foreach ($edges->get($current, []) as $edge) {
                $next = $edge->depends_on_task_id;
                if (! isset($visited[$next])) {
                    $queue[] = $next;
                }
            }
        }

        if ($queue !== []) {
            abort(422, 'Dependency graph exceeds safe traversal limit.');
        }

        return false;
    }

    public function isBlocked(Task $task): bool
    {
        return TaskDependency::where('task_id', $task->id)
            ->whereHas('dependsOn', function ($q) {
                $q->whereNull('archived_at')
                    ->whereHas('status', fn ($s) => $s->where('category', '!=', TaskStatusCategory::COMPLETED->value));
            })
            ->exists();
    }

    public function addAssignee(Workspace $workspace, Project $project, Task $task, User $actor, ?string $projectMemberId, ?string $crewAssignmentId): TaskAssignee
    {
        abort_unless(($projectMemberId !== null) !== ($crewAssignmentId !== null), 422, 'Provide either project_member_id or crew_assignment_id.');

        if ($projectMemberId !== null) {
            $exists = ProjectMember::forWorkspace($workspace->id)->where('project_id', $project->id)->where('id', $projectMemberId)->exists();
            abort_unless($exists, 422, 'Selected member does not belong to this project.');
        } else {
            $exists = CrewAssignment::forWorkspace($workspace->id)->where('project_id', $project->id)->where('id', $crewAssignmentId)->whereNotIn('status', ['cancelled', 'declined'])->exists();
            abort_unless($exists, 422, 'Selected crew assignment is invalid or cancelled for this project.');
        }

        $assignee = new TaskAssignee;
        $assignee->forceFill([
            'workspace_id' => $workspace->id,
            'project_id' => $project->id,
            'task_id' => $task->id,
            'project_member_id' => $projectMemberId,
            'crew_assignment_id' => $crewAssignmentId,
            'assigned_by' => $actor->id,
        ])->save();

        return $assignee;
    }

    public function syncLabels(Workspace $workspace, Project $project, Task $task, array $labelIds): void
    {
        $valid = DB::table('task_labels')
            ->where('workspace_id', $workspace->id)
            ->where('project_id', $project->id)
            ->whereIn('id', $labelIds)
            ->pluck('id')
            ->all();

        abort_unless(count($valid) === count(array_unique($labelIds)), 422, 'One or more labels do not belong to this project.');

        DB::table('task_label_assignments')->where('task_id', $task->id)->delete();
        foreach ($valid as $labelId) {
            DB::table('task_label_assignments')->insert([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $workspace->id,
                'project_id' => $project->id,
                'task_id' => $task->id,
                'task_label_id' => $labelId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function validateRelations(Workspace $workspace, Project $project, array $data): void
    {
        if (! empty($data['production_phase_id'])) {
            abort_unless(ProductionPhase::forWorkspace($workspace->id)->where('project_id', $project->id)->where('id', $data['production_phase_id'])->exists(), 422, 'Selected production phase does not belong to this project.');
        }
        if (! empty($data['department_id'])) {
            abort_unless(Department::forWorkspace($workspace->id)->whereNull('archived_at')->where('id', $data['department_id'])->exists(), 422, 'Selected department is invalid or archived.');
        }
        if (! empty($data['milestone_id'])) {
            abort_unless(ProjectMilestone::forWorkspace($workspace->id)->where('project_id', $project->id)->where('id', $data['milestone_id'])->exists(), 422, 'Selected milestone does not belong to this project.');
        }
        if (! empty($data['parent_task_id'])) {
            $parent = Task::forWorkspace($workspace->id)->where('project_id', $project->id)->find($data['parent_task_id']);
            abort_if($parent === null, 422, 'Parent task does not belong to this project.');
            abort_if($parent->parent_task_id !== null, 422, 'Only one level of subtask nesting is supported.');
        }
    }

    private function computePosition(
        Workspace $workspace,
        Project $project,
        string $statusId,
        string $movingTaskId,
        ?string $beforeTaskId,
        ?string $afterTaskId,
    ): int {
        $siblings = Task::forWorkspace($workspace->id)
            ->where('project_id', $project->id)
            ->where('status_id', $statusId)
            ->whereNull('archived_at')
            ->where('id', '!=', $movingTaskId)
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'position']);

        if ($beforeTaskId === null && $afterTaskId === null) {
            return $siblings->isEmpty() ? self::POSITION_GAP : ((int) $siblings->last()->position + self::POSITION_GAP);
        }

        if ($beforeTaskId !== null) {
            $idx = $siblings->search(fn ($t) => $t->id === $beforeTaskId);
            abort_if($idx === false, 422, 'before_task_id does not belong to target column.');
            $nextPos = (int) $siblings[$idx]->position;
            $prevPos = $idx > 0 ? (int) $siblings[$idx - 1]->position : 0;
            if ($nextPos - $prevPos > 1) {
                return intdiv($prevPos + $nextPos, 2);
            }

            return $this->rebalanceAndInsert($siblings, $idx);
        }

        $idx = $siblings->search(fn ($t) => $t->id === $afterTaskId);
        abort_if($idx === false, 422, 'after_task_id does not belong to target column.');
        $prevPos = (int) $siblings[$idx]->position;
        $nextPos = $idx + 1 < $siblings->count() ? (int) $siblings[$idx + 1]->position : $prevPos + (2 * self::POSITION_GAP);
        if ($nextPos - $prevPos > 1) {
            return intdiv($prevPos + $nextPos, 2);
        }

        return $this->rebalanceAndInsert($siblings, $idx + 1);
    }

    private function rebalanceAndInsert($siblings, int $insertAt): int
    {
        $pos = self::POSITION_GAP;
        $result = self::POSITION_GAP;
        foreach ($siblings->values() as $i => $row) {
            if ($i === $insertAt) {
                $result = $pos;
                $pos += self::POSITION_GAP;
            }
            Task::where('id', $row->id)->update(['position' => $pos]);
            $pos += self::POSITION_GAP;
        }
        if ($insertAt >= $siblings->count()) {
            $result = $pos;
        }

        return $result;
    }
}
