<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesProject;
use App\Models\Character;
use App\Models\CrewProfile;
use App\Models\ProductionLocation;
use App\Models\Scene;
use App\Models\Screenplay;
use App\Models\Task;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SceneController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c) {}

    public function index(Request $r, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'scripts.view']);

        $query = Scene::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->with(['location:id,name,status', 'phase:id,name,code'])
            ->withCount(['characters', 'breakdownAssociations', 'shots' => fn ($q) => $q->whereNull('archived_at')])
            ->orderBy('sort_order')
            ->orderBy('id');

        if (! $r->boolean('archived')) {
            $query->whereNull('archived_at');
        }
        if ($r->filled('screenplay_id') && Str::isUuid((string) $r->query('screenplay_id'))) {
            $query->where('screenplay_id', $r->query('screenplay_id'));
        }
        if ($r->filled('status')) {
            $query->where('status', $r->query('status'));
        }
        if ($r->filled('int_ext')) {
            $query->where('int_ext', $r->query('int_ext'));
        }

        return response()->json(['data' => $query->get()->map(fn (Scene $sc) => $this->formatScene($sc))->values()]);
    }

    public function show(string $workspace, string $projectId, string $sceneId)
    {
        abort_unless(Str::isUuid($sceneId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'scripts.view']);

        $sc = Scene::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->with([
                'location:id,name,status,int_ext',
                'phase:id,name,code,start_date,end_date',
                'characters:id,name,character_type,casting_status',
                'linkedTasks:id,task_code,title,due_date,completed_at',
                'breakdownAssociations.element.category',
                'annotations',
            ])
            ->withCount(['shots' => fn ($q) => $q->whereNull('archived_at')])
            ->findOrFail($sceneId);

        return response()->json(['data' => array_merge($this->formatScene($sc), [
            'script_text' => $sc->script_text,
            'characters' => $sc->characters->map(fn ($ch) => ['id' => $ch->id, 'name' => $ch->name, 'character_type' => $ch->character_type, 'casting_status' => $ch->casting_status])->values(),
            'linked_tasks' => $sc->linkedTasks->map(fn ($t) => ['id' => $t->id, 'task_code' => $t->task_code, 'title' => $t->title, 'due_date' => $t->due_date?->toDateString(), 'completed_at' => $t->completed_at?->toIso8601String()])->values(),
            'breakdown' => $sc->breakdownAssociations->map(fn ($a) => [
                'id' => $a->id,
                'element_id' => $a->element_id,
                'element_name' => $a->element?->name,
                'category_name' => $a->element?->category?->name,
                'category_color' => $a->element?->category?->color,
                'quantity' => $a->quantity !== null ? (string) $a->quantity : null,
                'unit' => $a->unit,
                'is_required' => (bool) $a->is_required,
                'notes' => $a->notes,
            ])->values(),
            'annotations' => $sc->annotations->map(fn ($an) => [
                'id' => $an->id,
                'element_id' => $an->element_id,
                'selected_text' => $an->selected_text,
                'start_offset' => (int) $an->start_offset,
                'end_offset' => (int) $an->end_offset,
                'is_stale' => (bool) $an->is_stale,
            ])->values(),
        ])]);
    }

    public function store(Request $r, string $workspace, string $projectId)
    {
        $validated = $r->validate([
            'screenplay_id' => ['required', 'uuid'],
            'scene_number' => ['required', 'string', 'max:24'],
            'heading' => ['required', 'string', 'max:240'],
            'int_ext' => ['nullable', 'string', Rule::in(['int', 'ext', 'int_ext', 'ext_int', 'other'])],
            'story_location' => ['nullable', 'string', 'max:180'],
            'time_of_day' => ['nullable', 'string', Rule::in(['day', 'night', 'dawn', 'dusk', 'morning', 'afternoon', 'evening', 'continuous', 'later', 'other'])],
            'synopsis' => ['nullable', 'string', 'max:2000'],
            'script_text' => ['nullable', 'string', 'max:100000'],
            'production_location_id' => ['nullable', 'uuid'],
            'estimated_duration_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'page_estimate' => ['nullable', 'numeric', 'min:0', 'max:500'],
        ]);

        $sc = DB::transaction(function () use ($projectId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot add scenes.');

            $screenplay = Screenplay::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($validated['screenplay_id']);
            if (! empty($validated['production_location_id'])) {
                ProductionLocation::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($validated['production_location_id']);
            }

            $maxOrder = (int) Scene::forWorkspace($this->c->workspace->id)->where('screenplay_id', $screenplay->id)->max('sort_order');

            $sc = new Scene;
            $sc->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'screenplay_id' => $screenplay->id,
                'scene_number' => trim($validated['scene_number']),
                'heading' => trim($validated['heading']),
                'int_ext' => $validated['int_ext'] ?? 'int',
                'story_location' => $validated['story_location'] ?? null,
                'time_of_day' => $validated['time_of_day'] ?? 'day',
                'synopsis' => $validated['synopsis'] ?? null,
                'script_text' => $validated['script_text'] ?? '',
                'production_location_id' => $validated['production_location_id'] ?? null,
                'estimated_duration_seconds' => $validated['estimated_duration_seconds'] ?? null,
                'page_estimate' => $validated['page_estimate'] ?? null,
                'sort_order' => $maxOrder + 1000,
                'status' => 'draft',
                'created_by' => auth()->id(),
            ])->save();

            SecurityAudit::record($this->c->workspace, 'scene.created', $sc->id, [], [], ['entity_title' => $sc->scene_number]);

            return $sc->load(['location:id,name,status', 'phase:id,name,code'])->loadCount(['characters', 'breakdownAssociations', 'shots']);
        });

        return response()->json(['data' => $this->formatScene($sc)], 201);
    }

    public function update(Request $r, string $workspace, string $projectId, string $sceneId)
    {
        abort_unless(Str::isUuid($sceneId), 404);
        $validated = $r->validate([
            'scene_number' => ['sometimes', 'string', 'max:24'],
            'heading' => ['sometimes', 'string', 'max:240'],
            'int_ext' => ['sometimes', 'string', Rule::in(['int', 'ext', 'int_ext', 'ext_int', 'other'])],
            'story_location' => ['nullable', 'string', 'max:180'],
            'time_of_day' => ['sometimes', 'string', Rule::in(['day', 'night', 'dawn', 'dusk', 'morning', 'afternoon', 'evening', 'continuous', 'later', 'other'])],
            'synopsis' => ['nullable', 'string', 'max:2000'],
            'script_text' => ['nullable', 'string', 'max:100000'],
            'production_location_id' => ['nullable', 'uuid'],
            'estimated_duration_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'page_estimate' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'status' => ['sometimes', 'string', Rule::in(['draft', 'breakdown_pending', 'breakdown_in_progress', 'breakdown_completed', 'ready_for_review', 'approved'])],
            'expected_version' => ['sometimes', 'integer', 'min:1'],
        ]);

        $sc = DB::transaction(function () use ($projectId, $sceneId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify scenes.');

            $sc = Scene::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($sceneId);
            abort_if($sc->archived_at !== null, 409, 'Archived scenes cannot be edited.');
            if (isset($validated['expected_version']) && (int) $sc->version !== (int) $validated['expected_version']) {
                abort(409, 'Scene modified by another user.');
            }
            unset($validated['expected_version']);

            if (! empty($validated['production_location_id'])) {
                ProductionLocation::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($validated['production_location_id']);
            }

            $sc->fill($validated);
            $sc->version = (int) $sc->version + 1;
            $sc->save();

            SecurityAudit::record($this->c->workspace, 'scene.updated', $sc->id, [], [], ['entity_title' => $sc->scene_number]);

            return $sc->load(['location:id,name,status', 'phase:id,name,code'])->loadCount(['characters', 'breakdownAssociations', 'shots']);
        });

        return response()->json(['data' => $this->formatScene($sc)]);
    }

    public function reorder(Request $r, string $workspace, string $projectId)
    {
        $validated = $r->validate([
            'scene_ids' => ['required', 'array', 'min:1', 'max:400'],
            'scene_ids.*' => ['uuid', 'distinct'],
        ]);

        DB::transaction(function () use ($projectId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot reorder scenes.');

            $order = 1000;
            foreach ($validated['scene_ids'] as $id) {
                $sc = Scene::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($id);
                $sc->sort_order = $order;
                $sc->version = (int) $sc->version + 1;
                $sc->save();
                $order += 1000;
            }

            SecurityAudit::record($this->c->workspace, 'scene.reordered', $project->id, [], [], ['count' => count($validated['scene_ids'])]);
        });

        return response()->json(['message' => 'Scenes reordered.']);
    }

    public function archive(string $workspace, string $projectId, string $sceneId)
    {
        abort_unless(Str::isUuid($sceneId), 404);
        DB::transaction(function () use ($projectId, $sceneId) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify scenes.');
            $sc = Scene::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($sceneId);
            abort_if($sc->archived_at !== null, 409, 'Scene is already archived.');
            $sc->archived_at = now();
            $sc->archived_by = auth()->id();
            $sc->status = 'archived';
            $sc->save();
            SecurityAudit::record($this->c->workspace, 'scene.archived', $sc->id, [], [], ['entity_title' => $sc->scene_number]);
        });

        return response()->json(['message' => 'Scene archived.']);
    }

    public function attachCharacter(string $workspace, string $projectId, string $sceneId, string $characterId)
    {
        abort_unless(Str::isUuid($sceneId) && Str::isUuid($characterId), 404);
        DB::transaction(function () use ($projectId, $sceneId, $characterId) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify scenes.');
            Scene::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->whereNull('archived_at')->findOrFail($sceneId);
            Character::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->whereNull('archived_at')->findOrFail($characterId);
            DB::table('scene_characters')->insertOrIgnore([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'scene_id' => $sceneId,
                'character_id' => $characterId,
                'created_at' => now(),
            ]);
        });

        return response()->json(['message' => 'Character linked to scene.'], 201);
    }

    public function detachCharacter(string $workspace, string $projectId, string $sceneId, string $characterId)
    {
        abort_unless(Str::isUuid($sceneId) && Str::isUuid($characterId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
        DB::table('scene_characters')->where('workspace_id', $this->c->workspace->id)->where('project_id', $project->id)->where('scene_id', $sceneId)->where('character_id', $characterId)->delete();

        return response()->noContent();
    }

    public function linkTask(string $workspace, string $projectId, string $sceneId, string $taskId)
    {
        abort_unless(Str::isUuid($sceneId) && Str::isUuid($taskId), 404);
        DB::transaction(function () use ($projectId, $sceneId, $taskId) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            Gate::authorize('perform', [$this->c->workspace, 'tasks.view']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify scene links.');
            Scene::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->whereNull('archived_at')->findOrFail($sceneId);
            Task::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->whereNull('archived_at')->findOrFail($taskId);
            DB::table('scene_task_links')->insertOrIgnore([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'scene_id' => $sceneId,
                'task_id' => $taskId,
                'created_by' => auth()->id(),
                'created_at' => now(),
            ]);
        });

        return response()->json(['message' => 'Task linked to scene.'], 201);
    }

    public function unlinkTask(string $workspace, string $projectId, string $sceneId, string $taskId)
    {
        abort_unless(Str::isUuid($sceneId) && Str::isUuid($taskId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
        DB::table('scene_task_links')->where('workspace_id', $this->c->workspace->id)->where('project_id', $project->id)->where('scene_id', $sceneId)->where('task_id', $taskId)->delete();

        return response()->noContent();
    }

    public function characters(Request $r, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'scripts.view']);

        $rows = Character::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->when(! $r->boolean('archived'), fn ($q) => $q->whereNull('archived_at'))
            ->withCount('scenes')
            ->with('crewProfile:id,display_name')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $rows->map(fn (Character $ch) => [
            'id' => $ch->id,
            'name' => $ch->name,
            'alternate_names' => $ch->alternate_names,
            'description' => $ch->description,
            'character_type' => $ch->character_type,
            'crew_profile_id' => $ch->crew_profile_id,
            'performer_name' => $ch->crewProfile?->display_name,
            'casting_status' => $ch->casting_status,
            'notes' => $ch->notes,
            'scenes_count' => (int) $ch->scenes_count,
            'archived_at' => $ch->archived_at?->toIso8601String(),
        ])->values()]);
    }

    public function storeCharacter(Request $r, string $workspace, string $projectId)
    {
        $validated = $r->validate([
            'name' => ['required', 'string', 'max:140'],
            'alternate_names' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:1000'],
            'character_type' => ['nullable', 'string', Rule::in(['lead', 'supporting', 'minor', 'background', 'voice', 'other'])],
            'crew_profile_id' => ['nullable', 'uuid'],
            'casting_status' => ['nullable', 'string', Rule::in(['unassigned', 'proposed', 'audition_planned', 'under_consideration', 'confirmed', 'released'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $ch = DB::transaction(function () use ($projectId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            if (! empty($validated['crew_profile_id'])) {
                CrewProfile::forWorkspace($this->c->workspace->id)->whereNull('archived_at')->findOrFail($validated['crew_profile_id']);
            }
            $ch = new Character;
            $ch->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'name' => trim($validated['name']),
                'alternate_names' => $validated['alternate_names'] ?? null,
                'description' => $validated['description'] ?? null,
                'character_type' => $validated['character_type'] ?? 'supporting',
                'crew_profile_id' => $validated['crew_profile_id'] ?? null,
                'casting_status' => $validated['casting_status'] ?? 'unassigned',
                'notes' => $validated['notes'] ?? null,
                'created_by' => auth()->id(),
            ])->save();
            SecurityAudit::record($this->c->workspace, 'character.created', $ch->id, [], ['title' => $ch->name], ['entity_title' => $ch->name]);

            return $ch;
        });

        return response()->json(['data' => $ch], 201);
    }

    public function updateCharacter(Request $r, string $workspace, string $projectId, string $characterId)
    {
        abort_unless(Str::isUuid($characterId), 404);
        $validated = $r->validate([
            'name' => ['sometimes', 'string', 'max:140'],
            'description' => ['nullable', 'string', 'max:1000'],
            'character_type' => ['sometimes', 'string', Rule::in(['lead', 'supporting', 'minor', 'background', 'voice', 'other'])],
            'crew_profile_id' => ['nullable', 'uuid'],
            'casting_status' => ['sometimes', 'string', Rule::in(['unassigned', 'proposed', 'audition_planned', 'under_consideration', 'confirmed', 'released'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $ch = DB::transaction(function () use ($projectId, $characterId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            $ch = Character::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($characterId);
            if (! empty($validated['crew_profile_id'])) {
                CrewProfile::forWorkspace($this->c->workspace->id)->whereNull('archived_at')->findOrFail($validated['crew_profile_id']);
            }
            $ch->fill($validated)->save();
            SecurityAudit::record($this->c->workspace, 'character.updated', $ch->id, [], [], ['entity_title' => $ch->name]);

            return $ch;
        });

        return response()->json(['data' => $ch]);
    }

    public function locations(Request $r, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'scripts.view']);

        $rows = ProductionLocation::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->when(! $r->boolean('archived'), fn ($q) => $q->whereNull('archived_at'))
            ->withCount('scenes')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function storeLocation(Request $r, string $workspace, string $projectId)
    {
        $validated = $r->validate([
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:1000'],
            'address_text' => ['nullable', 'string', 'max:300'],
            'int_ext' => ['nullable', 'string', Rule::in(['int', 'ext', 'int_ext', 'ext_int', 'other'])],
            'status' => ['nullable', 'string', Rule::in(['proposed', 'scouting', 'under_review', 'confirmed', 'unavailable'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $loc = DB::transaction(function () use ($projectId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            $loc = new ProductionLocation;
            $loc->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'name' => trim($validated['name']),
                'description' => $validated['description'] ?? null,
                'address_text' => $validated['address_text'] ?? null,
                'int_ext' => $validated['int_ext'] ?? 'int',
                'status' => $validated['status'] ?? 'proposed',
                'notes' => $validated['notes'] ?? null,
                'created_by' => auth()->id(),
            ])->save();
            SecurityAudit::record($this->c->workspace, 'location.created', $loc->id, [], ['title' => $loc->name], ['entity_title' => $loc->name]);

            return $loc;
        });

        return response()->json(['data' => $loc], 201);
    }

    public function updateLocation(Request $r, string $workspace, string $projectId, string $locationId)
    {
        abort_unless(Str::isUuid($locationId), 404);
        $validated = $r->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:1000'],
            'address_text' => ['nullable', 'string', 'max:300'],
            'int_ext' => ['sometimes', 'string', Rule::in(['int', 'ext', 'int_ext', 'ext_int', 'other'])],
            'status' => ['sometimes', 'string', Rule::in(['proposed', 'scouting', 'under_review', 'confirmed', 'unavailable'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $loc = DB::transaction(function () use ($projectId, $locationId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            $loc = ProductionLocation::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($locationId);
            $loc->fill($validated)->save();
            SecurityAudit::record($this->c->workspace, 'location.updated', $loc->id, [], [], ['entity_title' => $loc->name]);

            return $loc;
        });

        return response()->json(['data' => $loc]);
    }

    private function formatScene(Scene $sc): array
    {
        return [
            'id' => $sc->id,
            'screenplay_id' => $sc->screenplay_id,
            'scene_number' => $sc->scene_number,
            'heading' => $sc->heading,
            'int_ext' => $sc->int_ext,
            'story_location' => $sc->story_location,
            'time_of_day' => $sc->time_of_day,
            'synopsis' => $sc->synopsis,
            'sort_order' => (int) $sc->sort_order,
            'estimated_duration_seconds' => $sc->estimated_duration_seconds,
            'page_estimate' => $sc->page_estimate !== null ? (string) $sc->page_estimate : null,
            'status' => $sc->status,
            'version' => (int) $sc->version,
            'production_location_id' => $sc->production_location_id,
            'location' => $sc->location ? ['id' => $sc->location->id, 'name' => $sc->location->name, 'status' => $sc->location->status] : null,
            'phase' => $sc->phase ? ['id' => $sc->phase->id, 'name' => $sc->phase->name, 'code' => $sc->phase->code] : null,
            'characters_count' => (int) ($sc->characters_count ?? 0),
            'breakdown_count' => (int) ($sc->breakdown_associations_count ?? 0),
            'shots_count' => (int) ($sc->shots_count ?? 0),
            'archived_at' => $sc->archived_at?->toIso8601String(),
        ];
    }
}
