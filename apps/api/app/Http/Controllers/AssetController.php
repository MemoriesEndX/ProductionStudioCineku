<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesProject;
use App\Models\Asset;
use App\Models\AssetFolder;
use App\Models\AssetLifecycleHistory;
use App\Models\AssetLink;
use App\Models\AssetObject;
use App\Models\AssetPurgeRequest;
use App\Models\AssetTag;
use App\Models\AssetVersion;
use App\Models\Deliverable;
use App\Models\PostProductionVersion;
use App\Models\PostProductionWorkItem;
use App\Models\Scene;
use App\Models\Screenplay;
use App\Models\ScreenplayRevision;
use App\Models\ShootingDay;
use App\Models\Shot;
use App\Models\ShotExecution;
use App\Models\Take;
use App\Models\Task;
use App\Services\Assets\AssetPolicyService;
use App\Services\Assets\AssetStorageService;
use App\Services\Assets\StorageQuotaService;
use App\Services\OutboxService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AssetController
{
    use ResolvesProject;

    public function __construct(
        private TenantContext $c,
        private AssetPolicyService $policy,
        private AssetStorageService $storage,
        private StorageQuotaService $quota,
    ) {}

    public function index(Request $r, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'assets.view']);

        $canViewContracts = Gate::allows('perform', [$this->c->workspace, 'crew.contracts.view']);
        $state = (string) $r->query('lifecycle_state', 'active');
        $allowedStates = ['active', 'archived', 'trashed', 'purge_requested', 'purging', 'purged', 'purge_failed'];
        if (! in_array($state, $allowedStates, true)) {
            $state = 'active';
        }

        $q = trim((string) $r->query('q', ''));
        $sort = match ((string) $r->query('sort', 'created_desc')) {
            'name_asc' => ['normalized_name', 'asc'],
            'name_desc' => ['normalized_name', 'desc'],
            'created_asc' => ['created_at', 'asc'],
            default => ['created_at', 'desc'],
        };
        $perPage = min(max((int) $r->query('per_page', 24), 1), 100);

        $query = Asset::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->where('lifecycle_state', $state)
            ->when(! $canViewContracts, fn ($qb) => $qb->where('is_sensitive', false))
            ->when($r->filled('folder_id'), function ($qb) use ($r) {
                $fid = (string) $r->query('folder_id');
                if ($fid === 'root') {
                    $qb->whereNull('folder_id');
                } elseif (Str::isUuid($fid)) {
                    $qb->where('folder_id', $fid);
                }
            })
            ->when($r->filled('category'), fn ($qb) => $qb->where('category', (string) $r->query('category')))
            ->when($r->filled('tag'), function ($qb) use ($r) {
                $norm = $this->policy->normalizeName((string) $r->query('tag'));
                $qb->whereHas('tags', fn ($t) => $t->where('normalized_name', $norm));
            })
            ->when($r->filled('uploaded_by') && ctype_digit((string) $r->query('uploaded_by')), fn ($qb) => $qb->where('created_by', (int) $r->query('uploaded_by')))
            ->when($r->filled('extension'), fn ($qb) => $qb->whereHas('currentVersion', fn ($v) => $v->where('extension', Str::lower((string) $r->query('extension')))))
            ->when($r->filled('entity_type') && $r->filled('entity_id') && Str::isUuid((string) $r->query('entity_id')), function ($qb) use ($r) {
                $qb->whereHas('links', fn ($l) => $l->where('entity_type', (string) $r->query('entity_type'))->where('entity_id', (string) $r->query('entity_id')));
            })
            ->when($q !== '', function ($qb) use ($q) {
                $like = '%'.Str::lower($q).'%';
                $qb->where(function ($sub) use ($like) {
                    $sub->where('normalized_name', 'like', $like)
                        ->orWhereRaw('lower(original_filename) like ?', [$like]);
                });
            })
            ->with(['currentVersion.object', 'tags', 'folder'])
            ->orderBy($sort[0], $sort[1]);

        $page = $query->paginate($perPage);
        $items = collect($page->items())->map(function (Asset $a) {
            $arr = $a->toArray();
            $ext = $a->currentVersion?->extension ?? '';
            $arr['preview_mode'] = $this->policy->previewModeForExtension($ext);

            return $arr;
        });

        return response()->json([
            'data' => $items,
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(string $workspace, string $projectId, string $assetId)
    {
        abort_unless(Str::isUuid($assetId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'assets.view']);

        $asset = Asset::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->with(['currentVersion.object', 'versions.object', 'tags', 'folder', 'links', 'histories'])
            ->findOrFail($assetId);

        if ($asset->is_sensitive) {
            Gate::authorize('perform', [$this->c->workspace, 'crew.contracts.view']);
        }

        $data = $asset->toArray();
        $data['preview_mode'] = $this->policy->previewModeForExtension($asset->currentVersion?->extension ?? '');

        return response()->json(['data' => $data]);
    }

    public function update(Request $r, string $workspace, string $projectId, string $assetId)
    {
        abort_unless(Str::isUuid($assetId), 404);
        $validated = $r->validate([
            'display_name' => ['sometimes', 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'category' => ['sometimes', 'string', Rule::in(config('assets.categories', []))],
            'folder_id' => ['sometimes', 'nullable', 'uuid'],
            'manual_metadata' => ['sometimes', 'array'],
            'expected_version' => ['sometimes', 'integer', 'min:1'],
        ]);

        $asset = DB::transaction(function () use ($projectId, $assetId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'assets.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify assets.');

            $asset = Asset::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->lockForUpdate()
                ->findOrFail($assetId);

            if ($asset->is_sensitive) {
                Gate::authorize('perform', [$this->c->workspace, 'crew.contracts.view']);
            }
            if (isset($validated['expected_version']) && (int) $validated['expected_version'] !== (int) $asset->version) {
                abort(409, 'Asset version conflict.');
            }

            if (array_key_exists('folder_id', $validated) && $validated['folder_id'] !== null) {
                AssetFolder::forWorkspace($this->c->workspace->id)
                    ->where('project_id', $project->id)
                    ->whereNull('archived_at')
                    ->findOrFail($validated['folder_id']);
                $asset->folder_id = $validated['folder_id'];
            } elseif (array_key_exists('folder_id', $validated)) {
                $asset->folder_id = null;
            }

            if (array_key_exists('display_name', $validated)) {
                $name = trim((string) $validated['display_name']);
                $norm = $this->policy->normalizeName($name);
                abort_if($norm === '', 422, 'Display name cannot be empty.');
                $dup = Asset::forWorkspace($this->c->workspace->id)
                    ->where('project_id', $project->id)
                    ->where('folder_id', $asset->folder_id)
                    ->where('lifecycle_state', 'active')
                    ->where('normalized_name', $norm)
                    ->where('id', '!=', $asset->id)
                    ->exists();
                abort_if($dup, 409, 'An active asset with this name already exists in this folder.');
                $asset->display_name = $name;
                $asset->normalized_name = $norm;
            }

            if (array_key_exists('description', $validated)) {
                $asset->description = $validated['description'];
            }
            if (array_key_exists('category', $validated)) {
                if ($asset->is_sensitive && ! $this->policy->isSensitiveCategory($validated['category'])) {
                    abort(409, 'Sensitive asset classification cannot be downgraded.');
                }
                $asset->category = $validated['category'];
                $asset->is_sensitive = $this->policy->isSensitiveCategory($validated['category']);
            }
            if (array_key_exists('manual_metadata', $validated)) {
                $asset->manual_metadata = $validated['manual_metadata'];
            }

            $asset->version = (int) $asset->version + 1;
            $asset->save();

            SecurityAudit::record($this->c->workspace, 'asset.updated', $asset->id, [], ['category' => $asset->category]);

            return $asset->load(['currentVersion.object', 'tags', 'folder']);
        });

        return response()->json(['data' => $asset]);
    }

    public function syncTags(Request $r, string $workspace, string $projectId, string $assetId)
    {
        abort_unless(Str::isUuid($assetId), 404);
        $validated = $r->validate([
            'tags' => ['required', 'array', 'max:20'],
            'tags.*' => ['required', 'string', 'max:64'],
        ]);

        $asset = DB::transaction(function () use ($projectId, $assetId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'assets.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify asset tags.');

            $asset = Asset::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->lockForUpdate()
                ->findOrFail($assetId);

            $tagIds = [];
            foreach ($validated['tags'] as $raw) {
                $name = trim($raw);
                $norm = $this->policy->normalizeName($name);
                if ($norm === '') {
                    continue;
                }
                $tag = AssetTag::forWorkspace($this->c->workspace->id)
                    ->where('project_id', $project->id)
                    ->where('normalized_name', $norm)
                    ->first();
                if (! $tag) {
                    $tag = new AssetTag;
                    $tag->forceFill([
                        'id' => Str::uuid7()->toString(),
                        'workspace_id' => $this->c->workspace->id,
                        'project_id' => $project->id,
                        'name' => $name,
                        'normalized_name' => $norm,
                    ])->save();
                }
                $tagIds[$tag->id] = [
                    'workspace_id' => $this->c->workspace->id,
                    'project_id' => $project->id,
                    'created_at' => now(),
                ];
            }

            $asset->tags()->sync($tagIds);

            return $asset->load('tags');
        });

        return response()->json(['data' => $asset->tags]);
    }

    public function versions(string $workspace, string $projectId, string $assetId)
    {
        abort_unless(Str::isUuid($assetId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'assets.view']);

        $asset = Asset::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($assetId);
        if ($asset->is_sensitive) {
            Gate::authorize('perform', [$this->c->workspace, 'crew.contracts.view']);
        }

        $versions = AssetVersion::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->where('asset_id', $asset->id)
            ->with('object')
            ->orderByDesc('version_number')
            ->get();

        return response()->json(['data' => $versions]);
    }

    public function promoteVersion(Request $r, string $workspace, string $projectId, string $assetId, string $versionId)
    {
        abort_unless(Str::isUuid($assetId) && Str::isUuid($versionId), 404);

        $asset = DB::transaction(function () use ($projectId, $assetId, $versionId) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'assets.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot promote versions.');

            $asset = Asset::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->lockForUpdate()
                ->findOrFail($assetId);
            abort_if($asset->lifecycle_state !== 'active', 409, 'Cannot promote version on a non-active asset.');

            $ver = AssetVersion::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->where('asset_id', $asset->id)
                ->findOrFail($versionId);

            $prev = $asset->current_version_id;
            $asset->current_version_id = $ver->id;
            $asset->original_filename = $ver->original_filename;
            $asset->version = (int) $asset->version + 1;
            $asset->save();

            SecurityAudit::record($this->c->workspace, 'asset.version_promoted', $asset->id, ['current_version_id' => $prev], ['current_version_id' => $ver->id]);

            return $asset->load(['currentVersion.object', 'versions.object']);
        });

        return response()->json(['data' => $asset]);
    }

    public function addLink(Request $r, string $workspace, string $projectId, string $assetId)
    {
        abort_unless(Str::isUuid($assetId), 404);
        $validated = $r->validate([
            'asset_version_id' => ['required', 'uuid'],
            'entity_type' => ['required', 'string', Rule::in([
                'project', 'screenplay', 'screenplay_revision', 'scene', 'shot',
                'shooting_day', 'shot_execution', 'take', 'task',
                'postproduction_work_item', 'postproduction_version', 'deliverable',
            ])],
            'entity_id' => ['required', 'uuid'],
            'role' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $link = DB::transaction(function () use ($projectId, $assetId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'assets.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify asset links.');

            $asset = Asset::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->lockForUpdate()
                ->findOrFail($assetId);
            abort_if($asset->lifecycle_state === 'purged', 409, 'Purged assets cannot be linked.');

            $version = AssetVersion::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->where('asset_id', $asset->id)
                ->findOrFail($validated['asset_version_id']);

            // Verify target entity exists in the EXACT same workspace and project.
            $isProtected = $this->assertTargetEntityExists($this->c->workspace->id, $project->id, $validated['entity_type'], $validated['entity_id']);

            $role = trim((string) ($validated['role'] ?? 'reference')) ?: 'reference';
            $existing = AssetLink::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->where('asset_version_id', $version->id)
                ->where('entity_type', $validated['entity_type'])
                ->where('entity_id', $validated['entity_id'])
                ->where('role', $role)
                ->first();
            if ($existing) {
                return $existing;
            }

            $link = new AssetLink;
            $link->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'asset_id' => $asset->id,
                'asset_version_id' => $version->id,
                'entity_type' => $validated['entity_type'],
                'entity_id' => $validated['entity_id'],
                'role' => $role,
                'is_protected_reference' => $isProtected,
                'notes' => $validated['notes'] ?? null,
                'created_by' => auth()->id(),
            ])->save();

            SecurityAudit::record($this->c->workspace, 'asset.linked', $asset->id, [], [
                'entity_type' => $validated['entity_type'],
                'entity_id' => $validated['entity_id'],
                'asset_version_id' => $version->id,
                'is_protected' => $isProtected,
            ]);

            return $link->load('assetVersion');
        });

        return response()->json(['data' => $link], 201);
    }

    public function removeLink(string $workspace, string $projectId, string $assetId, string $linkId)
    {
        abort_unless(Str::isUuid($assetId) && Str::isUuid($linkId), 404);
        DB::transaction(function () use ($projectId, $assetId, $linkId) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'assets.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify asset links.');

            $link = AssetLink::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->where('asset_id', $assetId)
                ->lockForUpdate()
                ->findOrFail($linkId);

            abort_if($link->is_protected_reference, 409, 'Protected historical references cannot be unlinked.');
            $link->delete();

            SecurityAudit::record($this->c->workspace, 'asset.unlinked', $assetId, ['link_id' => $linkId]);
        });

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function transitionLifecycle(Request $r, string $workspace, string $projectId, string $assetId, string $action)
    {
        abort_unless(Str::isUuid($assetId), 404);
        $target = match ($action) {
            'archive' => 'archived',
            'trash' => 'trashed',
            'restore' => 'active',
            default => abort(404),
        };
        $validated = $r->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $asset = DB::transaction(function () use ($projectId, $assetId, $target, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'assets.archive']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot change asset lifecycle.');

            $asset = Asset::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->lockForUpdate()
                ->findOrFail($assetId);

            if ($asset->lifecycle_state === $target) {
                return $asset;
            }
            abort_if(in_array($asset->lifecycle_state, ['purging', 'purged'], true), 409, 'Purged assets cannot change lifecycle state.');

            if ($target === 'active') {
                if ($asset->folder_id !== null) {
                    $folder = AssetFolder::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->find($asset->folder_id);
                    if (! $folder || $folder->archived_at !== null) {
                        $asset->folder_id = null;
                    }
                }
                $dup = Asset::forWorkspace($this->c->workspace->id)
                    ->where('project_id', $project->id)
                    ->where('folder_id', $asset->folder_id)
                    ->where('lifecycle_state', 'active')
                    ->where('normalized_name', $asset->normalized_name)
                    ->where('id', '!=', $asset->id)
                    ->exists();
                abort_if($dup, 409, 'An active asset with this name already exists in the restore folder.');
            }

            $from = $asset->lifecycle_state;
            $asset->lifecycle_state = $target;
            if ($target === 'archived') {
                $asset->archived_at = now();
                $asset->archived_by = auth()->id();
            } elseif ($target === 'trashed') {
                $asset->trashed_at = now();
                $asset->trashed_by = auth()->id();
            } else {
                $asset->archived_at = null;
                $asset->archived_by = null;
                $asset->trashed_at = null;
                $asset->trashed_by = null;
            }
            $asset->version = (int) $asset->version + 1;
            $asset->save();

            $hist = new AssetLifecycleHistory;
            $hist->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'asset_id' => $asset->id,
                'from_state' => $from,
                'to_state' => $target,
                'reason' => $validated['reason'] ?? null,
                'actor_id' => auth()->id(),
            ])->save();

            $event = match ($target) {
                'archived' => 'asset.archived',
                'trashed' => 'asset.trashed',
                default => 'asset.restored',
            };
            SecurityAudit::record($this->c->workspace, $event, $asset->id, ['state' => $from], ['state' => $target]);
            OutboxService::record($this->c->workspace, $event, $asset->id, ['asset_id' => $asset->id], $project->id);

            return $asset;
        });

        return response()->json(['data' => $asset]);
    }

    /**
     * Authorized permanent purge (separate assets.purge permission).
     * Blocks purge if any protected historical reference remains.
     */
    public function purge(Request $r, string $workspace, string $projectId, string $assetId)
    {
        abort_unless(Str::isUuid($assetId), 404);
        $validated = $r->validate([
            'confirm' => ['required', 'accepted'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        // 1. Validate & mark purge_requested / purging in PostgreSQL.
        $prep = DB::transaction(function () use ($r, $projectId, $assetId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'assets.purge']);

            $asset = Asset::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->lockForUpdate()
                ->findOrFail($assetId);

            if ($asset->lifecycle_state === 'purged') {
                return ['already_purged' => true, 'asset' => $asset];
            }
            abort_if(! in_array($asset->lifecycle_state, ['archived', 'trashed', 'purge_failed'], true), 409, 'Assets must be archived or trashed before permanent purge.');

            // Protected historical reference guard (DAM13).
            $hasProtected = AssetLink::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->where('asset_id', $asset->id)
                ->where('is_protected_reference', true)
                ->exists();
            abort_if($hasProtected, 409, 'Cannot purge asset referenced by protected historical records.');

            $versions = AssetVersion::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->where('asset_id', $asset->id)
                ->get();

            $requests = [];
            foreach ($versions as $ver) {
                $obj = AssetObject::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($ver->object_id);
                // Check if object is already purged or has an active purge request (DAM14).
                if ($obj->storage_state === 'purged') {
                    continue;
                }
                $sharedCount = AssetVersion::forWorkspace($this->c->workspace->id)
                    ->where('object_id', $obj->id)
                    ->where('asset_id', '!=', $asset->id)
                    ->whereHas('asset', fn ($q) => $q->where('lifecycle_state', '!=', 'purged'))
                    ->count();
                if ($sharedCount > 0) {
                    continue;
                }
                $existingReq = AssetPurgeRequest::forWorkspace($this->c->workspace->id)
                    ->where('object_id', $obj->id)
                    ->whereIn('status', ['requested', 'purging', 'purged'])
                    ->lockForUpdate()
                    ->first();
                abort_if($existingReq !== null, 409, 'A purge request for this storage object is already in progress or completed.');

                $pr = new AssetPurgeRequest;
                $pr->forceFill([
                    'id' => Str::uuid7()->toString(),
                    'workspace_id' => $this->c->workspace->id,
                    'project_id' => $project->id,
                    'asset_id' => $asset->id,
                    'object_id' => $obj->id,
                    'requested_by' => (int) auth()->id(),
                    'reason' => trim($validated['reason']),
                    'status' => 'purging',
                    'idempotency_key' => $r->header('Idempotency-Key'),
                ])->save();
                $requests[] = ['req_id' => $pr->id, 'object_id' => $obj->id, 'object_key' => $obj->object_key, 'bytes' => (int) ($obj->actual_byte_size ?? 0)];
            }

            $asset->lifecycle_state = 'purging';
            $asset->save();
            SecurityAudit::record($this->c->workspace, 'asset.purge_requested', $asset->id, [], ['objects' => count($requests)]);

            return ['already_purged' => false, 'asset' => $asset, 'requests' => $requests];
        });

        if ($prep['already_purged']) {
            return response()->json(['data' => $prep['asset']]);
        }

        // 2. Delete physical objects in MinIO OUTSIDE DB locks.
        $freedTotal = 0;
        $failed = false;
        foreach ($prep['requests'] as $item) {
            try {
                $this->storage->deleteObject($item['object_key']);
                DB::transaction(function () use ($item, &$freedTotal) {
                    $pr = AssetPurgeRequest::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($item['req_id']);
                    $obj = AssetObject::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($item['object_id']);
                    if ($obj->storage_state !== 'purged') {
                        $obj->storage_state = 'purged';
                        $obj->purged_at = now();
                        $obj->save();
                        $bytes = (int) ($obj->actual_byte_size ?? 0);
                        $this->quota->releaseCommittedForPurge($this->c->workspace->id, $bytes);
                        $pr->freed_bytes = $bytes;
                        $freedTotal += $bytes;
                    }
                    $pr->status = 'purged';
                    $pr->executed_at = now();
                    $pr->save();
                });
            } catch (\Throwable $e) {
                $failed = true;
                DB::transaction(function () use ($item, $e) {
                    $pr = AssetPurgeRequest::forWorkspace($this->c->workspace->id)->lockForUpdate()->find($item['req_id']);
                    if ($pr) {
                        $pr->status = 'failed';
                        $pr->error_message = mb_substr($e->getMessage(), 0, 500);
                        $pr->save();
                    }
                    $obj = AssetObject::forWorkspace($this->c->workspace->id)->lockForUpdate()->find($item['object_id']);
                    if ($obj) {
                        $obj->storage_state = 'purge_failed';
                        $obj->save();
                    }
                });
            }
        }

        $finalAsset = DB::transaction(function () use ($assetId, $failed, $freedTotal) {
            $asset = Asset::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($assetId);
            $asset->lifecycle_state = $failed ? 'purge_failed' : 'purged';
            if (! $failed) {
                $asset->purged_at = now();
            }
            $asset->version = (int) $asset->version + 1;
            $asset->save();

            SecurityAudit::record($this->c->workspace, $failed ? 'asset.purge_failed' : 'asset.purged', $asset->id, [], ['freed_bytes' => $freedTotal]);
            if (! $failed) {
                OutboxService::record($this->c->workspace, 'asset.purged', $asset->id, ['asset_id' => $asset->id, 'freed_bytes' => $freedTotal]);
            }

            return $asset;
        });

        return response()->json(['data' => $finalAsset, 'freed_bytes' => $freedTotal], $failed ? 502 : 200);
    }

    private function assertTargetEntityExists(string $workspaceId, string $projectId, string $entityType, string $entityId): bool
    {
        return match ($entityType) {
            'project' => $entityId === $projectId ? false : abort(404),
            'screenplay' => tap(false, fn () => Screenplay::forWorkspace($workspaceId)->where('project_id', $projectId)->findOrFail($entityId)),
            'screenplay_revision' => tap(true, fn () => ScreenplayRevision::forWorkspace($workspaceId)->where('project_id', $projectId)->findOrFail($entityId)),
            'scene' => tap(false, fn () => Scene::forWorkspace($workspaceId)->where('project_id', $projectId)->findOrFail($entityId)),
            'shot' => tap(false, fn () => Shot::forWorkspace($workspaceId)->where('project_id', $projectId)->findOrFail($entityId)),
            'shooting_day' => tap(false, fn () => ShootingDay::forWorkspace($workspaceId)->where('project_id', $projectId)->findOrFail($entityId)),
            'shot_execution' => tap(false, fn () => ShotExecution::forWorkspace($workspaceId)->where('project_id', $projectId)->findOrFail($entityId)),
            'take' => tap(false, fn () => Take::forWorkspace($workspaceId)->where('project_id', $projectId)->findOrFail($entityId)),
            'task' => tap(false, fn () => Task::forWorkspace($workspaceId)->where('project_id', $projectId)->findOrFail($entityId)),
            'postproduction_work_item' => tap(false, fn () => PostProductionWorkItem::forWorkspace($workspaceId)->where('project_id', $projectId)->findOrFail($entityId)),
            'postproduction_version' => (function () use ($workspaceId, $projectId, $entityId) {
                $v = PostProductionVersion::forWorkspace($workspaceId)->where('project_id', $projectId)->findOrFail($entityId);

                return in_array($v->status, ['submitted', 'approved', 'locked'], true);
            })(),
            'deliverable' => (function () use ($workspaceId, $projectId, $entityId) {
                $d = Deliverable::forWorkspace($workspaceId)->where('project_id', $projectId)->findOrFail($entityId);

                return in_array($d->status, ['delivered', 'accepted'], true);
            })(),
            default => abort(422, 'Unsupported entity type.'),
        };
    }
}
