<?php

namespace App\Services\Scheduling;

use App\Enums\SchedulingMode;
use App\Enums\TaskStatusCategory;
use App\Models\CrewAssignment;
use App\Models\CrewAvailability;
use App\Models\Project;
use App\Models\ProjectScheduleSetting;
use App\Models\ScheduleBaseline;
use App\Models\ScheduleBaselineItem;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\TaskDependency;
use App\Models\WorkingCalendar;
use App\Models\Workspace;
use App\Services\OutboxService;
use App\Services\SecurityAudit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class ScheduleService
{
    public function __construct(
        private WorkingCalendarService $calendarService,
        private CriticalPathService $criticalPathService,
    ) {}

    /**
     * Compute a deterministic SHA-256 fingerprint covering every scheduling-relevant
     * input so apply() can reject stale proposals even when schedule_version has not changed.
     */
    public function computeFingerprint(Project $project, ProjectScheduleSetting $settings, WorkingCalendar $calendar): string
    {
        $calendar->loadMissing('exceptions');

        $tasks = Task::forWorkspace($project->workspace_id)
            ->where('project_id', $project->id)
            ->orderBy('id')
            ->get([
                'id', 'version', 'start_date', 'due_date', 'duration_days',
                'scheduling_mode', 'is_milestone', 'completed_at', 'archived_at',
            ])
            ->map(fn (Task $t) => [
                'id' => $t->id,
                'v' => (int) $t->version,
                's' => $t->start_date?->toDateString(),
                'd' => $t->due_date?->toDateString(),
                'dur' => $t->duration_days,
                'm' => $t->scheduling_mode instanceof SchedulingMode ? $t->scheduling_mode->value : (string) $t->scheduling_mode,
                'ms' => (bool) $t->is_milestone,
                'c' => $t->completed_at?->toIso8601String(),
                'a' => $t->archived_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $deps = TaskDependency::forWorkspace($project->workspace_id)
            ->where('project_id', $project->id)
            ->orderBy('task_id')
            ->orderBy('depends_on_task_id')
            ->get(['task_id', 'depends_on_task_id'])
            ->map(fn (TaskDependency $d) => [$d->depends_on_task_id, $d->task_id])
            ->values()
            ->all();

        $exceptions = $calendar->exceptions
            ->sortBy('exception_date')
            ->map(fn ($ex) => [
                $ex->exception_date->toDateString(),
                is_object($ex->exception_type) ? $ex->exception_type->value : (string) $ex->exception_type,
            ])
            ->values()
            ->all();

        $payload = [
            'settings' => [
                'v' => (int) $settings->schedule_version,
                'cal' => $settings->working_calendar_id,
                'mode' => $settings->default_mode instanceof SchedulingMode ? $settings->default_mode->value : (string) $settings->default_mode,
                'bounds' => (bool) $settings->enforce_project_bounds,
            ],
            'calendar' => [
                'tz' => $calendar->timezone,
                'days' => array_values(array_map('intval', $calendar->working_days ?? [])),
                'archived' => $calendar->archived_at?->toIso8601String(),
                'ex' => $exceptions,
            ],
            'tasks' => $tasks,
            'deps' => $deps,
        ];

        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }

    /**
     * Build a non-persistent scheduling preview comparing current task dates
     * against calculated earliest start/finish dates. Completed tasks are never mutated.
     */
    public function preview(Project $project, ProjectScheduleSetting $settings, WorkingCalendar $calendar, ?string $anchorStart = null): array
    {
        $fingerprint = $this->computeFingerprint($project, $settings, $calendar);
        $cpm = $this->criticalPathService->calculate($project, $calendar, $anchorStart);
        $tasks = Task::forWorkspace($project->workspace_id)
            ->where('project_id', $project->id)
            ->whereNull('archived_at')
            ->with('status:id,category')
            ->get()
            ->keyBy('id');

        $changes = [];
        foreach ($cpm['items'] as $taskId => $item) {
            $task = $tasks->get($taskId);
            if (! $task) {
                continue;
            }
            $isCompleted = $task->completed_at !== null
                || ($task->status?->category?->value ?? $task->status?->category) === TaskStatusCategory::COMPLETED->value;

            if ($isCompleted) {
                continue;
            }

            $proposedStart = $item['earliest_start'];
            $proposedFinish = $item['earliest_finish'];
            $currentStart = $task->start_date?->toDateString();
            $currentFinish = $task->due_date?->toDateString();

            if ($currentStart !== $proposedStart || $currentFinish !== $proposedFinish) {
                $changes[] = [
                    'task_id' => $task->id,
                    'task_code' => $task->task_code,
                    'title' => $task->title,
                    'scheduling_mode' => $task->scheduling_mode instanceof SchedulingMode
                        ? $task->scheduling_mode->value
                        : (string) $task->scheduling_mode,
                    'current_start' => $currentStart,
                    'current_finish' => $currentFinish,
                    'proposed_start' => $proposedStart,
                    'proposed_finish' => $proposedFinish,
                    'duration_days' => $item['duration_days'],
                    'is_critical' => $item['is_critical'],
                ];
            }
        }

        return [
            'schedule_version' => (int) $settings->schedule_version,
            'state_fingerprint' => $fingerprint,
            'calculated_start' => $cpm['calculated_start'],
            'calculated_finish' => $cpm['calculated_finish'],
            'critical_task_ids' => $cpm['critical_task_ids'],
            'unscheduled_task_ids' => $cpm['unscheduled_task_ids'],
            'proposed_changes' => $changes,
            'change_count' => count($changes),
        ];
    }

    /**
     * Atomically apply recalculated dates. Caller MUST hold a DB transaction and
     * lock project + project_schedule_settings rows beforehand.
     */
    public function apply(
        Workspace $workspace,
        Project $project,
        ProjectScheduleSetting $settings,
        WorkingCalendar $calendar,
        int $expectedVersion,
        ?string $anchorStart = null,
        ?string $expectedFingerprint = null,
    ): array {
        if ((int) $settings->schedule_version !== $expectedVersion) {
            abort(409, 'Schedule version conflict. Please refresh the preview before applying.');
        }

        if ($expectedFingerprint !== null) {
            $currentFingerprint = $this->computeFingerprint($project, $settings, $calendar);
            if (! hash_equals($currentFingerprint, $expectedFingerprint)) {
                abort(409, 'Schedule inputs changed since preview was generated. Please refresh the preview before applying.');
            }
        }

        $preview = $this->preview($project, $settings, $calendar, $anchorStart);
        $updatedTaskIds = [];

        foreach ($preview['proposed_changes'] as $change) {
            $task = Task::forWorkspace($workspace->id)
                ->where('project_id', $project->id)
                ->whereNull('archived_at')
                ->lockForUpdate()
                ->find($change['task_id']);

            if (! $task) {
                continue;
            }

            $task->start_date = $change['proposed_start'];
            $task->due_date = $change['proposed_finish'];
            if ($task->duration_days === null) {
                $task->duration_days = $change['duration_days'];
            }
            $task->version = ((int) $task->version) + 1;
            $task->save();
            $updatedTaskIds[] = $task->id;
        }

        $settings->schedule_version = ((int) $settings->schedule_version) + 1;
        $settings->save();

        SecurityAudit::record(
            $workspace,
            'schedule.applied',
            $project->id,
            ['schedule_version' => $expectedVersion],
            [
                'schedule_version' => (int) $settings->schedule_version,
                'updated_task_count' => count($updatedTaskIds),
            ],
            ['project_id' => $project->id],
        );

        OutboxService::record(
            $workspace,
            'schedule.applied',
            $project->id,
            [
                'project_id' => $project->id,
                'schedule_version' => (int) $settings->schedule_version,
                'updated_task_ids' => $updatedTaskIds,
            ],
            $project->id,
        );

        return [
            'schedule_version' => (int) $settings->schedule_version,
            'updated_task_count' => count($updatedTaskIds),
            'updated_task_ids' => $updatedTaskIds,
            'calculated_start' => $preview['calculated_start'],
            'calculated_finish' => $preview['calculated_finish'],
        ];
    }

    /**
     * Detect schedule conflicts without exposing unauthorized cross-project details.
     */
    public function detectConflicts(
        Workspace $workspace,
        Project $project,
        WorkingCalendar $calendar,
        bool $canViewCrew = false,
    ): array {
        $workingDays = array_values(array_unique(array_map('intval', $calendar->working_days ?? [1, 2, 3, 4, 5])));
        $exceptionMap = $this->calendarService->buildExceptionMap($calendar);
        $tz = $calendar->timezone ?: 'Asia/Jakarta';

        $tasks = Task::forWorkspace($workspace->id)
            ->where('project_id', $project->id)
            ->whereNull('archived_at')
            ->with('status:id,category')
            ->get()
            ->keyBy('id');

        $conflicts = [];

        // 1. Dependency violations (FS: predecessor due_date >= successor start_date)
        $deps = TaskDependency::forWorkspace($workspace->id)
            ->where('project_id', $project->id)
            ->get();

        foreach ($deps as $dep) {
            $pred = $tasks->get($dep->depends_on_task_id);
            $succ = $tasks->get($dep->task_id);
            if (! $pred || ! $succ || ! $pred->due_date || ! $succ->start_date) {
                continue;
            }
            if ($succ->start_date->lte($pred->due_date)) {
                $conflicts[] = [
                    'type' => 'dependency_violation',
                    'severity' => 'high',
                    'task_id' => $succ->id,
                    'task_code' => $succ->task_code,
                    'related_task_id' => $pred->id,
                    'related_task_code' => $pred->task_code,
                    'message' => sprintf('%s starts on %s before %s finishes on %s.', $succ->task_code, $succ->start_date->toDateString(), $pred->task_code, $pred->due_date->toDateString()),
                ];
            }
        }

        // 2. Non-working day scheduling alerts
        foreach ($tasks as $task) {
            $isCompleted = $task->completed_at !== null
                || ($task->status?->category?->value ?? $task->status?->category) === TaskStatusCategory::COMPLETED->value;
            if ($isCompleted) {
                continue;
            }
            if ($task->start_date) {
                $s = CarbonImmutable::parse($task->start_date->toDateString(), $tz)->startOfDay();
                if (! $this->calendarService->isWorkingDay($s, $workingDays, $exceptionMap)) {
                    $conflicts[] = [
                        'type' => 'non_working_start',
                        'severity' => 'low',
                        'task_id' => $task->id,
                        'task_code' => $task->task_code,
                        'date' => $s->toDateString(),
                        'message' => sprintf('%s starts on a non-working day (%s).', $task->task_code, $s->toDateString()),
                    ];
                }
            }
            if ($task->due_date) {
                $d = CarbonImmutable::parse($task->due_date->toDateString(), $tz)->startOfDay();
                if (! $this->calendarService->isWorkingDay($d, $workingDays, $exceptionMap)) {
                    $conflicts[] = [
                        'type' => 'non_working_finish',
                        'severity' => 'low',
                        'task_id' => $task->id,
                        'task_code' => $task->task_code,
                        'date' => $d->toDateString(),
                        'message' => sprintf('%s finishes on a non-working day (%s).', $task->task_code, $d->toDateString()),
                    ];
                }
            }
        }

        // 3. Crew unavailability & cross-project overlap checks (privacy-safe)
        if ($canViewCrew) {
            $assignees = TaskAssignee::forWorkspace($workspace->id)
                ->whereNotNull('crew_assignment_id')
                ->whereIn('task_id', $tasks->keys())
                ->with('crewAssignment.crewProfile:id,display_name')
                ->get();

            foreach ($assignees as $assignee) {
                $task = $tasks->get($assignee->task_id);
                $crewProfileId = $assignee->crewAssignment?->crew_profile_id;
                if (! $task || ! $crewProfileId || ! $task->start_date || ! $task->due_date) {
                    continue;
                }

                $unavail = CrewAvailability::forWorkspace($workspace->id)
                    ->where('crew_profile_id', $crewProfileId)
                    ->where('status', 'unavailable')
                    ->whereDate('starts_on', '<=', $task->due_date->toDateString())
                    ->whereDate('ends_on', '>=', $task->start_date->toDateString())
                    ->first();

                if ($unavail) {
                    $conflicts[] = [
                        'type' => 'crew_unavailable',
                        'severity' => 'medium',
                        'task_id' => $task->id,
                        'task_code' => $task->task_code,
                        'crew_profile_id' => $crewProfileId,
                        'crew_name' => $assignee->crewAssignment?->crewProfile?->display_name ?? 'Crew',
                        'date_range' => [$unavail->starts_on->toDateString(), $unavail->ends_on->toDateString()],
                        'message' => sprintf('Assigned crew %s is marked unavailable during %s.', $assignee->crewAssignment?->crewProfile?->display_name ?? 'Crew', $task->task_code),
                    ];
                }

                // Check overlapping confirmed assignments in OTHER projects WITHOUT leaking their titles
                $hasOtherOverlap = CrewAssignment::forWorkspace($workspace->id)
                    ->where('crew_profile_id', $crewProfileId)
                    ->where('project_id', '!=', $project->id)
                    ->where('status', 'confirmed')
                    ->whereNotNull('start_date')
                    ->whereNotNull('end_date')
                    ->whereDate('start_date', '<=', $task->due_date->toDateString())
                    ->whereDate('end_date', '>=', $task->start_date->toDateString())
                    ->exists();

                if ($hasOtherOverlap) {
                    $conflicts[] = [
                        'type' => 'crew_other_commitment',
                        'severity' => 'medium',
                        'task_id' => $task->id,
                        'task_code' => $task->task_code,
                        'crew_profile_id' => $crewProfileId,
                        'crew_name' => $assignee->crewAssignment?->crewProfile?->display_name ?? 'Crew',
                        'message' => sprintf('%s has another confirmed commitment overlapping %s.', $assignee->crewAssignment?->crewProfile?->display_name ?? 'Crew', $task->task_code),
                    ];
                }
            }
        }

        return [
            'count' => count($conflicts),
            'conflicts' => $conflicts,
        ];
    }

    public function createBaseline(
        Workspace $workspace,
        Project $project,
        ProjectScheduleSetting $settings,
        WorkingCalendar $calendar,
        string $name,
        ?string $description,
        int $actorId,
    ): ScheduleBaseline {
        $cpm = $this->criticalPathService->calculate($project, $calendar);

        $baseline = new ScheduleBaseline;
        $baseline->forceFill([
            'id' => Str::uuid7()->toString(),
            'workspace_id' => $workspace->id,
            'project_id' => $project->id,
            'name' => $name,
            'description' => $description,
            'schedule_version' => (int) $settings->schedule_version,
            'calculated_finish' => $cpm['calculated_finish'],
            'calendar_snapshot' => [
                'id' => $calendar->id,
                'name' => $calendar->name,
                'timezone' => $calendar->timezone,
                'working_days' => $calendar->working_days,
            ],
            'created_by' => $actorId,
        ])->save();

        $tasks = Task::forWorkspace($workspace->id)
            ->where('project_id', $project->id)
            ->whereNull('archived_at')
            ->orderBy('task_number')
            ->get();

        foreach ($tasks as $task) {
            $item = new ScheduleBaselineItem;
            $item->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $workspace->id,
                'project_id' => $project->id,
                'baseline_id' => $baseline->id,
                'task_id' => $task->id,
                'task_code' => $task->task_code,
                'title' => $task->title,
                'planned_start' => $task->start_date?->toDateString(),
                'planned_finish' => $task->due_date?->toDateString(),
                'duration_days' => $task->duration_days,
            ])->save();
        }

        SecurityAudit::record(
            $workspace,
            'baseline.created',
            $baseline->id,
            [],
            ['name' => $baseline->name, 'schedule_version' => (int) $baseline->schedule_version],
            ['project_id' => $project->id],
        );

        OutboxService::record(
            $workspace,
            'baseline.created',
            $baseline->id,
            ['project_id' => $project->id, 'baseline_id' => $baseline->id],
            $project->id,
        );

        return $baseline->load('items');
    }

    public function calculateVariance(Project $project, ScheduleBaseline $baseline, WorkingCalendar $calendar): array
    {
        $workingDays = array_values(array_unique(array_map('intval', $calendar->working_days ?? [1, 2, 3, 4, 5])));
        $exceptionMap = $this->calendarService->buildExceptionMap($calendar);
        $tz = $calendar->timezone ?: 'Asia/Jakarta';

        $baseline->loadMissing('items');
        $tasks = Task::forWorkspace($project->workspace_id)
            ->where('project_id', $project->id)
            ->whereIn('id', $baseline->items->pluck('task_id'))
            ->get()
            ->keyBy('id');

        $rows = [];
        $delayedCount = 0;
        $aheadCount = 0;
        $onTrackCount = 0;

        foreach ($baseline->items as $item) {
            $task = $tasks->get($item->task_id);
            $baseStart = $item->planned_start?->toDateString();
            $baseFinish = $item->planned_finish?->toDateString();
            $currStart = $task?->start_date?->toDateString();
            $currFinish = $task?->due_date?->toDateString();

            $finishVarianceDays = null;
            if ($baseFinish && $currFinish) {
                $b = CarbonImmutable::parse($baseFinish, $tz)->startOfDay();
                $c = CarbonImmutable::parse($currFinish, $tz)->startOfDay();
                if ($c->equalTo($b)) {
                    $finishVarianceDays = 0;
                    $onTrackCount++;
                } elseif ($c->gt($b)) {
                    $finishVarianceDays = $this->calendarService->countWorkingDays($b->addDay(), $c, $workingDays, $exceptionMap);
                    $delayedCount++;
                } else {
                    $finishVarianceDays = -$this->calendarService->countWorkingDays($c->addDay(), $b, $workingDays, $exceptionMap);
                    $aheadCount++;
                }
            }

            $rows[] = [
                'task_id' => $item->task_id,
                'task_code' => $item->task_code,
                'title' => $task?->title ?? $item->title,
                'baseline_start' => $baseStart,
                'baseline_finish' => $baseFinish,
                'current_start' => $currStart,
                'current_finish' => $currFinish,
                'finish_variance_days' => $finishVarianceDays,
                'is_archived' => $task?->archived_at !== null,
            ];
        }

        return [
            'baseline' => [
                'id' => $baseline->id,
                'name' => $baseline->name,
                'schedule_version' => (int) $baseline->schedule_version,
                'calculated_finish' => $baseline->calculated_finish?->toDateString(),
                'created_at' => $baseline->created_at?->toIso8601String(),
            ],
            'summary' => [
                'total' => count($rows),
                'delayed' => $delayedCount,
                'ahead' => $aheadCount,
                'on_track' => $onTrackCount,
            ],
            'items' => $rows,
        ];
    }
}
