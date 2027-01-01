<?php

namespace App\Http\Controllers;

use App\Enums\CalendarEventCategory;
use App\Enums\CalendarEventStatus;
use App\Http\Controllers\Concerns\ResolvesProject;
use App\Models\ProductionCalendarEvent;
use App\Models\ProductionPhase;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\Task;
use App\Services\OutboxService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductionCalendarController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c) {}

    /**
     * Unified bounded calendar feed returning authorized tasks, milestones,
     * phases, and production calendar events within [start, end].
     */
    public function index(Request $r)
    {
        Gate::authorize('perform', [$this->c->workspace, 'schedules.view']);

        $validated = $r->validate([
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start'],
            'project_id' => ['nullable', 'uuid'],
        ]);

        $tz = $this->c->workspace->timezone ?: 'Asia/Jakarta';
        $rangeStart = CarbonImmutable::parse($validated['start'], $tz)->startOfDay();
        $rangeEnd = CarbonImmutable::parse($validated['end'], $tz)->endOfDay();

        abort_if($rangeStart->diffInDays($rangeEnd) > 120, 422, 'Calendar date range cannot exceed 120 days.');

        $wsId = $this->c->workspace->id;
        $userId = (int) auth()->id();
        $isOwner = $this->c->workspace->owner_id === $userId;
        $canViewProjects = Gate::allows('perform', [$this->c->workspace, 'projects.view']);

        $visibleProjectIds = $canViewProjects
            ? Project::forWorkspace($wsId)
                ->whereNull('archived_at')
                ->when(! $isOwner, function ($q) {
                    $q->where(function ($sub) {
                        $sub->where('visibility', '!=', 'restricted')
                            ->orWhereHas('members', fn ($m) => $m->where('workspace_member_id', $this->c->member->id));
                    });
                })
                ->when(! empty($validated['project_id']), fn ($q) => $q->where('id', $validated['project_id']))
                ->pluck('id')
            : collect();

        $events = ProductionCalendarEvent::forWorkspace($wsId)
            ->whereNull('archived_at')
            ->where(function ($q) use ($visibleProjectIds) {
                $q->whereNull('project_id')->orWhereIn('project_id', $visibleProjectIds);
            })
            ->where('starts_at', '<=', $rangeEnd->utc())
            ->where('ends_at', '>=', $rangeStart->utc())
            ->with('project:id,title,project_code')
            ->orderBy('starts_at')
            ->get()
            ->map(fn (ProductionCalendarEvent $e) => $this->formatEvent($e))
            ->values();

        $tasks = Task::forWorkspace($wsId)
            ->whereIn('project_id', $visibleProjectIds)
            ->whereNull('archived_at')
            ->whereNotNull('due_date')
            ->where(function ($q) use ($validated) {
                $q->where(function ($sub) use ($validated) {
                    $sub->whereNotNull('start_date')
                        ->whereDate('start_date', '<=', $validated['end'])
                        ->whereDate('due_date', '>=', $validated['start']);
                })->orWhere(function ($sub) use ($validated) {
                    $sub->whereNull('start_date')
                        ->whereDate('due_date', '>=', $validated['start'])
                        ->whereDate('due_date', '<=', $validated['end']);
                });
            })
            ->with(['project:id,title,project_code', 'status:id,name,color,category'])
            ->orderBy('due_date')
            ->limit(200)
            ->get()
            ->map(fn (Task $t) => [
                'id' => $t->id,
                'project_id' => $t->project_id,
                'project_code' => $t->project?->project_code,
                'task_code' => $t->task_code,
                'title' => $t->title,
                'start_date' => $t->start_date?->toDateString() ?? $t->due_date?->toDateString(),
                'due_date' => $t->due_date?->toDateString(),
                'is_milestone' => (bool) $t->is_milestone,
                'completed_at' => $t->completed_at?->toIso8601String(),
                'status_color' => $t->status?->color,
                'status_category' => $t->status?->category?->value ?? $t->status?->category,
            ])
            ->values();

        $milestones = ProjectMilestone::forWorkspace($wsId)
            ->whereIn('project_id', $visibleProjectIds)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '>=', $validated['start'])
            ->whereDate('due_date', '<=', $validated['end'])
            ->with('project:id,title,project_code')
            ->orderBy('due_date')
            ->limit(100)
            ->get()
            ->map(fn (ProjectMilestone $m) => [
                'id' => $m->id,
                'project_id' => $m->project_id,
                'project_code' => $m->project?->project_code,
                'title' => $m->title,
                'due_date' => $m->due_date?->toDateString(),
                'status' => $m->status?->value ?? $m->status,
            ])
            ->values();

        return response()->json([
            'data' => [
                'range' => ['start' => $validated['start'], 'end' => $validated['end'], 'timezone' => $tz],
                'events' => $events,
                'tasks' => $tasks,
                'milestones' => $milestones,
            ],
        ]);
    }

    public function store(Request $r)
    {
        $validated = $r->validate([
            'project_id' => ['nullable', 'uuid'],
            'production_phase_id' => ['nullable', 'uuid'],
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category' => ['nullable', 'string', Rule::enum(CalendarEventCategory::class)],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'is_all_day' => ['nullable', 'boolean'],
            'timezone' => ['nullable', 'string', 'timezone:all'],
            'location' => ['nullable', 'string', 'max:240'],
            'status' => ['nullable', 'string', Rule::enum(CalendarEventStatus::class)],
        ]);

        $event = DB::transaction(function () use ($validated) {
            Gate::authorize('perform', [$this->c->workspace, 'schedules.manage']);

            $projectId = $validated['project_id'] ?? null;
            if ($projectId) {
                $project = $this->resolveProject($this->c, $projectId, true);
                Gate::authorize('view', $project);
                abort_if($project->archived_at !== null, 409, 'Cannot add calendar events to an archived project.');
            }

            $phaseId = $validated['production_phase_id'] ?? null;
            if ($phaseId) {
                abort_unless($projectId !== null, 422, 'Phase requires a project.');
                $exists = ProductionPhase::forWorkspace($this->c->workspace->id)
                    ->where('project_id', $projectId)
                    ->where('id', $phaseId)
                    ->exists();
                abort_unless($exists, 422, 'Production phase does not belong to this project.');
            }

            $tz = $validated['timezone'] ?? ($this->c->workspace->timezone ?: 'Asia/Jakarta');
            $event = new ProductionCalendarEvent;
            $event->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $projectId,
                'production_phase_id' => $phaseId,
                'title' => trim($validated['title']),
                'description' => $validated['description'] ?? null,
                'category' => $validated['category'] ?? CalendarEventCategory::MEETING->value,
                'starts_at' => CarbonImmutable::parse($validated['starts_at'])->utc(),
                'ends_at' => CarbonImmutable::parse($validated['ends_at'])->utc(),
                'is_all_day' => (bool) ($validated['is_all_day'] ?? false),
                'timezone' => $tz,
                'location' => $validated['location'] ?? null,
                'status' => $validated['status'] ?? CalendarEventStatus::SCHEDULED->value,
                'created_by' => auth()->id(),
            ])->save();

            SecurityAudit::record(
                $this->c->workspace,
                'calendar.event_created',
                $event->id,
                [],
                ['title' => $event->title, 'starts_at' => $event->starts_at->toIso8601String()],
                ['project_id' => $event->project_id],
            );

            OutboxService::record(
                $this->c->workspace,
                'calendar.event_created',
                $event->id,
                ['event_id' => $event->id, 'project_id' => $event->project_id],
                $event->project_id,
            );

            return $event->load('project:id,title,project_code');
        });

        return response()->json(['data' => $this->formatEvent($event)], 201);
    }

    public function update(Request $r, string $workspace, string $eventId)
    {
        abort_unless(Str::isUuid($eventId), 404);

        $validated = $r->validate([
            'title' => ['sometimes', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category' => ['sometimes', 'string', Rule::enum(CalendarEventCategory::class)],
            'starts_at' => ['sometimes', 'date'],
            'ends_at' => ['sometimes', 'date'],
            'is_all_day' => ['sometimes', 'boolean'],
            'timezone' => ['sometimes', 'string', 'timezone:all'],
            'location' => ['nullable', 'string', 'max:240'],
            'status' => ['sometimes', 'string', Rule::enum(CalendarEventStatus::class)],
        ]);

        $event = DB::transaction(function () use ($eventId, $validated) {
            Gate::authorize('perform', [$this->c->workspace, 'schedules.manage']);

            $event = ProductionCalendarEvent::forWorkspace($this->c->workspace->id)
                ->lockForUpdate()
                ->findOrFail($eventId);

            abort_if($event->archived_at !== null, 409, 'Archived calendar events cannot be edited.');
            if ($event->project_id) {
                $project = $this->resolveProject($this->c, $event->project_id);
                Gate::authorize('view', $project);
                abort_if($project->archived_at !== null, 409, 'Cannot modify events for an archived project.');
            }

            $newStart = isset($validated['starts_at']) ? CarbonImmutable::parse($validated['starts_at'])->utc() : CarbonImmutable::instance($event->starts_at);
            $newEnd = isset($validated['ends_at']) ? CarbonImmutable::parse($validated['ends_at'])->utc() : CarbonImmutable::instance($event->ends_at);
            abort_unless($newEnd->gt($newStart), 422, 'Event end time must be after start time.');

            $event->fill(array_intersect_key($validated, array_flip(['title', 'description', 'category', 'is_all_day', 'timezone', 'location', 'status'])));
            $event->starts_at = $newStart;
            $event->ends_at = $newEnd;
            $event->save();

            SecurityAudit::record(
                $this->c->workspace,
                'calendar.event_updated',
                $event->id,
                [],
                ['title' => $event->title, 'starts_at' => $event->starts_at->toIso8601String()],
                ['project_id' => $event->project_id],
            );

            return $event->load('project:id,title,project_code');
        });

        return response()->json(['data' => $this->formatEvent($event)]);
    }

    public function archive(string $workspace, string $eventId)
    {
        abort_unless(Str::isUuid($eventId), 404);

        $event = DB::transaction(function () use ($eventId) {
            Gate::authorize('perform', [$this->c->workspace, 'schedules.manage']);

            $event = ProductionCalendarEvent::forWorkspace($this->c->workspace->id)
                ->lockForUpdate()
                ->findOrFail($eventId);

            abort_if($event->archived_at !== null, 409, 'Calendar event is already archived.');
            if ($event->project_id) {
                $project = $this->resolveProject($this->c, $event->project_id, true);
                Gate::authorize('view', $project);
                abort_if($project->archived_at !== null, 409, 'Cannot archive events for an archived project.');
            }
            $event->archived_at = now();
            $event->archived_by = auth()->id();
            $event->save();

            SecurityAudit::record($this->c->workspace, 'calendar.event_archived', $event->id, [], ['archived_at' => $event->archived_at->toIso8601String()]);

            return $event->load('project:id,title,project_code');
        });

        return response()->json(['data' => $this->formatEvent($event)]);
    }

    private function formatEvent(ProductionCalendarEvent $e): array
    {
        return [
            'id' => $e->id,
            'project_id' => $e->project_id,
            'project_code' => $e->project?->project_code,
            'project_title' => $e->project?->title,
            'production_phase_id' => $e->production_phase_id,
            'title' => $e->title,
            'description' => $e->description,
            'category' => $e->category instanceof CalendarEventCategory ? $e->category->value : (string) $e->category,
            'starts_at' => $e->starts_at?->toIso8601String(),
            'ends_at' => $e->ends_at?->toIso8601String(),
            'is_all_day' => (bool) $e->is_all_day,
            'timezone' => $e->timezone,
            'location' => $e->location,
            'status' => $e->status instanceof CalendarEventStatus ? $e->status->value : (string) $e->status,
            'archived_at' => $e->archived_at?->toIso8601String(),
        ];
    }
}
