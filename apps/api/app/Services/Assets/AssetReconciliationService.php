<?php

namespace App\Services\Assets;

use App\Models\AssetObject;
use App\Models\AssetPurgeRequest;
use App\Models\AssetUploadSession;
use App\Models\AssetVersion;
use App\Models\StorageReservation;
use App\Models\WorkspaceStorageQuota;

/**
 * Bounded dry-run storage reconciliation between PostgreSQL metadata and MinIO.
 * Never deletes unknown objects automatically.
 */
class AssetReconciliationService
{
    public function __construct(private AssetStorageService $storage) {}

    /**
     * @return array<string, mixed>
     */
    public function report(string $workspaceId, ?string $projectId = null, int $limit = 100): array
    {
        $missingObjects = [];
        $versionQuery = AssetVersion::forWorkspace($workspaceId)
            ->with('object')
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->orderByDesc('created_at')
            ->limit($limit);

        foreach ($versionQuery->get() as $version) {
            $obj = $version->object;
            if (! $obj || $obj->storage_state === 'purged') {
                continue;
            }
            if (! $this->storage->headObject($obj->object_key)) {
                $missingObjects[] = [
                    'asset_version_id' => $version->id,
                    'asset_id' => $version->asset_id,
                    'object_id' => $obj->id,
                ];
            }
        }

        $expiredSessions = AssetUploadSession::forWorkspace($workspaceId)
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->whereIn('status', ['initiated', 'uploading', 'uploaded', 'verifying'])
            ->where('expires_at', '<', now())
            ->limit($limit)
            ->get(['id', 'project_id', 'status', 'expires_at', 'expected_byte_size'])
            ->toArray();

        $failedPurges = AssetPurgeRequest::forWorkspace($workspaceId)
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->where('status', 'failed')
            ->limit($limit)
            ->get(['id', 'asset_id', 'object_id', 'error_message', 'updated_at'])
            ->toArray();

        $quota = WorkspaceStorageQuota::query()->where('workspace_id', $workspaceId)->first();
        $actualCommitted = (int) AssetObject::forWorkspace($workspaceId)
            ->whereIn('storage_state', ['stored', 'verified', 'purge_failed'])
            ->sum('actual_byte_size');
        $actualReserved = (int) StorageReservation::forWorkspace($workspaceId)
            ->where('status', 'reserved')
            ->sum('reserved_bytes');

        $quotaMismatch = null;
        if ($quota && ((int) $quota->committed_bytes !== $actualCommitted || (int) $quota->reserved_bytes !== $actualReserved)) {
            $quotaMismatch = [
                'recorded_committed_bytes' => (int) $quota->committed_bytes,
                'recomputed_committed_bytes' => $actualCommitted,
                'recorded_reserved_bytes' => (int) $quota->reserved_bytes,
                'recomputed_reserved_bytes' => $actualReserved,
            ];
        }

        return [
            'dry_run' => true,
            'missing_objects' => $missingObjects,
            'expired_sessions' => $expiredSessions,
            'failed_purges' => $failedPurges,
            'quota_mismatch' => $quotaMismatch,
            'has_issues' => count($missingObjects) > 0 || count($expiredSessions) > 0 || count($failedPurges) > 0 || $quotaMismatch !== null,
        ];
    }
}
