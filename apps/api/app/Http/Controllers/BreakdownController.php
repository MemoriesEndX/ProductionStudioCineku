<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesProject;
use App\Models\BreakdownCategory;
use App\Models\BreakdownElement;
use App\Models\Scene;
use App\Models\SceneBreakdownElement;
use App\Models\ScriptAnnotation;
use App\Services\Screenplays\BreakdownService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BreakdownController
{
    use ResolvesProject;

    public function __construct(
        private TenantContext $c,
        private BreakdownService $breakdownService,
    ) {}

    public function categories(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'scripts.view']);

        $this->breakdownService->ensureDefaultCategories($this->c->workspace, $project);

        $rows = BreakdownCategory::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->whereNull('archived_at')
            ->with('department:id,name,color')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function storeCategory(Request $r, string $workspace, string $projectId)
    {
        $validated = $r->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/'],
            'name' => ['required', 'string', 'max:80'],
            'color' => ['nullable', 'string', Rule::in(['rose', 'pink', 'amber', 'violet', 'fuchsia', 'orange', 'red', 'cyan', 'indigo', 'teal', 'emerald', 'sky', 'lime', 'slate'])],
            'department_id' => ['nullable', 'uuid'],
        ]);

        $cat = DB::transaction(function () use ($projectId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot create breakdown categories.');

            $exists = BreakdownCategory::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->where('code', $validated['code'])->exists();
            abort_if($exists, 409, 'Category code already exists.');

            $cat = new BreakdownCategory;
            $cat->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'code' => $validated['code'],
                'name' => trim($validated['name']),
                'color' => $validated['color'] ?? 'violet',
                'department_id' => $validated['department_id'] ?? null,
                'sort_order' => 200,
            ])->save();

            SecurityAudit::record($this->c->workspace, 'breakdown.category_created', $cat->id, [], [], ['entity_title' => $cat->code]);

            return $cat;
        });

        return response()->json(['data' => $cat], 201);
    }

    public function elements(Request $r, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'scripts.view']);

        $query = BreakdownElement::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->whereNull('archived_at')
            ->with(['category:id,code,name,color', 'department:id,name,color'])
            ->withCount('sceneAssociations')
            ->orderBy('name');

        if ($r->filled('category_id') && Str::isUuid((string) $r->query('category_id'))) {
            $query->where('category_id', $r->query('category_id'));
        }

        return response()->json(['data' => $query->get()]);
    }

    public function storeElement(Request $r, string $workspace, string $projectId)
    {
        $validated = $r->validate([
            'category_id' => ['required', 'uuid'],
            'department_id' => ['nullable', 'uuid'],
            'name' => ['required', 'string', 'max:140'],
            'description' => ['nullable', 'string', 'max:1000'],
            'default_unit' => ['nullable', 'string', 'max:32'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $el = DB::transaction(function () use ($projectId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            BreakdownCategory::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($validated['category_id']);

            $el = new BreakdownElement;
            $el->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'category_id' => $validated['category_id'],
                'department_id' => $validated['department_id'] ?? null,
                'name' => trim($validated['name']),
                'description' => $validated['description'] ?? null,
                'default_unit' => $validated['default_unit'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'status' => 'active',
                'created_by' => auth()->id(),
            ])->save();

            SecurityAudit::record($this->c->workspace, 'breakdown.element_created', $el->id, [], ['title' => $el->name], ['entity_title' => $el->name]);

            return $el->load('category:id,code,name,color');
        });

        return response()->json(['data' => $el], 201);
    }

    public function updateElement(Request $r, string $workspace, string $projectId, string $elementId)
    {
        abort_unless(Str::isUuid($elementId), 404);
        $validated = $r->validate([
            'name' => ['sometimes', 'string', 'max:140'],
            'description' => ['nullable', 'string', 'max:1000'],
            'default_unit' => ['nullable', 'string', 'max:32'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'status' => ['sometimes', 'string', Rule::in(['active', 'archived'])],
        ]);

        $el = DB::transaction(function () use ($projectId, $elementId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            $el = BreakdownElement::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($elementId);
            $el->fill($validated);
            if (($validated['status'] ?? null) === 'archived') {
                $el->archived_at = now();
            }
            $el->save();
            SecurityAudit::record($this->c->workspace, 'breakdown.element_updated', $el->id, [], [], ['entity_title' => $el->name]);

            return $el->load('category:id,code,name,color');
        });

        return response()->json(['data' => $el]);
    }

    public function sceneBreakdown(string $workspace, string $projectId, string $sceneId)
    {
        abort_unless(Str::isUuid($sceneId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'scripts.view']);

        Scene::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($sceneId);
        $rows = SceneBreakdownElement::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->where('scene_id', $sceneId)
            ->with('element.category:id,code,name,color')
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function attachToScene(Request $r, string $workspace, string $projectId, string $sceneId)
    {
        abort_unless(Str::isUuid($sceneId), 404);
        $validated = $r->validate([
            'element_id' => ['required', 'uuid'],
            'quantity' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'unit' => ['nullable', 'string', 'max:32'],
            'is_required' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $assoc = DB::transaction(function () use ($projectId, $sceneId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify breakdowns.');

            Scene::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($sceneId);
            BreakdownElement::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->whereNull('archived_at')->findOrFail($validated['element_id']);

            $exists = SceneBreakdownElement::forWorkspace($this->c->workspace->id)
                ->where('scene_id', $sceneId)
                ->where('element_id', $validated['element_id'])
                ->exists();
            abort_if($exists, 409, 'Element is already attached to this scene.');

            $assoc = new SceneBreakdownElement;
            $assoc->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'scene_id' => $sceneId,
                'element_id' => $validated['element_id'],
                'quantity' => $validated['quantity'] ?? null,
                'unit' => $validated['unit'] ?? null,
                'is_required' => (bool) ($validated['is_required'] ?? true),
                'notes' => $validated['notes'] ?? null,
                'created_by' => auth()->id(),
            ])->save();

            SecurityAudit::record($this->c->workspace, 'breakdown.updated', $sceneId, [], [], ['entity_title' => $sceneId]);

            return $assoc->load('element.category:id,code,name,color');
        });

        return response()->json(['data' => $assoc], 201);
    }

    public function detachFromScene(string $workspace, string $projectId, string $sceneId, string $associationId)
    {
        abort_unless(Str::isUuid($sceneId) && Str::isUuid($associationId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);

        SceneBreakdownElement::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->where('scene_id', $sceneId)
            ->findOrFail($associationId)
            ->delete();

        return response()->noContent();
    }

    public function storeAnnotation(Request $r, string $workspace, string $projectId, string $sceneId)
    {
        abort_unless(Str::isUuid($sceneId), 404);
        $validated = $r->validate([
            'element_id' => ['required', 'uuid'],
            'selected_text' => ['required', 'string', 'max:1000'],
            'start_offset' => ['required', 'integer', 'min:0'],
            'end_offset' => ['required', 'integer', 'gt:start_offset'],
        ]);

        $an = DB::transaction(function () use ($projectId, $sceneId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot add script annotations.');

            $sc = Scene::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->whereNull('archived_at')->findOrFail($sceneId);
            BreakdownElement::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->whereNull('archived_at')->findOrFail($validated['element_id']);

            // Validate Unicode codepoint offset bounds AND exact selected text match
            $scriptText = $sc->script_text ?? '';
            $len = mb_strlen($scriptText, 'UTF-8');
            $start = (int) $validated['start_offset'];
            $end = (int) $validated['end_offset'];
            abort_if($end > $len, 422, 'Annotation offset exceeds scene text length.');
            $actualSlice = mb_substr($scriptText, $start, $end - $start, 'UTF-8');
            abort_unless($actualSlice === $validated['selected_text'], 422, 'Annotation selected text does not match the specified offset range.');

            $an = new ScriptAnnotation;
            $an->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'scene_id' => $sc->id,
                'revision_id' => $sc->last_revision_id,
                'element_id' => $validated['element_id'],
                'selected_text' => $validated['selected_text'],
                'start_offset' => (int) $validated['start_offset'],
                'end_offset' => (int) $validated['end_offset'],
                'is_stale' => false,
                'created_by' => auth()->id(),
            ])->save();

            return $an;
        });

        return response()->json(['data' => $an], 201);
    }

    public function deleteAnnotation(string $workspace, string $projectId, string $sceneId, string $annotationId)
    {
        abort_unless(Str::isUuid($sceneId) && Str::isUuid($annotationId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);

        ScriptAnnotation::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->where('scene_id', $sceneId)
            ->findOrFail($annotationId)
            ->delete();

        return response()->noContent();
    }

    public function reports(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'scripts.view']);

        $wsId = $this->c->workspace->id;
        $byCategory = DB::table('scene_breakdown_elements as sbe')
            ->join('breakdown_elements as be', 'be.id', '=', 'sbe.element_id')
            ->join('breakdown_categories as bc', 'bc.id', '=', 'be.category_id')
            ->join('scenes as s', 's.id', '=', 'sbe.scene_id')
            ->where('sbe.workspace_id', $wsId)
            ->where('sbe.project_id', $project->id)
            ->whereNull('s.archived_at')
            ->selectRaw('bc.id, bc.name, bc.color, count(sbe.id) as usage_count, count(distinct be.id) as unique_elements')
            ->groupBy('bc.id', 'bc.name', 'bc.color')
            ->orderBy('bc.name')
            ->get();

        $sceneSummary = Scene::forWorkspace($wsId)
            ->where('project_id', $project->id)
            ->whereNull('archived_at')
            ->withCount(['characters', 'breakdownAssociations', 'shots' => fn ($q) => $q->whereNull('archived_at')])
            ->orderBy('sort_order')
            ->get(['id', 'scene_number', 'heading', 'status', 'int_ext', 'time_of_day']);

        return response()->json(['data' => [
            'by_category' => $byCategory,
            'scenes' => $sceneSummary,
        ]]);
    }
}
