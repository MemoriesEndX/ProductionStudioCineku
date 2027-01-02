<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesProject;
use App\Models\Asset;
use App\Models\AssetObject;
use App\Models\AssetVersion;
use App\Models\Project;
use App\Services\Assets\AssetPolicyService;
use App\Services\Assets\AssetReconciliationService;
use App\Services\Assets\AssetStorageService;
use App\Services\Assets\StorageQuotaService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class AssetAccessController
{
    use ResolvesProject;

    public function __construct(
        private TenantContext $c,
        private AssetPolicyService $policy,
        private AssetStorageService $storage,
        private StorageQuotaService $quota,
        private AssetReconciliationService $reconcile,
    ) {}

    public function preview(Request $r, string $workspace, string $projectId, string $assetId)
    {
        [$asset, $version] = $this->resolveAuthorizedVersion($projectId, $assetId, $r->query('version_id'));
        $mode = $this->policy->previewModeForExtension($version->extension);

        if ($mode === 'download_only') {
            return response()->json(['data' => [
                'previewable' => false,
                'preview_mode' => 'download_only',
                'mime_type' => $version->mime_type,
                'reason' => 'Format is download-only for browser safety or compatibility.',
            ]]);
        }

        // Return authenticated proxy stream URL for immediate revocation compatibility.
        $url = "/api/v1/workspaces/{$this->c->workspace->id}/projects/{$projectId}/assets/{$asset->id}/stream?version_id={$version->id}";

        return response()->json(['data' => [
            'previewable' => true,
            'preview_mode' => $mode,
            'mime_type' => $version->mime_type,
            'byte_size' => (int) $version->byte_size,
            'stream_url' => $url,
            'scan_status' => $version->scan_status,
            'verification_status' => $version->verification_status,
        ]]);
    }

    public function download(Request $r, string $workspace, string $projectId, string $assetId)
    {
        [$asset, $version] = $this->resolveAuthorizedVersion($projectId, $assetId, $r->query('version_id'));
        $disposition = $this->policy->contentDisposition($version->original_filename, false);

        // Sensitive assets use authenticated streaming proxy for immediate revocation.
        if ($asset->is_sensitive) {
            return response()->json(['data' => [
                'mode' => 'authenticated_proxy',
                'url' => "/api/v1/workspaces/{$this->c->workspace->id}/projects/{$projectId}/assets/{$asset->id}/stream?version_id={$version->id}&download=1",
                'expires_at' => null,
                'revocation' => 'immediate',
            ]]);
        }

        $presigned = $this->storage->presignedGetUrl(
            $version->object->object_key,
            $disposition,
            $version->mime_type,
            $r->getSchemeAndHttpHost(),
        );

        return response()->json(['data' => [
            'mode' => 'presigned_get',
            'url' => $presigned['url'],
            'expires_at' => $presigned['expires_at'],
            'revocation' => 'valid_until_expiry',
        ]]);
    }

    /**
     * Authenticated streaming proxy with safe headers and HTTP Range support.
     */
    public function stream(Request $r, string $workspace, string $projectId, string $assetId)
    {
        [$asset, $version] = $this->resolveAuthorizedVersion($projectId, $assetId, $r->query('version_id'));
        $isDownload = filter_var($r->query('download', 'false'), FILTER_VALIDATE_BOOLEAN);
        $mode = $this->policy->previewModeForExtension($version->extension);
        $inline = ! $isDownload && $mode !== 'download_only';
        $disposition = $this->policy->contentDisposition($version->original_filename, $inline);

        $range = $r->header('Range');
        $obj = $this->storage->getObjectRange($version->object->object_key, $range);
        $body = $obj['body'];

        $headers = [
            'Content-Type' => $version->mime_type,
            'Content-Disposition' => $disposition,
            'Content-Length' => (string) $obj['content_length'],
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Accept-Ranges' => 'bytes',
        ];
        if ($obj['content_range']) {
            $headers['Content-Range'] = $obj['content_range'];
        }

        return response()->stream(function () use ($body) {
            while (! $body->eof()) {
                echo $body->read(262144);
                flush();
            }
        }, $obj['status'], $headers);
    }

    public function quota()
    {
        Gate::authorize('perform', [$this->c->workspace, 'assets.view']);

        $summary = $this->quota->summary($this->c->workspace->id);

        // Include breakdown only for projects the actor can actually view (no restricted project leaks).
        $visibleProjects = Project::forWorkspace($this->c->workspace->id)
            ->get()
            ->filter(fn (Project $p) => Gate::allows('view', $p));

        $usageByProject = AssetObject::forWorkspace($this->c->workspace->id)
            ->whereIn('project_id', $visibleProjects->pluck('id'))
            ->whereIn('storage_state', ['stored', 'verified', 'purge_failed'])
            ->selectRaw('project_id, COALESCE(SUM(actual_byte_size), 0) AS bytes')
            ->groupBy('project_id')
            ->pluck('bytes', 'project_id');

        $summary['projects'] = $visibleProjects->map(fn (Project $p) => [
            'project_id' => $p->id,
            'title' => $p->title,
            'committed_bytes' => (int) ($usageByProject[$p->id] ?? 0),
        ])->values();

        return response()->json(['data' => $summary]);
    }

    public function updateQuota(Request $r)
    {
        Gate::authorize('perform', [$this->c->workspace, 'storage.quotas.manage']);
        $validated = $r->validate([
            'quota_bytes' => ['nullable', 'integer', 'min:0'],
            'is_unlimited' => ['required', 'boolean'],
        ]);

        $quota = DB::transaction(function () use ($validated) {
            $q = $this->quota->updateLimit(
                $this->c->workspace->id,
                isset($validated['quota_bytes']) ? (int) $validated['quota_bytes'] : null,
                (bool) $validated['is_unlimited'],
                auth()->id(),
            );
            SecurityAudit::record($this->c->workspace, 'storage.quota_updated', $q->id, [], [
                'quota_bytes' => $q->quota_bytes,
                'is_unlimited' => $q->is_unlimited,
            ]);

            return $q;
        });

        return response()->json(['data' => $this->quota->summary($this->c->workspace->id)]);
    }

    public function reconciliation(Request $r)
    {
        Gate::authorize('perform', [$this->c->workspace, 'storage.quotas.manage']);
        $projectId = $r->query('project_id');
        if ($projectId !== null && ! Str::isUuid((string) $projectId)) {
            abort(422, 'Invalid project_id.');
        }

        $report = $this->reconcile->report($this->c->workspace->id, $projectId ? (string) $projectId : null);

        return response()->json(['data' => $report]);
    }

    /**
     * @return array{0: Asset, 1: AssetVersion}
     */
    private function resolveAuthorizedVersion(string $projectId, string $assetId, mixed $versionId): array
    {
        abort_unless(Str::isUuid($assetId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'assets.download']);

        $asset = Asset::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->findOrFail($assetId);

        abort_if($asset->lifecycle_state === 'purged', 404, 'Asset has been permanently purged.');

        if ($asset->is_sensitive) {
            Gate::authorize('perform', [$this->c->workspace, 'crew.contracts.view']);
        }

        $vid = is_string($versionId) && Str::isUuid($versionId) ? $versionId : $asset->current_version_id;
        abort_if(! $vid, 404, 'No finalized version exists for this asset.');

        $version = AssetVersion::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->where('asset_id', $asset->id)
            ->with('object')
            ->findOrFail($vid);

        abort_if(! $version->object || $version->object->storage_state === 'purged', 404, 'Stored object is no longer available.');

        return [$asset, $version];
    }
}
