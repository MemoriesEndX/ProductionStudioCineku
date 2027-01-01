<?php

namespace App\Http\Controllers;

use App\Enums\SchedulingMode;
use App\Http\Controllers\Concerns\ResolvesProject;
use App\Models\ProductionPhase;
use App\Models\ProjectMilestone;
use App\Models\ProjectScheduleSetting;
use App\Models\ScheduleBaseline;
use App\Models\Task;
use App\Models\TaskDependency;
use App\Models\WorkingCalendar;
use App\Services\Scheduling\CriticalPathService;
use App\Services\Scheduling\ScheduleService;
use App\Services\Scheduling\WorkingCalendarService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ScheduleController
{
    use ResolvesProject;

    public function __construct(
        private TenantContext $c,
        private WorkingCalendarService $calendarService,
        private CriticalPathService $criticalPathService,
        private ScheduleService $scheduleService,
    ) {}

    public function timeline(Request $r, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'schedules.view']);

        $settings = $this->calendarService->ensureProjectSettings($this->c->workspace, $project, (int) auth()->id());
        $calendar = $settings->workingCalendar;
        $cpm = $this->criticalPathService->calculate($project, $calendar);

        $phases = ProductionPhase::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->orderBy('sort_order')
            ->get(['id', 'code', 'name', 'status', 'start_date', 'end_date', 'sort_order']);

        $milestones = ProjectMilestone::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->orderBy('due_date')
            ->get(['id', 'title', 'due_date', 'status', 'production_phase_id']);

        $tasks = Task::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->whereNull('archived_at')
            ->with(['status:id,name,color,category', 'department:id,name,color'])
            ->orderBy('task_number')
            ->get();

        $deps = TaskDependency::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->get(['id', 'task_id', 'depends_on_task_id']);

        $canViewCrew = Gate::allows('perform', [$this->c->workspace, 'crew.view']);
        $conflicts = $this->scheduleService->detectConflicts($this->c->workspace, $project, $calendar, $canViewCrew);

        return response()->json([
            'data' => [
                'project' => [
                    'id' => $project->id,
                    'title' => $project->title,
                    'project_code' => $project->project_code,
                    'start_date' => $project->start_date?->toDateString(),
                    'target_completion_date' => $project->target_completion_date?->toDateString(),
                    'archived_at' => $project->archived_at?->toIso8601String(),
                ],
                'settings' => [
                    'schedule_version' => (int) $settings->schedule_version,
                    'default_mode' => $settings->default_mode instanceof SchedulingMode ? $settings->default_mode->value : (string) $settings->default_mode,
                    'working_calendar_id' => $settings->working_calendar_id,
                    'enforce_project_bounds' => (bool) $settings->enforce_project_bounds,
                ],
                'calendar' => [
                    'id' => $calendar->id,
                    'name' => $calendar->name,
                    'timezone' => $calendar->timezone,
                    'working_days' => array_values(array_map('intval', $calendar->working_days ?? [])),
                ],
                'summary' => [
                    'calculated_start' => $cpm['calculated_start'],
                    'calculated_finish' => $cpm['calculated_finish'],
                    'critical_count' => count($cpm['critical_task_ids']),
                    'unscheduled_count' => count($cpm['unscheduled_task_ids']),
                    'conflict_count' => $conflicts['count'],
                ],
                'phases' => $phases->map(fn ($p) => [
                    'id' => $p->id,
                    'code' => $p->code,
                    'name' => $p->name,
                    'status' => $p->status?->value ?? $p->status,
                    'start_date' => $p->start_date?->toDateString(),
                    'end_date' => $p->end_date?->toDateString(),
                    'sort_order' => (int) $p->sort_order,
                ])->values(),
                'milestones' => $milestones->map(fn ($m) => [
                    'id' => $m->id,
                    'title' => $m->title,
                    'due_date' => $m->due_date?->toDateString(),
                    'status' => $m->status?->value ?? $m->status,
                    'production_phase_id' => $m->production_phase_id,
                ])->values(),
                'tasks' => $tasks->map(function (Task $t) use ($cpm) {
                    $c = $cpm['items'][$t->id] ?? null;

                    return [
                        'id' => $t->id,
                        'task_code' => $t->task_code,
                        'title' => $t->title,
                        'production_phase_id' => $t->production_phase_id,
                        'department_id' => $t->department_id,
                        'department_name' => $t->department?->name,
                        'status_id' => $t->status_id,
                        'status_name' => $t->status?->name,
                        'status_color' => $t->status?->color,
                        'status_category' => $t->status?->category?->value ?? $t->status?->category,
                        'priority' => $t->priority?->value ?? $t->priority,
                        'scheduling_mode' => $t->scheduling_mode instanceof SchedulingMode ? $t->scheduling_mode->value : (string) $t->scheduling_mode,
                        'duration_days' => $t->duration_days,
                        'is_milestone' => (bool) $t->is_milestone,
                        'start_date' => $t->start_date?->toDateString(),
                        'due_date' => $t->due_date?->toDateString(),
                        'completed_at' => $t->completed_at?->toIso8601String(),
                        'version' => (int) $t->version,
                        'cpm' => $c ? [
                            'earliest_start' => $c['earliest_start'],
                            'earliest_finish' => $c['earliest_finish'],
                            'latest_start' => $c['latest_start'],
                            'latest_finish' => $c['latest_finish'],
                            'total_float' => $c['total_float'],
                            'is_critical' => $c['is_critical'],
                        ] : null,
                    ];
                })->values(),
                'dependencies' => $deps->values(),
            ],
        ]);
    }

    public function settings(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'schedules.view']);

        $settings = $this->calendarService->ensureProjectSettings($this->c->workspace, $project, (int) auth()->id());

        return response()->json(['data' => [
            'id' => $settings->id,
            'project_id' => $settings->project_id,
            'working_calendar_id' => $settings->working_calendar_id,
            'default_mode' => $settings->default_mode instanceof SchedulingMode ? $settings->default_mode->value : (string) $settings->default_mode,
            'schedule_version' => (int) $settings->schedule_version,
            'enforce_project_bounds' => (bool) $settings->enforce_project_bounds,
        ]]);
    }

    public function updateSettings(Request $r, string $workspace, string $projectId)
    {
        $validated = $r->validate([
            'working_calendar_id' => ['sometimes', 'uuid'],
            'default_mode' => ['sometimes', 'string', Rule::enum(SchedulingMode::class)],
            'enforce_project_bounds' => ['sometimes', 'boolean'],
        ]);

        $settings = DB::transaction(function () use ($projectId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'schedules.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify schedule settings.');

            $settings = $this->calendarService->ensureProjectSettings($this->c->workspace, $project, (int) auth()->id());
            $settings = ProjectScheduleSetting::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($settings->id);

            if (isset($validated['working_calendar_id'])) {
                $cal = WorkingCalendar::forWorkspace($this->c->workspace->id)
                    ->whereNull('archived_at')
                    ->find($validated['working_calendar_id']);
                abort_unless($cal !== null, 422, 'Selected working calendar is invalid or archived.');
                $settings->working_calendar_id = $cal->id;
            }
            if (isset($validated['default_mode'])) {
                $settings->default_mode = $validated['default_mode'];
            }
            if (array_key_exists('enforce_project_bounds', $validated)) {
                $settings->enforce_project_bounds = (bool) $validated['enforce_project_bounds'];
            }

            $settings->save();
            SecurityAudit::record(
                $this->c->workspace,
                'schedule.settings_updated',
                $project->id,
                [],
                [
                    'working_calendar_id' => $settings->working_calendar_id,
                    'default_mode' => $settings->default_mode instanceof SchedulingMode ? $settings->default_mode->value : (string) $settings->default_mode,
                    'enforce_project_bounds' => (bool) $settings->enforce_project_bounds,
                ],
                ['project_id' => $project->id],
            );

            return $settings;
        });

        return response()->json(['data' => [
            'id' => $settings->id,
            'project_id' => $settings->project_id,
            'working_calendar_id' => $settings->working_calendar_id,
            'default_mode' => $settings->default_mode instanceof SchedulingMode ? $settings->default_mode->value : (string) $settings->default_mode,
            'schedule_version' => (int) $settings->schedule_version,
            'enforce_project_bounds' => (bool) $settings->enforce_project_bounds,
        ]]);
    }

    public function criticalPath(Request $r, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'schedules.view']);

        $validated = $r->validate(['anchor_start' => ['nullable', 'date_format:Y-m-d']]);
        $settings = $this->calendarService->ensureProjectSettings($this->c->workspace, $project, (int) auth()->id());

        $cpm = $this->criticalPathService->calculate($project, $settings->workingCalendar, $validated['anchor_start'] ?? null);

        return response()->json(['data' => $cpm + ['items' => array_values($cpm['items'])]]);
    }

    public function conflicts(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'schedules.view']);

        $settings = $this->calendarService->ensureProjectSettings($this->c->workspace, $project, (int) auth()->id());
        $canViewCrew = Gate::allows('perform', [$this->c->workspace, 'crew.view']);

        return response()->json(['data' => $this->scheduleService->detectConflicts($this->c->workspace, $project, $settings->workingCalendar, $canViewCrew)]);
    }

    public function preview(Request $r, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'schedules.manage']);

        $validated = $r->validate(['anchor_start' => ['nullable', 'date_format:Y-m-d']]);
        $settings = $this->calendarService->ensureProjectSettings($this->c->workspace, $project, (int) auth()->id());

        return response()->json(['data' => $this->scheduleService->preview($project, $settings, $settings->workingCalendar, $validated['anchor_start'] ?? null)]);
    }

    public function apply(Request $r, string $workspace, string $projectId)
    {
        $validated = $r->validate([
            'expected_schedule_version' => ['required', 'integer', 'min:1'],
            'expected_fingerprint' => ['nullable', 'string', 'size:64'],
            'anchor_start' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $result = DB::transaction(function () use ($projectId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'schedules.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot apply schedule changes.');

            $settings = $this->calendarService->ensureProjectSettings($this->c->workspace, $project, (int) auth()->id());
            $settings = ProjectScheduleSetting::forWorkspace($this->c->workspace->id)
                ->with('workingCalendar.exceptions')
                ->lockForUpdate()
                ->findOrFail($settings->id);

            return $this->scheduleService->apply(
                $this->c->workspace,
                $project,
                $settings,
                $settings->workingCalendar,
                (int) $validated['expected_schedule_version'],
                $validated['anchor_start'] ?? null,
                $validated['expected_fingerprint'] ?? null,
            );
        });

        return response()->json(['data' => $result]);
    }

    public function baselines(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'schedules.view']);

        $rows = ScheduleBaseline::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->whereNull('archived_at')
            ->withCount('items')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (ScheduleBaseline $b) => [
                'id' => $b->id,
                'name' => $b->name,
                'description' => $b->description,
                'schedule_version' => (int) $b->schedule_version,
                'calculated_finish' => $b->calculated_finish?->toDateString(),
                'items_count' => (int) $b->items_count,
                'created_at' => $b->created_at?->toIso8601String(),
            ]);

        return response()->json(['data' => $rows]);
    }

    public function storeBaseline(Request $r, string $workspace, string $projectId)
    {
        $validated = $r->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $baseline = DB::transaction(function () use ($projectId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'schedules.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot create schedule baselines.');

            $settings = $this->calendarService->ensureProjectSettings($this->c->workspace, $project, (int) auth()->id());

            return $this->scheduleService->createBaseline(
                $this->c->workspace,
                $project,
                $settings,
                $settings->workingCalendar,
                trim($validated['name']),
                $validated['description'] ?? null,
                (int) auth()->id(),
            );
        });

        return response()->json(['data' => [
            'id' => $baseline->id,
            'name' => $baseline->name,
            'description' => $baseline->description,
            'schedule_version' => (int) $baseline->schedule_version,
            'calculated_finish' => $baseline->calculated_finish?->toDateString(),
            'items_count' => $baseline->items->count(),
            'created_at' => $baseline->created_at?->toIso8601String(),
        ]], 201);
    }

    public function showBaseline(string $workspace, string $projectId, string $baselineId)
    {
        abort_unless(Str::isUuid($baselineId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'schedules.view']);

        $baseline = ScheduleBaseline::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->with('items')
            ->findOrFail($baselineId);

        return response()->json(['data' => [
            'id' => $baseline->id,
            'name' => $baseline->name,
            'description' => $baseline->description,
            'schedule_version' => (int) $baseline->schedule_version,
            'calculated_finish' => $baseline->calculated_finish?->toDateString(),
            'calendar_snapshot' => $baseline->calendar_snapshot,
            'items' => $baseline->items->map(fn ($i) => [
                'task_id' => $i->task_id,
                'task_code' => $i->task_code,
                'title' => $i->title,
                'planned_start' => $i->planned_start?->toDateString(),
                'planned_finish' => $i->planned_finish?->toDateString(),
                'duration_days' => $i->duration_days,
            ])->values(),
            'created_at' => $baseline->created_at?->toIso8601String(),
        ]]);
    }

    public function archiveBaseline(string $workspace, string $projectId, string $baselineId)
    {
        abort_unless(Str::isUuid($baselineId), 404);

        DB::transaction(function () use ($projectId, $baselineId) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'schedules.manage']);

            $baseline = ScheduleBaseline::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->lockForUpdate()
                ->findOrFail($baselineId);

            abort_if($baseline->archived_at !== null, 409, 'Baseline is already archived.');
            $baseline->archived_at = now();
            $baseline->archived_by = auth()->id();
            $baseline->save();

            SecurityAudit::record($this->c->workspace, 'baseline.archived', $baseline->id, [], ['archived_at' => $baseline->archived_at->toIso8601String()], ['project_id' => $project->id]);
        });

        return response()->json(['message' => 'Schedule baseline archived.']);
    }

    public function variance(Request $r, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'schedules.view']);

        $validated = $r->validate(['baseline_id' => ['required', 'uuid']]);
        $baseline = ScheduleBaseline::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->whereNull('archived_at')
            ->with('items')
            ->findOrFail($validated['baseline_id']);

        $settings = $this->calendarService->ensureProjectSettings($this->c->workspace, $project, (int) auth()->id());

        return response()->json(['data' => $this->scheduleService->calculateVariance($project, $baseline, $settings->workingCalendar)]);
    }
}
