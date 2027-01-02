<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesProject;
use App\Models\Asset;
use App\Models\AssetFolder;
use App\Services\Assets\AssetPolicyService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class AssetFolderController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c, private AssetPolicyService $policy) {}

    public function index(Request $r, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'assets.view']);

        $includeArchived = filter_var($r->query('include_archived', 'false'), FILTER_VALIDATE_BOOLEAN);
        $q = trim((string) $r->query('q', ''));

        $folders = AssetFolder::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->when(! $includeArchived, fn ($query) => $query->whereNull('archived_at'))
            ->when($q !== '', fn ($query) => $query->where('normalized_name', 'like', '%'.Str::lower($q).'%'))
            ->orderBy('depth')
            ->orderBy('normalized_name')
            ->get();

        return response()->json(['data' => $folders]);
    }

    public function store(Request $r, string $workspace, string $projectId)
    {
        $validated = $r->validate([
            'name' => ['required', 'string', 'max:160'],
            'parent_id' => ['nullable', 'uuid'],
        ]);

        $folder = DB::transaction(function () use ($projectId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'assets.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot create folders.');

            $name = trim($validated['name']);
            $normalized = $this->policy->normalizeName($name);
            abort_if($normalized === '', 422, 'Folder name is required.');

            $parentId = $validated['parent_id'] ?? null;
            $depth = 0;
            if ($parentId !== null) {
                $parent = AssetFolder::forWorkspace($this->c->workspace->id)
                    ->where('project_id', $project->id)
                    ->whereNull('archived_at')
                    ->lockForUpdate()
                    ->findOrFail($parentId);
                $depth = (int) $parent->depth + 1;
                abort_if($depth > (int) config('assets.max_folder_depth', 12), 422, 'Maximum folder nesting depth exceeded.');
            }

            $exists = AssetFolder::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->whereNull('archived_at')
                ->where('parent_id', $parentId)
                ->where('normalized_name', $normalized)
                ->exists();
            abort_if($exists, 409, 'A folder with this name already exists in this location.');

            $folder = new AssetFolder;
            $folder->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'parent_id' => $parentId,
                'name' => $name,
                'normalized_name' => $normalized,
                'depth' => $depth,
                'version' => 1,
                'created_by' => auth()->id(),
            ])->save();

            SecurityAudit::record($this->c->workspace, 'asset_folder.created', $folder->id, [], ['depth' => $depth]);

            return $folder;
        });

        return response()->json(['data' => $folder], 201);
    }

    public function update(Request $r, string $workspace, string $projectId, string $folderId)
    {
        abort_unless(Str::isUuid($folderId), 404);
        $validated = $r->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'parent_id' => ['sometimes', 'nullable', 'uuid'],
            'expected_version' => ['sometimes', 'integer', 'min:1'],
        ]);

        $folder = DB::transaction(function () use ($projectId, $folderId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'assets.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify folders.');

            // Lock all project folders consistently to serialize cycle checks (DAM02).
            $allFolders = AssetFolder::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            /** @var AssetFolder|null $folder */
            $folder = $allFolders->get($folderId);
            abort_if(! $folder, 404);
            abort_if($folder->archived_at !== null, 409, 'Archived folders cannot be modified.');

            if (isset($validated['expected_version']) && (int) $validated['expected_version'] !== (int) $folder->version) {
                abort(409, 'Folder version conflict.');
            }

            $newName = array_key_exists('name', $validated) ? trim((string) $validated['name']) : $folder->name;
            $newNorm = $this->policy->normalizeName($newName);
            abort_if($newNorm === '', 422, 'Folder name cannot be empty.');

            $newParentId = array_key_exists('parent_id', $validated) ? $validated['parent_id'] : $folder->parent_id;
            $newDepth = $folder->depth;

            if ($newParentId !== $folder->parent_id) {
                if ($newParentId !== null) {
                    abort_if($newParentId === $folder->id, 422, 'Folder cannot be its own parent.');
                    /** @var AssetFolder|null $target */
                    $target = $allFolders->get($newParentId);
                    abort_if(! $target || $target->archived_at !== null, 404, 'Target parent folder not found.');

                    // Cycle detection walking ancestors.
                    $cursor = $target;
                    $seen = 0;
                    while ($cursor !== null && $seen++ <= 50) {
                        if ($cursor->id === $folder->id) {
                            abort(409, 'Moving this folder here would create a cycle.');
                        }
                        $cursor = $cursor->parent_id ? $allFolders->get($cursor->parent_id) : null;
                    }
                    $newDepth = (int) $target->depth + 1;
                    abort_if($newDepth > (int) config('assets.max_folder_depth', 12), 422, 'Maximum folder nesting depth exceeded.');
                } else {
                    $newDepth = 0;
                }
            }

            $dup = $allFolders->first(function (AssetFolder $f) use ($folder, $newParentId, $newNorm) {
                return $f->id !== $folder->id && $f->archived_at === null && $f->parent_id === $newParentId && $f->normalized_name === $newNorm;
            });
            abort_if($dup !== null, 409, 'A folder with this name already exists in the target location.');

            $depthDelta = $newDepth - (int) $folder->depth;
            $folder->name = $newName;
            $folder->normalized_name = $newNorm;
            $folder->parent_id = $newParentId;
            $folder->depth = $newDepth;
            $folder->version = (int) $folder->version + 1;
            $folder->save();

            if ($depthDelta !== 0) {
                $this->updateDescendantDepths($allFolders, $folder->id, $newDepth);
            }

            SecurityAudit::record($this->c->workspace, 'asset_folder.updated', $folder->id, [], ['depth' => $newDepth]);

            return $folder;
        });

        return response()->json(['data' => $folder]);
    }

    public function archive(string $workspace, string $projectId, string $folderId)
    {
        abort_unless(Str::isUuid($folderId), 404);
        $folder = DB::transaction(function () use ($projectId, $folderId) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'assets.archive']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify folders.');

            $folder = AssetFolder::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->lockForUpdate()
                ->findOrFail($folderId);
            if ($folder->archived_at !== null) {
                return $folder;
            }

            $hasChildren = AssetFolder::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->where('parent_id', $folder->id)
                ->whereNull('archived_at')
                ->exists();
            $hasAssets = Asset::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->where('folder_id', $folder->id)
                ->where('lifecycle_state', 'active')
                ->exists();
            abort_if($hasChildren || $hasAssets, 409, 'Cannot archive a non-empty folder. Move or archive its contents first.');

            $folder->archived_at = now();
            $folder->archived_by = auth()->id();
            $folder->version = (int) $folder->version + 1;
            $folder->save();

            SecurityAudit::record($this->c->workspace, 'asset_folder.archived', $folder->id);

            return $folder;
        });

        return response()->json(['data' => $folder]);
    }

    public function restore(string $workspace, string $projectId, string $folderId)
    {
        abort_unless(Str::isUuid($folderId), 404);
        $folder = DB::transaction(function () use ($projectId, $folderId) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'assets.archive']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot restore folders.');

            $folder = AssetFolder::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->lockForUpdate()
                ->findOrFail($folderId);
            if ($folder->archived_at === null) {
                return $folder;
            }

            if ($folder->parent_id !== null) {
                $parent = AssetFolder::forWorkspace($this->c->workspace->id)
                    ->where('project_id', $project->id)
                    ->find($folder->parent_id);
                if (! $parent || $parent->archived_at !== null) {
                    $folder->parent_id = null;
                    $folder->depth = 0;
                }
            }

            $dup = AssetFolder::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->whereNull('archived_at')
                ->where('parent_id', $folder->parent_id)
                ->where('normalized_name', $folder->normalized_name)
                ->where('id', '!=', $folder->id)
                ->exists();
            abort_if($dup, 409, 'An active folder with this name already exists in the restore location.');

            $folder->archived_at = null;
            $folder->archived_by = null;
            $folder->version = (int) $folder->version + 1;
            $folder->save();

            SecurityAudit::record($this->c->workspace, 'asset_folder.restored', $folder->id);

            return $folder;
        });

        return response()->json(['data' => $folder]);
    }

    private function updateDescendantDepths($allFolders, string $parentId, int $parentDepth): void
    {
        foreach ($allFolders as $child) {
            if ($child->parent_id === $parentId) {
                $newDepth = $parentDepth + 1;
                abort_if($newDepth > (int) config('assets.max_folder_depth', 12), 422, 'Move would exceed maximum folder depth for nested subfolders.');
                $child->depth = $newDepth;
                $child->save();
                $this->updateDescendantDepths($allFolders, $child->id, $newDepth);
            }
        }
    }
}
