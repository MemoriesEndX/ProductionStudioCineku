<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesProject;
use App\Models\Scene;
use App\Models\Screenplay;
use App\Models\ScreenplayRevision;
use App\Models\ScriptAnnotation;
use App\Services\OutboxService;
use App\Services\Screenplays\FountainParserService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ScreenplayController
{
    use ResolvesProject;

    public function __construct(
        private TenantContext $c,
        private FountainParserService $parser,
    ) {}

    public function index(Request $r, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'scripts.view']);

        $query = Screenplay::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->withCount(['revisions', 'scenes' => fn ($q) => $q->whereNull('archived_at')])
            ->orderByDesc('updated_at');

        if (! $r->boolean('archived')) {
            $query->whereNull('archived_at');
        }

        return response()->json(['data' => $query->get()->map(fn (Screenplay $s) => $this->format($s))->values()]);
    }

    public function show(string $workspace, string $projectId, string $screenplayId)
    {
        abort_unless(Str::isUuid($screenplayId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'scripts.view']);

        $s = Screenplay::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->withCount(['revisions', 'scenes' => fn ($q) => $q->whereNull('archived_at')])
            ->findOrFail($screenplayId);

        $latestRev = ScreenplayRevision::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->where('screenplay_id', $s->id)
            ->orderByDesc('revision_number')
            ->first();

        return response()->json(['data' => array_merge($this->format($s), [
            'latest_revision' => $latestRev ? $this->formatRevision($latestRev, true) : null,
        ])]);
    }

    public function store(Request $r, string $workspace, string $projectId)
    {
        $validated = $r->validate([
            'title' => ['required', 'string', 'max:180'],
            'subtitle' => ['nullable', 'string', 'max:200'],
            'author_name' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'language' => ['nullable', 'string', 'max:16'],
            'screenplay_type' => ['nullable', 'string', Rule::in(['feature_film', 'short_film', 'documentary', 'web_series', 'commercial', 'music_video', 'student_film', 'other'])],
        ]);

        $screenplay = DB::transaction(function () use ($projectId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot create screenplays.');

            $s = new Screenplay;
            $s->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'title' => trim($validated['title']),
                'subtitle' => $validated['subtitle'] ?? null,
                'author_name' => $validated['author_name'] ?? null,
                'description' => $validated['description'] ?? null,
                'language' => $validated['language'] ?? 'id-ID',
                'screenplay_type' => $validated['screenplay_type'] ?? 'short_film',
                'status' => 'draft',
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ])->save();

            SecurityAudit::record($this->c->workspace, 'screenplay.created', $s->id, [], ['title' => $s->title], ['entity_title' => $s->title]);
            OutboxService::record($this->c->workspace, 'screenplay.created', $s->id, ['project_id' => $project->id, 'screenplay_id' => $s->id], $project->id);

            return $s->loadCount(['revisions', 'scenes' => fn ($q) => $q->whereNull('archived_at')]);
        });

        return response()->json(['data' => $this->format($screenplay)], 201);
    }

    public function update(Request $r, string $workspace, string $projectId, string $screenplayId)
    {
        abort_unless(Str::isUuid($screenplayId), 404);
        $validated = $r->validate([
            'title' => ['sometimes', 'string', 'max:180'],
            'subtitle' => ['nullable', 'string', 'max:200'],
            'author_name' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'language' => ['sometimes', 'string', 'max:16'],
            'status' => ['sometimes', 'string', Rule::in(['draft', 'active', 'locked'])],
        ]);

        $s = DB::transaction(function () use ($projectId, $screenplayId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify screenplays.');

            $s = Screenplay::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($screenplayId);
            abort_if($s->archived_at !== null, 409, 'Archived screenplays cannot be edited.');

            $s->fill($validated);
            $s->version = (int) $s->version + 1;
            $s->updated_by = auth()->id();
            $s->save();

            SecurityAudit::record($this->c->workspace, 'screenplay.updated', $s->id, [], [], ['entity_title' => $s->title]);

            return $s->loadCount(['revisions', 'scenes' => fn ($q) => $q->whereNull('archived_at')]);
        });

        return response()->json(['data' => $this->format($s)]);
    }

    public function archive(string $workspace, string $projectId, string $screenplayId)
    {
        abort_unless(Str::isUuid($screenplayId), 404);
        DB::transaction(function () use ($projectId, $screenplayId) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);

            $s = Screenplay::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($screenplayId);
            abort_if($s->archived_at !== null, 409, 'Screenplay is already archived.');
            $s->archived_at = now();
            $s->archived_by = auth()->id();
            $s->status = 'archived';
            $s->save();

            SecurityAudit::record($this->c->workspace, 'screenplay.archived', $s->id, [], [], ['entity_title' => $s->title]);
        });

        return response()->json(['message' => 'Screenplay archived.']);
    }

    public function revisions(string $workspace, string $projectId, string $screenplayId)
    {
        abort_unless(Str::isUuid($screenplayId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'scripts.view']);

        $rows = ScreenplayRevision::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->where('screenplay_id', $screenplayId)
            ->orderByDesc('revision_number')
            ->get();

        return response()->json(['data' => $rows->map(fn ($rev) => $this->formatRevision($rev, false))->values()]);
    }

    public function showRevision(string $workspace, string $projectId, string $screenplayId, string $revisionId)
    {
        abort_unless(Str::isUuid($screenplayId) && Str::isUuid($revisionId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'scripts.view']);

        $rev = ScreenplayRevision::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->where('screenplay_id', $screenplayId)
            ->findOrFail($revisionId);

        return response()->json(['data' => $this->formatRevision($rev, true)]);
    }

    public function storeRevision(Request $r, string $workspace, string $projectId, string $screenplayId)
    {
        abort_unless(Str::isUuid($screenplayId), 404);
        $validated = $r->validate([
            'label' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'source_format' => ['nullable', 'string', Rule::in(['plain_text', 'fountain'])],
            'source_text' => ['required', 'string'],
            'publish' => ['nullable', 'boolean'],
        ]);

        // Validate size & UTF-8 before opening lock
        $this->parser->parse($validated['source_text'], $validated['source_format'] ?? 'fountain');

        $rev = DB::transaction(function () use ($projectId, $screenplayId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot add screenplay revisions.');

            $s = Screenplay::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($screenplayId);
            abort_if($s->archived_at !== null, 409, 'Archived screenplays cannot add revisions.');

            $num = (int) $s->next_revision_number;
            $s->next_revision_number = $num + 1;
            $s->version = (int) $s->version + 1;
            $s->updated_by = auth()->id();
            $s->save();

            $publish = (bool) ($validated['publish'] ?? false);
            $rev = new ScreenplayRevision;
            $rev->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'screenplay_id' => $s->id,
                'revision_number' => $num,
                'label' => trim($validated['label']),
                'notes' => $validated['notes'] ?? null,
                'source_format' => $validated['source_format'] ?? 'fountain',
                'source_text' => $validated['source_text'],
                'content_hash' => hash('sha256', $validated['source_text']),
                'status' => $publish ? 'published' : 'draft',
                'published_at' => $publish ? now() : null,
                'published_by' => $publish ? auth()->id() : null,
                'created_by' => auth()->id(),
            ])->save();

            // Audit intentionally omits source_text for screenplay confidentiality
            SecurityAudit::record(
                $this->c->workspace,
                $publish ? 'screenplay.revision_published' : 'screenplay.revision_created',
                $rev->id,
                [],
                [],
                ['entity_title' => $s->title, 'count' => $num],
            );

            return $rev;
        });

        return response()->json(['data' => $this->formatRevision($rev, true)], 201);
    }

    public function importPreview(Request $r, string $workspace, string $projectId, string $screenplayId)
    {
        abort_unless(Str::isUuid($screenplayId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);

        $validated = $r->validate([
            'source_format' => ['nullable', 'string', Rule::in(['plain_text', 'fountain'])],
            'source_text' => ['required', 'string'],
        ]);

        $s = Screenplay::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($screenplayId);
        $parsed = $this->parser->parse($validated['source_text'], $validated['source_format'] ?? 'fountain');
        $existing = Scene::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->where('screenplay_id', $s->id)
            ->whereNull('archived_at')
            ->get();

        $diff = $this->buildSceneDiff($existing, $parsed['scenes']);
        $fingerprint = $this->fingerprint($s, $existing, $validated['source_text']);

        return response()->json(['data' => [
            'screenplay_version' => (int) $s->version,
            'preview_fingerprint' => $fingerprint,
            'line_count' => $parsed['line_count'],
            'warnings' => $parsed['warnings'],
            'summary' => [
                'parsed_total' => count($parsed['scenes']),
                'new' => count($diff['new']),
                'modified' => count($diff['modified']),
                'unchanged' => count($diff['unchanged']),
                'potentially_removed' => count($diff['potentially_removed']),
            ],
            'scenes' => $parsed['scenes'],
            'diff' => $diff,
        ]]);
    }

    public function importApply(Request $r, string $workspace, string $projectId, string $screenplayId)
    {
        abort_unless(Str::isUuid($screenplayId), 404);
        $validated = $r->validate([
            'expected_version' => ['required', 'integer', 'min:1'],
            'preview_fingerprint' => ['required', 'string', 'size:64'],
            'revision_label' => ['required', 'string', 'max:120'],
            'source_format' => ['nullable', 'string', Rule::in(['plain_text', 'fountain'])],
            'source_text' => ['required', 'string'],
        ]);

        $parsed = $this->parser->parse($validated['source_text'], $validated['source_format'] ?? 'fountain');

        $result = DB::transaction(function () use ($projectId, $screenplayId, $validated, $parsed) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'scripts.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot import screenplays.');

            $s = Screenplay::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($screenplayId);
            abort_if($s->archived_at !== null, 409, 'Archived screenplays cannot be imported into.');
            abort_if((int) $s->version !== (int) $validated['expected_version'], 409, 'Screenplay has been modified. Refresh preview before applying.');

            $existing = Scene::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->where('screenplay_id', $s->id)
                ->whereNull('archived_at')
                ->lockForUpdate()
                ->get();

            $currentFp = $this->fingerprint($s, $existing, $validated['source_text']);
            abort_unless(hash_equals($currentFp, $validated['preview_fingerprint']), 409, 'Preview fingerprint mismatch. Refresh preview before applying.');

            // Create published revision
            $revNum = (int) $s->next_revision_number;
            $s->next_revision_number = $revNum + 1;
            $s->version = (int) $s->version + 1;
            $s->updated_by = auth()->id();
            $s->save();

            $rev = new ScreenplayRevision;
            $rev->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'screenplay_id' => $s->id,
                'revision_number' => $revNum,
                'label' => trim($validated['revision_label']),
                'source_format' => $validated['source_format'] ?? 'fountain',
                'source_text' => $validated['source_text'],
                'content_hash' => hash('sha256', $validated['source_text']),
                'status' => 'published',
                'published_at' => now(),
                'published_by' => auth()->id(),
                'created_by' => auth()->id(),
            ])->save();

            // Match existing scenes by scene_number first (preserving stable scene ID, breakdowns, shots, task links)
            $existingByNumber = $existing->keyBy(fn (Scene $sc) => mb_strtolower(trim($sc->scene_number)));
            $createdCount = 0;
            $updatedCount = 0;

            foreach ($parsed['scenes'] as $ps) {
                $key = mb_strtolower(trim($ps['scene_number']));
                $match = $existingByNumber->get($key);

                if ($match) {
                    $textChanged = $match->script_text !== $ps['script_text'];
                    $match->heading = $ps['heading'];
                    $match->int_ext = $ps['int_ext'];
                    $match->story_location = $ps['story_location'];
                    $match->time_of_day = $ps['time_of_day'];
                    $match->script_text = $ps['script_text'];
                    $match->sort_order = $ps['sort_order'];
                    $match->last_revision_id = $rev->id;
                    $match->version = (int) $match->version + 1;
                    $match->save();

                    if ($textChanged) {
                        ScriptAnnotation::forWorkspace($this->c->workspace->id)
                            ->where('project_id', $project->id)
                            ->where('scene_id', $match->id)
                            ->update(['is_stale' => true]);
                    }
                    $updatedCount++;
                } else {
                    $sc = new Scene;
                    $sc->forceFill([
                        'id' => Str::uuid7()->toString(),
                        'workspace_id' => $this->c->workspace->id,
                        'project_id' => $project->id,
                        'screenplay_id' => $s->id,
                        'last_revision_id' => $rev->id,
                        'scene_number' => $ps['scene_number'],
                        'heading' => $ps['heading'],
                        'int_ext' => $ps['int_ext'],
                        'story_location' => $ps['story_location'],
                        'time_of_day' => $ps['time_of_day'],
                        'script_text' => $ps['script_text'],
                        'sort_order' => $ps['sort_order'],
                        'status' => 'draft',
                        'created_by' => auth()->id(),
                    ])->save();
                    $createdCount++;
                }
            }

            // Never auto-delete missing scenes; keep production work intact!
            SecurityAudit::record(
                $this->c->workspace,
                'screenplay.import_applied',
                $s->id,
                [],
                [],
                ['entity_title' => $s->title, 'count' => $createdCount + $updatedCount],
            );
            OutboxService::record(
                $this->c->workspace,
                'screenplay.import_applied',
                $s->id,
                ['project_id' => $project->id, 'screenplay_id' => $s->id, 'revision_id' => $rev->id],
                $project->id,
            );

            return [
                'screenplay_version' => (int) $s->version,
                'revision_id' => $rev->id,
                'revision_number' => $revNum,
                'scenes_created' => $createdCount,
                'scenes_updated' => $updatedCount,
            ];
        });

        return response()->json(['data' => $result]);
    }

    private function buildSceneDiff($existing, array $parsedScenes): array
    {
        $byNum = $existing->keyBy(fn (Scene $sc) => mb_strtolower(trim($sc->scene_number)));
        $matchedKeys = [];
        $new = [];
        $modified = [];
        $unchanged = [];

        foreach ($parsedScenes as $ps) {
            $k = mb_strtolower(trim($ps['scene_number']));
            $match = $byNum->get($k);
            if (! $match) {
                $new[] = ['scene_number' => $ps['scene_number'], 'heading' => $ps['heading']];
            } else {
                $matchedKeys[$k] = true;
                if ($match->heading !== $ps['heading'] || $match->script_text !== $ps['script_text']) {
                    $modified[] = ['scene_id' => $match->id, 'scene_number' => $ps['scene_number'], 'heading' => $ps['heading']];
                } else {
                    $unchanged[] = ['scene_id' => $match->id, 'scene_number' => $ps['scene_number'], 'heading' => $ps['heading']];
                }
            }
        }

        $removed = [];
        foreach ($existing as $sc) {
            $k = mb_strtolower(trim($sc->scene_number));
            if (! isset($matchedKeys[$k])) {
                $removed[] = ['scene_id' => $sc->id, 'scene_number' => $sc->scene_number, 'heading' => $sc->heading];
            }
        }

        return ['new' => $new, 'modified' => $modified, 'unchanged' => $unchanged, 'potentially_removed' => $removed];
    }

    private function fingerprint(Screenplay $s, $existing, string $sourceText): string
    {
        $payload = [
            'v' => (int) $s->version,
            'scenes' => $existing->sortBy('id')->map(fn (Scene $sc) => [$sc->id, $sc->scene_number, (int) $sc->version])->values()->all(),
            'text_hash' => hash('sha256', $sourceText),
        ];

        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function format(Screenplay $s): array
    {
        return [
            'id' => $s->id,
            'project_id' => $s->project_id,
            'title' => $s->title,
            'subtitle' => $s->subtitle,
            'author_name' => $s->author_name,
            'description' => $s->description,
            'language' => $s->language,
            'screenplay_type' => $s->screenplay_type,
            'status' => $s->status,
            'next_revision_number' => (int) $s->next_revision_number,
            'version' => (int) $s->version,
            'revisions_count' => (int) ($s->revisions_count ?? 0),
            'scenes_count' => (int) ($s->scenes_count ?? 0),
            'archived_at' => $s->archived_at?->toIso8601String(),
            'updated_at' => $s->updated_at?->toIso8601String(),
        ];
    }

    private function formatRevision(ScreenplayRevision $rev, bool $withText): array
    {
        $out = [
            'id' => $rev->id,
            'screenplay_id' => $rev->screenplay_id,
            'revision_number' => (int) $rev->revision_number,
            'label' => $rev->label,
            'notes' => $rev->notes,
            'source_format' => $rev->source_format,
            'content_hash' => $rev->content_hash,
            'status' => $rev->status,
            'published_at' => $rev->published_at?->toIso8601String(),
            'created_at' => $rev->created_at?->toIso8601String(),
        ];
        if ($withText) {
            $out['source_text'] = $rev->source_text;
        }

        return $out;
    }
}
