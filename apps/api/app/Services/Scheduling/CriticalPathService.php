<?php

namespace App\Services\Scheduling;

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskDependency;
use App\Models\WorkingCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class CriticalPathService
{
    public const MAX_TASKS = 500;

    public function __construct(private WorkingCalendarService $calendarService) {}

    /**
     * Compute deterministic CPM metrics (ES, EF, LS, LF, total_float, is_critical)
     * across active non-archived tasks using Finish-to-Start dependencies and the
     * project's working calendar.
     *
     * Tasks without a usable start_date or duration_days are explicitly listed in
     * `unscheduled_task_ids` instead of having durations invented.
     *
     * @return array{
     *   calculated_start: ?string,
     *   calculated_finish: ?string,
     *   critical_task_ids: array<int, string>,
     *   unscheduled_task_ids: array<int, string>,
     *   items: array<string, array{
     *     task_id: string,
     *     task_code: string,
     *     title: string,
     *     duration_days: int,
     *     is_milestone: bool,
     *     current_start: ?string,
     *     current_finish: ?string,
     *     earliest_start: string,
     *     earliest_finish: string,
     *     latest_start: string,
     *     latest_finish: string,
     *     total_float: int,
     *     is_critical: bool,
     *   }>
     * }
     */
    public function calculate(Project $project, WorkingCalendar $calendar, ?string $anchorStart = null): array
    {
        $workingDays = array_values(array_unique(array_map('intval', $calendar->working_days ?? [1, 2, 3, 4, 5])));
        $exceptionMap = $this->calendarService->buildExceptionMap($calendar);
        $tz = $calendar->timezone ?: 'Asia/Jakarta';

        /** @var Collection<int, Task> $allTasks */
        $allTasks = Task::forWorkspace($project->workspace_id)
            ->where('project_id', $project->id)
            ->whereNull('archived_at')
            ->with('status:id,category,name,color')
            ->orderBy('task_number')
            ->orderBy('id')
            ->limit(self::MAX_TASKS + 1)
            ->get();

        if ($allTasks->count() > self::MAX_TASKS) {
            abort(422, 'Project task graph exceeds scheduling calculation limit.');
        }

        $tasksById = $allTasks->keyBy('id');
        $deps = TaskDependency::forWorkspace($project->workspace_id)
            ->where('project_id', $project->id)
            ->get();

        // Determine schedulable tasks (have explicit start_date + finish/duration, or milestone with start/due)
        $schedulable = [];
        $unscheduledIds = [];
        $durations = [];
        $ownStarts = [];

        foreach ($allTasks as $task) {
            $start = $task->start_date ? CarbonImmutable::parse($task->start_date->toDateString(), $tz)->startOfDay() : null;
            $due = $task->due_date ? CarbonImmutable::parse($task->due_date->toDateString(), $tz)->startOfDay() : null;

            if ($task->is_milestone && ($start || $due)) {
                $msDate = $due ?? $start;
                $schedulable[$task->id] = $task;
                $durations[$task->id] = 0;
                $ownStarts[$task->id] = $msDate;

                continue;
            }

            if ($task->duration_days !== null && $start !== null) {
                $schedulable[$task->id] = $task;
                $durations[$task->id] = (int) $task->duration_days;
                $ownStarts[$task->id] = $start;

                continue;
            }

            if ($start !== null && $due !== null) {
                $computed = $due->lt($start)
                    ? 1
                    : max(1, $this->calendarService->countWorkingDays($start, $due, $workingDays, $exceptionMap));
                $schedulable[$task->id] = $task;
                $durations[$task->id] = $task->duration_days !== null ? (int) $task->duration_days : $computed;
                $ownStarts[$task->id] = $start;

                continue;
            }

            if ($task->duration_days !== null && $anchorStart !== null) {
                $schedulable[$task->id] = $task;
                $durations[$task->id] = (int) $task->duration_days;
                $ownStarts[$task->id] = CarbonImmutable::parse($anchorStart, $tz)->startOfDay();

                continue;
            }

            $unscheduledIds[] = $task->id;
        }

        if (empty($schedulable)) {
            return [
                'calculated_start' => null,
                'calculated_finish' => null,
                'critical_task_ids' => [],
                'unscheduled_task_ids' => $unscheduledIds,
                'items' => [],
            ];
        }

        // Build adjacency lists restricted to active schedulable tasks
        $predecessors = [];
        $successors = [];
        $inDegree = [];

        foreach (array_keys($schedulable) as $id) {
            $predecessors[$id] = [];
            $successors[$id] = [];
            $inDegree[$id] = 0;
        }

        foreach ($deps as $dep) {
            $from = $dep->depends_on_task_id;
            $to = $dep->task_id;
            if (! isset($schedulable[$from], $schedulable[$to]) || $from === $to) {
                continue;
            }
            if (! in_array($from, $predecessors[$to], true)) {
                $predecessors[$to][] = $from;
                $successors[$from][] = $to;
                $inDegree[$to]++;
            }
        }

        // Kahn's topological sort (deterministic tie-breaking by task_number, id)
        $queue = [];
        foreach ($inDegree as $id => $deg) {
            if ($deg === 0) {
                $queue[] = $id;
            }
        }

        $sortIds = function (array &$ids) use ($tasksById): void {
            usort($ids, function (string $a, string $b) use ($tasksById) {
                $na = (int) ($tasksById[$a]->task_number ?? 0);
                $nb = (int) ($tasksById[$b]->task_number ?? 0);

                return $na === $nb ? strcmp($a, $b) : ($na <=> $nb);
            });
        };
        $sortIds($queue);

        $topo = [];
        while (! empty($queue)) {
            $current = array_shift($queue);
            $topo[] = $current;
            $nextBatch = [];
            foreach ($successors[$current] as $succ) {
                $inDegree[$succ]--;
                if ($inDegree[$succ] === 0) {
                    $nextBatch[] = $succ;
                }
            }
            if (! empty($nextBatch)) {
                $queue = array_merge($queue, $nextBatch);
                $sortIds($queue);
            }
        }

        if (count($topo) !== count($schedulable)) {
            abort(422, 'Dependency cycle detected in project schedule graph.');
        }

        // Resolve baseline anchor date
        $anchor = $anchorStart
            ? CarbonImmutable::parse($anchorStart, $tz)->startOfDay()
            : null;

        // Forward pass: ES, EF
        $es = [];
        $ef = [];

        foreach ($topo as $id) {
            $duration = $durations[$id];
            $candidateStart = $ownStarts[$id];
            if ($anchor !== null && $candidateStart->lt($anchor)) {
                $candidateStart = $anchor;
            }

            foreach ($predecessors[$id] as $predId) {
                // Finish-to-Start: successor starts next working day after predecessor finishes
                // For zero-duration milestone predecessor, start on same working day or next
                $predFinish = $ef[$predId];
                $afterPred = $durations[$predId] === 0
                    ? $this->calendarService->nextWorkingDay($predFinish, $workingDays, $exceptionMap)
                    : $this->calendarService->nextWorkingDay($predFinish->addDay(), $workingDays, $exceptionMap);

                if ($afterPred->gt($candidateStart)) {
                    $candidateStart = $afterPred;
                }
            }

            $taskES = $this->calendarService->nextWorkingDay($candidateStart, $workingDays, $exceptionMap);
            $taskEF = $this->calendarService->addWorkingDays($taskES, $duration, $workingDays, $exceptionMap);

            $es[$id] = $taskES;
            $ef[$id] = $taskEF;
        }

        /** @var CarbonImmutable $projectStart */
        $projectStart = collect($es)->sortBy(fn (CarbonImmutable $d) => $d->toDateString())->first();
        /** @var CarbonImmutable $projectFinish */
        $projectFinish = collect($ef)->sortByDesc(fn (CarbonImmutable $d) => $d->toDateString())->first();

        // Backward pass: LS, LF
        $ls = [];
        $lf = [];

        foreach (array_reverse($topo) as $id) {
            $duration = $durations[$id];
            if (empty($successors[$id])) {
                $taskLF = $projectFinish;
            } else {
                $minLF = null;
                foreach ($successors[$id] as $succId) {
                    $succStart = $es[$succId];
                    $boundLF = $duration === 0
                        ? $this->calendarService->prevWorkingDay($succStart, $workingDays, $exceptionMap)
                        : $this->calendarService->prevWorkingDay($succStart->subDay(), $workingDays, $exceptionMap);
                    if ($minLF === null || $boundLF->lt($minLF)) {
                        $minLF = $boundLF;
                    }
                }
                $taskLF = $minLF ?? $projectFinish;
            }

            $taskLS = $this->calendarService->subtractWorkingDays($taskLF, $duration, $workingDays, $exceptionMap);
            $lf[$id] = $taskLF;
            $ls[$id] = $taskLS;
        }

        $items = [];
        $criticalIds = [];

        foreach ($topo as $id) {
            $task = $schedulable[$id];
            $float = 0;
            if ($lf[$id]->gt($ef[$id])) {
                $float = max(0, $this->calendarService->countWorkingDays($ef[$id]->addDay(), $lf[$id], $workingDays, $exceptionMap));
            } elseif ($lf[$id]->lt($ef[$id])) {
                $float = -max(1, $this->calendarService->countWorkingDays($lf[$id]->addDay(), $ef[$id], $workingDays, $exceptionMap));
            }

            $isCritical = $float === 0;
            if ($isCritical) {
                $criticalIds[] = $id;
            }

            $items[$id] = [
                'task_id' => $id,
                'task_code' => $task->task_code,
                'title' => $task->title,
                'duration_days' => $durations[$id],
                'is_milestone' => (bool) $task->is_milestone,
                'current_start' => $task->start_date?->toDateString(),
                'current_finish' => $task->due_date?->toDateString(),
                'earliest_start' => $es[$id]->toDateString(),
                'earliest_finish' => $ef[$id]->toDateString(),
                'latest_start' => $ls[$id]->toDateString(),
                'latest_finish' => $lf[$id]->toDateString(),
                'total_float' => $float,
                'is_critical' => $isCritical,
            ];
        }

        return [
            'calculated_start' => $projectStart->toDateString(),
            'calculated_finish' => $projectFinish->toDateString(),
            'critical_task_ids' => $criticalIds,
            'unscheduled_task_ids' => $unscheduledIds,
            'items' => $items,
        ];
    }
}
