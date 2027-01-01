<?php

namespace App\Http\Controllers;

use App\Enums\TagColor;
use App\Http\Controllers\Concerns\ResolvesProject;
use App\Http\Resources\Projects\ProjectTagResource;
use App\Models\Project;
use App\Models\ProjectTag;
use App\Services\Projects\ProjectService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProjectTagController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c) {}

    private function authorizeTagManagement(): void
    {
        $w = $this->c->workspace;
        if (! Gate::allows('create', [Project::class, $w])) {
            Gate::authorize('perform', [$w, 'projects.update']);
        }
    }

    public function index()
    {
        Gate::authorize('viewAny', [Project::class, $this->c->workspace]);

        $tags = ProjectTag::forWorkspace($this->c->workspace->id)
            ->withCount('assignments')
            ->orderBy('normalized_name')
            ->get();

        return ProjectTagResource::collection($tags);
    }

    public function store(Request $r)
    {
        $this->authorizeTagManagement();

        $data = $r->validate([
            'name' => ['required', 'string', 'min:1', 'max:40'],
            'color' => ['nullable', 'string', Rule::enum(TagColor::class)],
        ]);

        $name = preg_replace('/\s+/', ' ', trim($data['name']));
        abort_if($name === '' || $name === null, 422, 'Tag name is required.');

        try {
            $tag = DB::transaction(function () use ($name, $data) {
                $tag = new ProjectTag;
                $tag->forceFill([
                    'workspace_id' => $this->c->workspace->id,
                    'name' => $name,
                    'color' => $data['color'] ?? TagColor::SLATE->value,
                ])->save();

                return $tag;
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'A tag with this name already exists in the workspace.');
        }

        return (new ProjectTagResource($tag->refresh()))->response()->setStatusCode(201);
    }

    public function update(Request $r, string $workspace, string $tagId)
    {
        abort_unless(Str::isUuid($tagId), 404);
        $this->authorizeTagManagement();

        $tag = ProjectTag::forWorkspace($this->c->workspace->id)->findOrFail($tagId);
        $data = $r->validate([
            'name' => ['sometimes', 'required', 'string', 'min:1', 'max:40'],
            'color' => ['sometimes', 'required', 'string', Rule::enum(TagColor::class)],
        ]);

        if (isset($data['name'])) {
            $name = preg_replace('/\s+/', ' ', trim($data['name']));
            abort_if($name === '' || $name === null, 422, 'Tag name is required.');
            $tag->name = $name;
        }
        if (isset($data['color'])) {
            $tag->color = $data['color'];
        }

        try {
            DB::transaction(fn () => $tag->save());
        } catch (UniqueConstraintViolationException) {
            abort(409, 'A tag with this name already exists in the workspace.');
        }

        return new ProjectTagResource($tag->refresh());
    }

    public function destroy(string $workspace, string $tagId)
    {
        abort_unless(Str::isUuid($tagId), 404);
        $this->authorizeTagManagement();

        $tag = ProjectTag::forWorkspace($this->c->workspace->id)->findOrFail($tagId);

        DB::transaction(function () use ($tag) {
            $tag->assignments()->delete();
            $tag->delete();
        });

        return response()->noContent();
    }

    public function syncProjectTags(Request $r, ProjectService $service, string $workspace, string $projectId)
    {
        $data = $r->validate([
            'tag_ids' => ['present', 'array', 'max:20'],
            'tag_ids.*' => ['uuid', 'distinct'],
        ]);

        $project = DB::transaction(function () use ($service, $projectId, $data) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('update', $project);

            $service->syncTags($this->c->workspace, $project, $data['tag_ids']);

            SecurityAudit::record(
                $this->c->workspace,
                'project.tags_updated',
                $project->id,
                [],
                [],
                ['count' => count($data['tag_ids']), 'entity_title' => $project->title],
            );

            return $project;
        });

        return ProjectTagResource::collection($project->tags()->orderBy('normalized_name')->get());
    }
}
