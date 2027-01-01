<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesProject;
use App\Models\Scene;
use App\Models\Shot;
use App\Models\ShotStatusHistory;
use App\Models\Task;
use App\Services\OutboxService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ShotController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c) {}

    public function index(Request $r, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'scripts.view']);

        $query = Shot::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->with(['scene:id,scene_number,heading', 'linkedTasks:id,task_code,title'])
            ->orderBy('scene_id')
            ->orderBy('sort_order')
            ->orderBy('id');

        if (! $r->boolean('archived')) {
            $query->whereNull('archived_at');
        }
        if ($r->filled('scene_id') && Str::isUuid((string) $r->query('scene_id'))) {
            $query->where('scene_id', $r->query('scene_id'));
        }
        if ($r->filled('status')) {
            $query->where('status', $r->query('status'));
        }
        if ($r->filled('shot_size')) {
            $query->where('shot_size', $r->query('shot_size'));
        }

        return response()->json(['data' => $query->get()]);
    }

    public function sceneShots(string $workspace, string $projectId, string $sceneId)
    {
        abort_unless(Str::isUuid($sceneId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'scripts.view']);

        Scene::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($sceneId);
        $rows = Shot::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->where('scene_id', $sceneId)
            ->whereNull('archived_at')
            ->with(['linkedTasks:id,task_code,title'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function store(Request $r, string $workspace, string $projectId, string $sceneId)
    {
        abort_unless(Str::isUuid($sceneId), 404);
        $validated = $r->validate([
            'shot_code' => ['required', 'string', 'max:24'],
            'description' => ['required', 'string', 'max:1000'],
            'shot_size' => ['nullable', 'string', Rule::in(['ews', 'ws', 'fs', 'mws', 'ms', 'mcu', 'cu', 'ecu', 'insert', 'two_shot', 'ots', 'pov', 'other'])],
            'camera_angle' => ['nullable', 'string', Rule::in(['eye_level', 'high', 'low', 'overhead', 'ground', 'dutch', 'shoulder', 'other'])],
            'camera_movement' => ['nullable', 'string', Rule::in(['static', 'pan', 'tilt', 'dolly_in', 'dolly_out', 'truck', 'pedestal', 'crane', 'handheld', 'tracking', 'orbit', 'zoom', 'other'])],
            'camera_support' => ['nullable', 'string', Rule::in(['tripod', 'handheld', 'shoulder_rig', 'gimbal', 'dolly', 'slider', 'crane', 'drone', 'other'])],
            'focal_length_mm' => ['nullable', 'numeric', 'min:4', 'max:2000'],
            'frame_rate_fps' => ['nullable', 'numeric', 'min:1', 'max:1000'],
            'estimated_duration_seconds' => ['nullable', 'integer', 'min:0', 'max:36000'],
            'aspect_ratio' => ['nullable', 'string', 'max:24'],
            'camera_identifier' => ['nullable', 'string', 'max:40'],
            'lens_notes' => ['nullable', 'string', 'max:500'],
            'lighting_notes' => ['nullable', 'string', 'max:500'],
            'audio_notes' => ['nullable', 'string', 'max:500'],
            'production_notes' => ['nullable', 'string', 'max:1000'],
            'priority' => ['nullable', 'string', Rule::in(['none', 'low', 'medium', 'high', 'urgent'])],
        ]);

        $shot = DB::transaction(function () use ($projectId, $sceneId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot add shots.');

            $sc = Scene::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($sceneId);
            $dup = Shot::forWorkspace($this->c->workspace->id)->where('scene_id', $sc->id)->where('shot_code', trim($validated['shot_code']))->exists();
            abort_if($dup, 409, 'Shot code already exists in this scene.');

            $maxOrder = (int) Shot::forWorkspace($this->c->workspace->id)->where('scene_id', $sc->id)->max('sort_order');

            $shot = new Shot;
            $shot->forceFill(array_merge([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'scene_id' => $sc->id,
                'priority' => 'medium',
                'status' => 'draft',
                'sort_order' => $maxOrder + 1000,
                'version' => 1,
                'created_by' => auth()->id(),
            ], $validated, [
                'shot_code' => trim($validated['shot_code']),
                'description' => trim($validated['description']),
            ]))->save();

            SecurityAudit::record($this->c->workspace, 'shot.created', $shot->id, [], ['title' => $shot->shot_code], ['entity_title' => $shot->shot_code]);

            return $shot;
        });

        return response()->json(['data' => $shot], 201);
    }

    public function update(Request $r, string $workspace, string $projectId, string $sceneId, string $shotId)
    {
        abort_unless(Str::isUuid($sceneId) && Str::isUuid($shotId), 404);
        $validated = $r->validate([
            'description' => ['sometimes', 'string', 'max:1000'],
            'shot_size' => ['nullable', 'string', Rule::in(['ews', 'ws', 'fs', 'mws', 'ms', 'mcu', 'cu', 'ecu', 'insert', 'two_shot', 'ots', 'pov', 'other'])],
            'camera_angle' => ['nullable', 'string', Rule::in(['eye_level', 'high', 'low', 'overhead', 'ground', 'dutch', 'shoulder', 'other'])],
            'camera_movement' => ['nullable', 'string', Rule::in(['static', 'pan', 'tilt', 'dolly_in', 'dolly_out', 'truck', 'pedestal', 'crane', 'handheld', 'tracking', 'orbit', 'zoom', 'other'])],
            'camera_support' => ['nullable', 'string', Rule::in(['tripod', 'handheld', 'shoulder_rig', 'gimbal', 'dolly', 'slider', 'crane', 'drone', 'other'])],
            'focal_length_mm' => ['nullable', 'numeric', 'min:4', 'max:2000'],
            'frame_rate_fps' => ['nullable', 'numeric', 'min:1', 'max:1000'],
            'estimated_duration_seconds' => ['nullable', 'integer', 'min:0', 'max:36000'],
            'aspect_ratio' => ['nullable', 'string', 'max:24'],
            'camera_identifier' => ['nullable', 'string', 'max:40'],
            'lens_notes' => ['nullable', 'string', 'max:500'],
            'lighting_notes' => ['nullable', 'string', 'max:500'],
            'audio_notes' => ['nullable', 'string', 'max:500'],
            'production_notes' => ['nullable', 'string', 'max:1000'],
            'priority' => ['sometimes', 'string', Rule::in(['none', 'low', 'medium', 'high', 'urgent'])],
            'expected_version' => ['sometimes', 'integer', 'min:1'],
        ]);

        $shot = DB::transaction(function () use ($projectId, $sceneId, $shotId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify shots.');

            $shot = Shot::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->where('scene_id', $sceneId)->lockForUpdate()->findOrFail($shotId);
            abort_if($shot->archived_at !== null, 409, 'Archived shots cannot be edited.');
            if (isset($validated['expected_version']) && (int) $shot->version !== (int) $validated['expected_version']) {
                abort(409, 'Shot modified by another user.');
            }
            unset($validated['expected_version']);

            $wasApproved = $shot->status === 'approved';
            $shot->fill($validated);
            if ($wasApproved) {
                $shot->status = 'revision_requested';
                $shot->approved_by = null;
                $shot->approved_at = null;
                $h = new ShotStatusHistory;
                $h->forceFill([
                    'id' => Str::uuid7()->toString(),
                    'workspace_id' => $this->c->workspace->id,
                    'project_id' => $project->id,
                    'shot_id' => $shot->id,
                    'from_status' => 'approved',
                    'to_status' => 'revision_requested',
                    'reason' => 'Material change invalidated prior approval.',
                    'actor_id' => auth()->id(),
                    'changed_at' => now(),
                ])->save();
            }
            $shot->version = (int) $shot->version + 1;
            $shot->save();

            SecurityAudit::record($this->c->workspace, 'shot.updated', $shot->id, [], [], ['entity_title' => $shot->shot_code]);

            return $shot;
        });

        return response()->json(['data' => $shot]);
    }

    public function transition(Request $r, string $workspace, string $projectId, string $sceneId, string $shotId)
    {
        abort_unless(Str::isUuid($sceneId) && Str::isUuid($shotId), 404);
        $validated = $r->validate([
            'status' => ['required', 'string', Rule::in(['draft', 'planned', 'in_review', 'approved', 'revision_requested'])],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $shot = DB::transaction(function () use ($projectId, $sceneId, $shotId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot transition shots.');

            $shot = Shot::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->where('scene_id', $sceneId)->lockForUpdate()->findOrFail($shotId);
            abort_if($shot->archived_at !== null, 409, 'Archived shots cannot transition.');

            $prev = $shot->status;
            $next = $validated['status'];
            $shot->status = $next;
            if ($next === 'approved') {
                $shot->approved_by = auth()->id();
                $shot->approved_at = now();
            } else {
                $shot->approved_by = null;
                $shot->approved_at = null;
            }
            $shot->version = (int) $shot->version + 1;
            $shot->save();

            $h = new ShotStatusHistory;
            $h->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'shot_id' => $shot->id,
                'from_status' => $prev,
                'to_status' => $next,
                'reason' => $validated['reason'] ?? null,
                'actor_id' => auth()->id(),
                'changed_at' => now(),
            ])->save();

            $ev = $next === 'approved' ? 'shot.approved' : 'shot.status_changed';
            SecurityAudit::record($this->c->workspace, $ev, $shot->id, [], [], ['entity_title' => $shot->shot_code]);
            OutboxService::record($this->c->workspace, $ev, $shot->id, ['project_id' => $project->id, 'shot_id' => $shot->id, 'status' => $next], $project->id);

            return $shot;
        });

        return response()->json(['data' => $shot]);
    }

    public function reorder(Request $r, string $workspace, string $projectId, string $sceneId)
    {
        abort_unless(Str::isUuid($sceneId), 404);
        $validated = $r->validate([
            'shot_ids' => ['required', 'array', 'min:1', 'max:200'],
            'shot_ids.*' => ['uuid', 'distinct'],
        ]);

        DB::transaction(function () use ($projectId, $sceneId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot reorder shots.');
            Scene::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($sceneId);

            $order = 1000;
            foreach ($validated['shot_ids'] as $id) {
                $shot = Shot::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->where('scene_id', $sceneId)->lockForUpdate()->findOrFail($id);
                $shot->sort_order = $order;
                $shot->version = (int) $shot->version + 1;
                $shot->save();
                $order += 1000;
            }
            SecurityAudit::record($this->c->workspace, 'shot.reordered', $sceneId, [], [], ['count' => count($validated['shot_ids'])]);
        });

        return response()->json(['message' => 'Shots reordered.']);
    }

    public function archive(string $workspace, string $projectId, string $sceneId, string $shotId)
    {
        abort_unless(Str::isUuid($sceneId) && Str::isUuid($shotId), 404);
        DB::transaction(function () use ($projectId, $sceneId, $shotId) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot archive shots.');
            $shot = Shot::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->where('scene_id', $sceneId)->lockForUpdate()->findOrFail($shotId);
            abort_if($shot->archived_at !== null, 409, 'Shot is already archived.');
            $shot->archived_at = now();
            $shot->archived_by = auth()->id();
            $shot->status = 'archived';
            $shot->save();
            SecurityAudit::record($this->c->workspace, 'shot.archived', $shot->id, [], [], ['entity_title' => $shot->shot_code]);
        });

        return response()->json(['message' => 'Shot archived.']);
    }

    public function linkTask(string $workspace, string $projectId, string $sceneId, string $shotId, string $taskId)
    {
        abort_unless(Str::isUuid($sceneId) && Str::isUuid($shotId) && Str::isUuid($taskId), 404);
        DB::transaction(function () use ($projectId, $sceneId, $shotId, $taskId) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            Gate::authorize('perform', [$this->c->workspace, 'tasks.view']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot link tasks to shots.');
            Shot::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->where('scene_id', $sceneId)->whereNull('archived_at')->findOrFail($shotId);
            Task::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->whereNull('archived_at')->findOrFail($taskId);
            DB::table('shot_task_links')->insertOrIgnore([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'shot_id' => $shotId,
                'task_id' => $taskId,
                'created_by' => auth()->id(),
                'created_at' => now(),
            ]);
        });

        return response()->json(['message' => 'Task linked to shot.'], 201);
    }

    public function reports(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'scripts.view']);

        $wsId = $this->c->workspace->id;
        $base = Shot::forWorkspace($wsId)->where('project_id', $project->id)->whereNull('archived_at');

        return response()->json(['data' => [
            'total_shots' => (clone $base)->count(),
            'total_estimated_seconds' => (int) (clone $base)->sum('estimated_duration_seconds'),
            'by_status' => (clone $base)->selectRaw('status, count(*) as count')->groupBy('status')->get(),
            'by_shot_size' => (clone $base)->selectRaw("coalesce(shot_size, 'unset') as shot_size, count(*) as count")->groupBy('shot_size')->get(),
            'by_movement' => (clone $base)->selectRaw("coalesce(camera_movement, 'unset') as camera_movement, count(*) as count")->groupBy('camera_movement')->get(),
        ]]);
    }
}
