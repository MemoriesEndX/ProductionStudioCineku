<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesProject;
use App\Models\ContinuityNote;
use App\Models\DailyProductionReport;
use App\Models\ProductionIssue;
use App\Models\Scene;
use App\Models\ShootingDay;
use App\Models\Shot;
use App\Models\ShotExecution;
use App\Models\Take;
use App\Models\Task;
use App\Services\OutboxService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ShootingExecutionController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c) {}

    public function storeExecution(Request $r, string $workspace, string $projectId, string $dayId)
    {
        abort_unless(Str::isUuid($dayId), 404);
        $validated = $r->validate([
            'shot_id' => ['required', 'uuid'],
            'status' => ['nullable', 'string', Rule::in(['pending', 'setting_up', 'shooting', 'completed', 'deferred', 'omitted'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $ex = DB::transaction(function () use ($projectId, $dayId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'shooting.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot record shot executions.');

            $day = ShootingDay::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($dayId);
            abort_if(in_array($day->status, ['wrapped', 'cancelled'], true), 409, 'Wrapped or cancelled shooting days cannot record shot executions without reopening.');
            $shot = Shot::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->whereNull('archived_at')->findOrFail($validated['shot_id']);

            $status = $validated['status'] ?? 'pending';
            $ex = new ShotExecution;
            $ex->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'shooting_day_id' => $day->id,
                'shot_id' => $shot->id,
                'status' => $status,
                'actual_started_at' => in_array($status, ['shooting', 'completed'], true) ? now() : null,
                'actual_completed_at' => $status === 'completed' ? now() : null,
                'next_take_number' => 1,
                'notes' => $validated['notes'] ?? null,
                'created_by' => auth()->id(),
            ])->save();

            SecurityAudit::record($this->c->workspace, 'shot_execution.created', $ex->id, [], [], ['entity_title' => $shot->shot_code]);

            return $ex->load(['shot:id,shot_code,description', 'takes']);
        });

        return response()->json(['data' => $ex], 201);
    }

    public function updateExecution(Request $r, string $workspace, string $projectId, string $executionId)
    {
        abort_unless(Str::isUuid($executionId), 404);
        $validated = $r->validate([
            'status' => ['required', 'string', Rule::in(['pending', 'setting_up', 'shooting', 'completed', 'deferred', 'omitted'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $ex = DB::transaction(function () use ($projectId, $executionId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'shooting.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify shot executions.');

            $ex = ShotExecution::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($executionId);
            $day = ShootingDay::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($ex->shooting_day_id);
            abort_if(in_array($day->status, ['wrapped', 'cancelled'], true), 409, 'Wrapped or cancelled shooting days cannot modify shot executions without reopening.');
            $ex->status = $validated['status'];
            if ($validated['status'] === 'shooting' && ! $ex->actual_started_at) {
                $ex->actual_started_at = now();
            }
            if ($validated['status'] === 'completed') {
                $ex->actual_started_at = $ex->actual_started_at ?: now();
                $ex->actual_completed_at = now();
            }
            if (array_key_exists('notes', $validated)) {
                $ex->notes = $validated['notes'];
            }
            $ex->version = (int) $ex->version + 1;
            $ex->save();

            SecurityAudit::record($this->c->workspace, 'shot_execution.updated', $ex->id, [], [], ['entity_title' => $ex->status]);

            return $ex->load(['shot:id,shot_code,description', 'takes']);
        });

        return response()->json(['data' => $ex]);
    }

    public function storeTake(Request $r, string $workspace, string $projectId, string $executionId)
    {
        abort_unless(Str::isUuid($executionId), 404);
        $validated = $r->validate([
            'camera_identifier' => ['nullable', 'string', 'max:40'],
            'slate_identifier' => ['nullable', 'string', 'max:40'],
            'roll_reference' => ['nullable', 'string', 'max:80'],
            'duration_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'result' => ['nullable', 'string', Rule::in(['pending', 'good', 'no_good', 'hold'])],
            'is_preferred' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $take = DB::transaction(function () use ($projectId, $executionId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'shooting.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot record takes.');

            $ex = ShotExecution::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($executionId);
            $day = ShootingDay::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($ex->shooting_day_id);
            abort_if(in_array($day->status, ['wrapped', 'cancelled'], true), 409, 'Wrapped or cancelled shooting days cannot record takes without reopening.');
            $num = (int) $ex->next_take_number;
            $ex->next_take_number = $num + 1;
            $ex->save();

            $preferred = (bool) ($validated['is_preferred'] ?? false);
            if ($preferred) {
                Take::forWorkspace($this->c->workspace->id)
                    ->where('shot_execution_id', $ex->id)
                    ->where('is_preferred', true)
                    ->update(['is_preferred' => false]);
            }

            $take = new Take;
            $take->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'shot_execution_id' => $ex->id,
                'take_number' => $num,
                'camera_identifier' => $validated['camera_identifier'] ?? null,
                'slate_identifier' => $validated['slate_identifier'] ?? null,
                'roll_reference' => $validated['roll_reference'] ?? null,
                'recorded_at' => now(),
                'duration_seconds' => $validated['duration_seconds'] ?? null,
                'result' => $validated['result'] ?? 'pending',
                'is_preferred' => $preferred,
                'notes' => $validated['notes'] ?? null,
                'recorded_by' => auth()->id(),
            ])->save();

            SecurityAudit::record($this->c->workspace, 'take.created', $take->id, [], [], ['count' => $num]);

            return $take;
        });

        return response()->json(['data' => $take], 201);
    }

    public function selectPreferredTake(string $workspace, string $projectId, string $executionId, string $takeId)
    {
        abort_unless(Str::isUuid($executionId) && Str::isUuid($takeId), 404);
        $take = DB::transaction(function () use ($projectId, $executionId, $takeId) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'shooting.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify takes.');

            $ex = ShotExecution::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($executionId);
            $day = ShootingDay::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($ex->shooting_day_id);
            abort_if(in_array($day->status, ['wrapped', 'cancelled'], true), 409, 'Wrapped or cancelled shooting days cannot modify takes without reopening.');
            Take::forWorkspace($this->c->workspace->id)->where('shot_execution_id', $executionId)->where('is_preferred', true)->update(['is_preferred' => false]);

            $take = Take::forWorkspace($this->c->workspace->id)->where('shot_execution_id', $executionId)->lockForUpdate()->findOrFail($takeId);
            $take->is_preferred = true;
            $take->version = (int) $take->version + 1;
            $take->save();

            SecurityAudit::record($this->c->workspace, 'take.selected', $take->id, [], [], ['count' => (int) $take->take_number]);

            return $take;
        });

        return response()->json(['data' => $take]);
    }

    public function storeContinuityNote(Request $r, string $workspace, string $projectId, string $dayId)
    {
        abort_unless(Str::isUuid($dayId), 404);
        $validated = $r->validate([
            'scene_id' => ['nullable', 'uuid'],
            'shot_execution_id' => ['nullable', 'uuid'],
            'category' => ['nullable', 'string', Rule::in(['wardrobe', 'makeup_hair', 'props', 'blocking', 'performance', 'camera', 'lighting', 'general'])],
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $note = DB::transaction(function () use ($projectId, $dayId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'shooting.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot add continuity notes.');

            $day = ShootingDay::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($dayId);
            if (! empty($validated['scene_id'])) {
                Scene::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($validated['scene_id']);
            }
            if (! empty($validated['shot_execution_id'])) {
                ShotExecution::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($validated['shot_execution_id']);
            }

            $note = new ContinuityNote;
            $note->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'shooting_day_id' => $day->id,
                'scene_id' => $validated['scene_id'] ?? null,
                'shot_execution_id' => $validated['shot_execution_id'] ?? null,
                'category' => $validated['category'] ?? 'general',
                'body' => trim($validated['body']),
                'created_by' => auth()->id(),
            ])->save();

            // Confidentiality: continuity body text excluded from audit logs
            SecurityAudit::record($this->c->workspace, 'continuity_note.created', $note->id, [], [], ['entity_title' => $note->category]);

            return $note;
        });

        return response()->json(['data' => $note], 201);
    }

    public function storeIssue(Request $r, string $workspace, string $projectId, string $dayId)
    {
        abort_unless(Str::isUuid($dayId), 404);
        $validated = $r->validate([
            'task_id' => ['nullable', 'uuid'],
            'category' => ['nullable', 'string', Rule::in(['equipment', 'location', 'weather', 'cast', 'crew', 'schedule', 'continuity', 'safety', 'other'])],
            'severity' => ['nullable', 'string', Rule::in(['low', 'medium', 'high', 'critical'])],
            'description' => ['required', 'string', 'max:2000'],
        ]);

        $issue = DB::transaction(function () use ($projectId, $dayId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'shooting.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot log production issues.');

            $day = ShootingDay::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($dayId);
            if (! empty($validated['task_id'])) {
                Task::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($validated['task_id']);
            }

            $issue = new ProductionIssue;
            $issue->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'shooting_day_id' => $day->id,
                'task_id' => $validated['task_id'] ?? null,
                'category' => $validated['category'] ?? 'other',
                'severity' => $validated['severity'] ?? 'medium',
                'description' => trim($validated['description']),
                'status' => 'open',
                'created_by' => auth()->id(),
            ])->save();

            SecurityAudit::record($this->c->workspace, 'production_issue.created', $issue->id, [], [], ['entity_title' => $issue->category]);

            return $issue;
        });

        return response()->json(['data' => $issue], 201);
    }

    public function finalizeReport(Request $r, string $workspace, string $projectId, string $dayId)
    {
        abort_unless(Str::isUuid($dayId), 404);
        $validated = $r->validate(['notes' => ['nullable', 'string', 'max:2000']]);

        $report = DB::transaction(function () use ($projectId, $dayId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'production_reports.finalize']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot finalize reports.');

            $day = ShootingDay::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->with(['executions.takes', 'issues', 'strips'])
                ->lockForUpdate()
                ->findOrFail($dayId);

            $uniqueCompleted = $day->executions->where('status', 'completed')->pluck('shot_id')->unique()->count();
            $deferred = $day->executions->where('status', 'deferred')->pluck('shot_id')->unique()->count();
            $allTakes = $day->executions->flatMap->takes->whereNull('archived_at');

            $snapshot = [
                'day_number' => (int) $day->day_number,
                'shooting_date' => $day->shooting_date?->toDateString(),
                'timezone' => $day->timezone,
                'planned_strips' => $day->strips->count(),
                'unique_shots_completed' => $uniqueCompleted,
                'shots_deferred' => $deferred,
                'total_takes' => $allTakes->count(),
                'good_takes' => $allTakes->where('result', 'good')->count(),
                'recorded_duration_seconds' => (int) $allTakes->sum('duration_seconds'),
                'unresolved_issues' => $day->issues->whereIn('status', ['open', 'in_progress'])->count(),
                'actual_wrap_at' => $day->actual_wrap_at?->toIso8601String(),
            ];

            $nextRev = ((int) DailyProductionReport::forWorkspace($this->c->workspace->id)->where('shooting_day_id', $day->id)->max('revision_number')) + 1;
            $report = new DailyProductionReport;
            $report->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'shooting_day_id' => $day->id,
                'revision_number' => $nextRev,
                'status' => 'finalized',
                'notes' => $validated['notes'] ?? null,
                'snapshot_json' => $snapshot,
                'finalized_at' => now(),
                'finalized_by' => auth()->id(),
                'created_by' => auth()->id(),
            ])->save();

            SecurityAudit::record($this->c->workspace, 'production_report.finalized', $report->id, [], [], ['entity_title' => "DPR Day {$day->day_number}", 'count' => $nextRev]);
            OutboxService::record($this->c->workspace, 'production_report.finalized', $report->id, ['project_id' => $project->id, 'shooting_day_id' => $day->id, 'report_id' => $report->id], $project->id);

            return $report;
        });

        return response()->json(['data' => $report], 201);
    }

    /**
     * Authoritative shooting progress with strict de-duplication across pickups/reshoots
     * so repeated executions never inflate unique planned shot completion.
     */
    public function progress(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'shooting.view']);

        $wsId = $this->c->workspace->id;
        $plannedShots = Shot::forWorkspace($wsId)->where('project_id', $project->id)->whereNull('archived_at')->count();
        $completedUniqueShots = ShotExecution::forWorkspace($wsId)
            ->where('project_id', $project->id)
            ->where('status', 'completed')
            ->distinct('shot_id')
            ->count('shot_id');

        $takesQuery = Take::forWorkspace($wsId)->where('project_id', $project->id)->whereNull('archived_at');
        $totalTakes = (clone $takesQuery)->count();
        $goodTakes = (clone $takesQuery)->where('result', 'good')->count();
        $recordedSeconds = (int) (clone $takesQuery)->sum('duration_seconds');

        $completionPct = $plannedShots > 0
            ? round(($completedUniqueShots / $plannedShots) * 100, 1)
            : null;

        return response()->json(['data' => [
            'shooting_days_total' => ShootingDay::forWorkspace($wsId)->where('project_id', $project->id)->whereNull('archived_at')->count(),
            'shooting_days_wrapped' => ShootingDay::forWorkspace($wsId)->where('project_id', $project->id)->whereNull('archived_at')->where('status', 'wrapped')->count(),
            'planned_shots' => $plannedShots,
            'unique_shots_completed' => $completedUniqueShots,
            'shot_completion_percent' => $completionPct,
            'total_takes' => $totalTakes,
            'good_takes' => $goodTakes,
            'recorded_footage_seconds' => $recordedSeconds,
            'open_issues' => ProductionIssue::forWorkspace($wsId)->where('project_id', $project->id)->whereIn('status', ['open', 'in_progress'])->count(),
        ]]);
    }
}
