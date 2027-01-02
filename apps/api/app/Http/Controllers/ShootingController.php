<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesProject;
use App\Models\Character;
use App\Models\CrewProfile;
use App\Models\ProductionLocation;
use App\Models\Scene;
use App\Models\ShootingCallAssignment;
use App\Models\ShootingDay;
use App\Models\ShootingStrip;
use App\Models\ShootingUnit;
use App\Models\Shot;
use App\Services\OutboxService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ShootingController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c) {}

    public function units(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'shooting.view']);

        $existing = ShootingUnit::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->count();
        if ($existing === 0) {
            try {
                $main = new ShootingUnit;
                $main->forceFill([
                    'id' => Str::uuid7()->toString(),
                    'workspace_id' => $this->c->workspace->id,
                    'project_id' => $project->id,
                    'name' => 'Main Unit',
                    'code' => 'MAIN',
                    'unit_type' => 'main',
                    'sort_order' => 10,
                    'created_by' => auth()->id(),
                ])->save();
            } catch (UniqueConstraintViolationException) {
                // Concurrent provisioning safe
            }
        }

        $rows = ShootingUnit::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->whereNull('archived_at')
            ->withCount(['days' => fn ($q) => $q->whereNull('archived_at')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function storeUnit(Request $r, string $workspace, string $projectId)
    {
        $validated = $r->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]+$/'],
            'unit_type' => ['nullable', 'string', Rule::in(['main', 'second', 'additional', 'custom'])],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $unit = DB::transaction(function () use ($projectId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'shooting.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot add shooting units.');

            $code = strtoupper(trim($validated['code']));
            $dup = ShootingUnit::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->where('code', $code)->exists();
            abort_if($dup, 409, 'Shooting unit code already exists.');

            $unit = new ShootingUnit;
            $unit->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'name' => trim($validated['name']),
                'code' => $code,
                'unit_type' => $validated['unit_type'] ?? 'second',
                'description' => $validated['description'] ?? null,
                'sort_order' => 100,
                'created_by' => auth()->id(),
            ])->save();

            SecurityAudit::record($this->c->workspace, 'shooting_unit.created', $unit->id, [], ['title' => $unit->name], ['entity_title' => $unit->code]);

            return $unit;
        });

        return response()->json(['data' => $unit], 201);
    }

    public function days(Request $r, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'shooting.view']);

        $query = ShootingDay::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->with(['unit:id,name,code,unit_type', 'location:id,name,int_ext'])
            ->withCount(['strips', 'callAssignments', 'executions', 'issues'])
            ->orderBy('shooting_date')
            ->orderBy('day_number');

        if (! $r->boolean('archived')) {
            $query->whereNull('archived_at');
        }
        if ($r->filled('unit_id') && Str::isUuid((string) $r->query('unit_id'))) {
            $query->where('shooting_unit_id', $r->query('unit_id'));
        }

        return response()->json(['data' => $query->get()]);
    }

    public function showDay(string $workspace, string $projectId, string $dayId)
    {
        abort_unless(Str::isUuid($dayId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'shooting.view']);

        $day = ShootingDay::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->with([
                'unit:id,name,code,unit_type',
                'location:id,name,int_ext,status',
                'strips.scene:id,scene_number,heading,int_ext,time_of_day',
                'strips.shots:id,shot_code,description,shot_size,status',
                'callAssignments.character:id,name',
                'callSheet.revisions:id,call_sheet_id,revision_number,status,timezone,published_at',
                'executions.shot:id,shot_code,description,scene_id',
                'executions.takes',
                'continuityNotes',
                'issues',
                'reports',
            ])
            ->findOrFail($dayId);

        return response()->json(['data' => $day]);
    }

    public function storeDay(Request $r, string $workspace, string $projectId)
    {
        $validated = $r->validate([
            'shooting_unit_id' => ['required', 'uuid'],
            'production_location_id' => ['nullable', 'uuid'],
            'shooting_date' => ['required', 'date_format:Y-m-d'],
            'timezone' => ['nullable', 'string', 'timezone:all'],
            'general_call_at' => ['nullable', 'date'],
            'estimated_wrap_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $day = DB::transaction(function () use ($projectId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'shooting.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot add shooting days.');

            $unit = ShootingUnit::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->whereNull('archived_at')
                ->lockForUpdate()
                ->findOrFail($validated['shooting_unit_id']);

            if (! empty($validated['production_location_id'])) {
                ProductionLocation::forWorkspace($this->c->workspace->id)
                    ->where('project_id', $project->id)
                    ->whereNull('archived_at')
                    ->findOrFail($validated['production_location_id']);
            }

            $callAt = isset($validated['general_call_at']) ? CarbonImmutable::parse($validated['general_call_at'])->utc() : null;
            $wrapAt = isset($validated['estimated_wrap_at']) ? CarbonImmutable::parse($validated['estimated_wrap_at'])->utc() : null;
            abort_if($callAt && $wrapAt && ! $wrapAt->gt($callAt), 422, 'Estimated wrap time must be after general call time.');

            $nextNum = ((int) ShootingDay::forWorkspace($this->c->workspace->id)->where('shooting_unit_id', $unit->id)->max('day_number')) + 1;

            $day = new ShootingDay;
            $day->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'shooting_unit_id' => $unit->id,
                'production_location_id' => $validated['production_location_id'] ?? null,
                'day_number' => $nextNum,
                'shooting_date' => $validated['shooting_date'],
                'timezone' => $validated['timezone'] ?? ($this->c->workspace->timezone ?: 'Asia/Jakarta'),
                'general_call_at' => $callAt,
                'estimated_wrap_at' => $wrapAt,
                'notes' => $validated['notes'] ?? null,
                'status' => 'draft',
                'version' => 1,
                'created_by' => auth()->id(),
            ])->save();

            SecurityAudit::record($this->c->workspace, 'shooting_day.created', $day->id, [], [], ['entity_title' => "Day {$nextNum}", 'count' => $nextNum]);
            OutboxService::record($this->c->workspace, 'shooting_day.created', $day->id, ['project_id' => $project->id, 'shooting_day_id' => $day->id], $project->id);

            return $day->load(['unit:id,name,code,unit_type', 'location:id,name,int_ext']);
        });

        return response()->json(['data' => $day], 201);
    }

    public function transitionDay(Request $r, string $workspace, string $projectId, string $dayId)
    {
        abort_unless(Str::isUuid($dayId), 404);
        $validated = $r->validate([
            'status' => ['required', 'string', Rule::in(['draft', 'scheduled', 'confirmed', 'in_progress', 'wrapped', 'cancelled'])],
            'reason' => ['nullable', 'string', 'max:500'],
            'actual_first_shot_at' => ['nullable', 'date'],
            'actual_wrap_at' => ['nullable', 'date'],
        ]);

        $day = DB::transaction(function () use ($projectId, $dayId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'shooting.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot transition shooting days.');

            $day = ShootingDay::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($dayId);
            if ($day->status === 'wrapped' && $validated['status'] !== 'wrapped') {
                Gate::authorize('perform', [$this->c->workspace, 'shooting.reopen']);
                abort_if(empty(trim((string) ($validated['reason'] ?? ''))), 422, 'Reopening a wrapped shooting day requires a reason.');
            }

            $day->status = $validated['status'];
            if (isset($validated['actual_first_shot_at'])) {
                $day->actual_first_shot_at = CarbonImmutable::parse($validated['actual_first_shot_at'])->utc();
            }
            if (isset($validated['actual_wrap_at'])) {
                $day->actual_wrap_at = CarbonImmutable::parse($validated['actual_wrap_at'])->utc();
            }
            if ($validated['status'] === 'wrapped' && ! $day->actual_wrap_at) {
                $day->actual_wrap_at = now();
            }
            $day->version = (int) $day->version + 1;
            $day->save();

            $ev = $validated['status'] === 'wrapped' ? 'shooting_day.wrapped' : 'shooting_day.status_changed';
            SecurityAudit::record($this->c->workspace, $ev, $day->id, [], [], ['entity_title' => "Day {$day->day_number}", 'reason' => $validated['reason'] ?? '']);
            OutboxService::record($this->c->workspace, $ev, $day->id, ['project_id' => $project->id, 'shooting_day_id' => $day->id, 'status' => $day->status], $project->id);

            return $day;
        });

        return response()->json(['data' => $day]);
    }

    public function storeStrip(Request $r, string $workspace, string $projectId, string $dayId)
    {
        abort_unless(Str::isUuid($dayId), 404);
        $validated = $r->validate([
            'scene_id' => ['nullable', 'uuid'],
            'strip_type' => ['required', 'string', Rule::in(['scene', 'setup', 'meal_break', 'company_move', 'prep', 'wrap'])],
            'label' => ['required', 'string', 'max:200'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'estimated_duration_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'shot_ids' => ['nullable', 'array', 'max:50'],
            'shot_ids.*' => ['uuid', 'distinct'],
        ]);

        $strip = DB::transaction(function () use ($projectId, $dayId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'shooting.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify shooting strips.');

            $day = ShootingDay::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($dayId);
            abort_if(in_array($day->status, ['wrapped', 'cancelled'], true), 409, 'Wrapped or cancelled shooting days cannot be modified without reopening.');
            if (! empty($validated['scene_id'])) {
                Scene::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->whereNull('archived_at')->findOrFail($validated['scene_id']);
            }

            $sAt = isset($validated['starts_at']) ? CarbonImmutable::parse($validated['starts_at'])->utc() : null;
            $eAt = isset($validated['ends_at']) ? CarbonImmutable::parse($validated['ends_at'])->utc() : null;
            abort_if($sAt && $eAt && ! $eAt->gt($sAt), 422, 'Strip end time must be after start time.');

            $maxOrder = (int) ShootingStrip::forWorkspace($this->c->workspace->id)->where('shooting_day_id', $day->id)->max('sort_order');
            $strip = new ShootingStrip;
            $strip->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'shooting_day_id' => $day->id,
                'scene_id' => $validated['scene_id'] ?? null,
                'strip_type' => $validated['strip_type'],
                'label' => trim($validated['label']),
                'starts_at' => $sAt,
                'ends_at' => $eAt,
                'estimated_duration_seconds' => $validated['estimated_duration_seconds'] ?? null,
                'sort_order' => $maxOrder + 1000,
                'notes' => $validated['notes'] ?? null,
                'created_by' => auth()->id(),
            ])->save();

            foreach ($validated['shot_ids'] ?? [] as $idx => $shotId) {
                $shot = Shot::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->whereNull('archived_at')->findOrFail($shotId);
                DB::table('shooting_strip_shots')->insertOrIgnore([
                    'id' => Str::uuid7()->toString(),
                    'workspace_id' => $this->c->workspace->id,
                    'project_id' => $project->id,
                    'strip_id' => $strip->id,
                    'shot_id' => $shot->id,
                    'sort_order' => ($idx + 1) * 1000,
                    'created_at' => now(),
                ]);
            }

            SecurityAudit::record($this->c->workspace, 'shooting_strip.created', $strip->id, [], ['title' => $strip->label], ['entity_title' => $strip->label]);

            return $strip->load(['scene:id,scene_number,heading', 'shots:id,shot_code,description,status']);
        });

        return response()->json(['data' => $strip], 201);
    }

    public function reorderStrips(Request $r, string $workspace, string $projectId, string $dayId)
    {
        abort_unless(Str::isUuid($dayId), 404);
        $validated = $r->validate([
            'strip_ids' => ['required', 'array', 'min:1', 'max:200'],
            'strip_ids.*' => ['uuid', 'distinct'],
        ]);

        DB::transaction(function () use ($projectId, $dayId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'shooting.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot reorder strips.');
            $day = ShootingDay::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($dayId);
            abort_if(in_array($day->status, ['wrapped', 'cancelled'], true), 409, 'Wrapped or cancelled shooting days cannot reorder strips without reopening.');

            $order = 1000;
            foreach ($validated['strip_ids'] as $id) {
                $strip = ShootingStrip::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->where('shooting_day_id', $dayId)->lockForUpdate()->findOrFail($id);
                $strip->sort_order = $order;
                $strip->version = (int) $strip->version + 1;
                $strip->save();
                $order += 1000;
            }
            SecurityAudit::record($this->c->workspace, 'shooting_strip.reordered', $dayId, [], [], ['count' => count($validated['strip_ids'])]);
        });

        return response()->json(['message' => 'Strips reordered.']);
    }

    public function storeCallAssignment(Request $r, string $workspace, string $projectId, string $dayId)
    {
        abort_unless(Str::isUuid($dayId), 404);
        $validated = $r->validate([
            'call_type' => ['required', 'string', Rule::in(['crew', 'cast'])],
            'crew_profile_id' => ['nullable', 'uuid'],
            'character_id' => ['nullable', 'uuid'],
            'display_name' => ['required', 'string', 'max:140'],
            'role_label' => ['nullable', 'string', 'max:100'],
            'call_time_at' => ['nullable', 'date'],
            'hmu_call_at' => ['nullable', 'date'],
            'wardrobe_call_at' => ['nullable', 'date'],
            'on_set_at' => ['nullable', 'date'],
            'estimated_release_at' => ['nullable', 'date'],
            'reporting_location' => ['nullable', 'string', 'max:180'],
            'instructions' => ['nullable', 'string', 'max:500'],
        ]);

        $assign = DB::transaction(function () use ($projectId, $dayId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'shooting.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot add call assignments.');

            $day = ShootingDay::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($dayId);
            abort_if(in_array($day->status, ['wrapped', 'cancelled'], true), 409, 'Wrapped or cancelled shooting days cannot add call assignments without reopening.');
            if (! empty($validated['crew_profile_id'])) {
                CrewProfile::forWorkspace($this->c->workspace->id)->whereNull('archived_at')->findOrFail($validated['crew_profile_id']);
            }
            if (! empty($validated['character_id'])) {
                Character::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->whereNull('archived_at')->findOrFail($validated['character_id']);
            }

            $assign = new ShootingCallAssignment;
            $assign->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'shooting_day_id' => $day->id,
                'call_type' => $validated['call_type'],
                'crew_profile_id' => $validated['crew_profile_id'] ?? null,
                'character_id' => $validated['character_id'] ?? null,
                'display_name' => trim($validated['display_name']),
                'role_label' => $validated['role_label'] ?? null,
                'call_time_at' => isset($validated['call_time_at']) ? CarbonImmutable::parse($validated['call_time_at'])->utc() : null,
                'hmu_call_at' => isset($validated['hmu_call_at']) ? CarbonImmutable::parse($validated['hmu_call_at'])->utc() : null,
                'wardrobe_call_at' => isset($validated['wardrobe_call_at']) ? CarbonImmutable::parse($validated['wardrobe_call_at'])->utc() : null,
                'on_set_at' => isset($validated['on_set_at']) ? CarbonImmutable::parse($validated['on_set_at'])->utc() : null,
                'estimated_release_at' => isset($validated['estimated_release_at']) ? CarbonImmutable::parse($validated['estimated_release_at'])->utc() : null,
                'reporting_location' => $validated['reporting_location'] ?? null,
                'instructions' => $validated['instructions'] ?? null,
                'status' => 'planned',
                'created_by' => auth()->id(),
            ])->save();

            return $assign;
        });

        return response()->json(['data' => $assign], 201);
    }

    public function conflicts(string $workspace, string $projectId, string $dayId)
    {
        abort_unless(Str::isUuid($dayId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'shooting.view']);

        $day = ShootingDay::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->with(['strips.shots', 'callAssignments'])->findOrFail($dayId);
        $conflicts = [];

        // 1. Overlapping timed strips using half-open [starts_at, ends_at) intervals
        $timed = $day->strips->filter(fn ($s) => $s->starts_at && $s->ends_at)->sortBy('starts_at')->values();
        for ($i = 0; $i < count($timed) - 1; $i++) {
            if ($timed[$i + 1]->starts_at->lt($timed[$i]->ends_at)) {
                $conflicts[] = [
                    'type' => 'strip_overlap',
                    'severity' => 'high',
                    'message' => sprintf('"%s" overlaps with "%s".', $timed[$i]->label, $timed[$i + 1]->label),
                ];
            }
        }

        // 2. Unapproved scheduled shots advisory warning
        foreach ($day->strips as $strip) {
            foreach ($strip->shots as $shot) {
                if ($shot->status !== 'approved') {
                    $conflicts[] = [
                        'type' => 'unapproved_shot',
                        'severity' => 'medium',
                        'message' => sprintf('Shot %s is scheduled but status is %s.', $shot->shot_code, $shot->status),
                    ];
                }
            }
        }

        return response()->json(['data' => ['count' => count($conflicts), 'conflicts' => $conflicts]]);
    }
}
