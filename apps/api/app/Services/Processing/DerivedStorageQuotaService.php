<?php

namespace App\Services\Processing;

use App\Models\DerivedStorageReservation;
use App\Services\Assets\StorageQuotaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Exact BIGINT byte quota accounting for Engine-generated derived media artifacts.
 * Reuses the authoritative workspace_storage_quotas table owned by Laravel.
 */
class DerivedStorageQuotaService
{
    public function __construct(private StorageQuotaService $quota) {}

    public function reserve(string $workspaceId, string $projectId, string $assetVersionId, int $bytes, ?string $processingRequestId = null): DerivedStorageReservation
    {
        $bytes = max(0, $bytes);

        return DB::transaction(function () use ($workspaceId, $projectId, $assetVersionId, $bytes, $processingRequestId) {
            $lockedQuota = $this->quota->lockOrCreate($workspaceId);
            if ($bytes > 0) {
                $available = (int) $lockedQuota->quota_bytes - (int) $lockedQuota->committed_bytes - (int) $lockedQuota->reserved_bytes;
                abort_if($available < $bytes, 422, 'Insufficient workspace storage quota for derived media processing.');
                $lockedQuota->reserved_bytes = (int) $lockedQuota->reserved_bytes + $bytes;
                $lockedQuota->save();
            }

            $res = new DerivedStorageReservation;
            $res->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $workspaceId,
                'project_id' => $projectId,
                'asset_version_id' => $assetVersionId,
                'processing_request_id' => $processingRequestId,
                'reserved_bytes' => $bytes,
                'committed_bytes' => 0,
                'status' => 'reserved',
                'expires_at' => now()->addSeconds((int) config('processing.derived_reservation_ttl_seconds', 3600)),
            ])->save();

            return $res;
        });
    }

    /**
     * Converts a derived storage reservation to committed_bytes exactly once.
     * Example: quota=1B, committed=600M, reserved=100M, derived reservation=50M (total reserved=150M).
     * Actual output=30M -> committed=630M, reserved=100M, available=270M.
     */
    public function commit(string $workspaceId, string $reservationId, int $actualBytes): bool
    {
        return DB::transaction(function () use ($workspaceId, $reservationId, $actualBytes) {
            $lockedQuota = $this->quota->lockOrCreate($workspaceId);
            $res = DerivedStorageReservation::forWorkspace($workspaceId)->lockForUpdate()->find($reservationId);
            if (! $res || $res->status !== 'reserved') {
                return false;
            }

            $reserved = (int) $res->reserved_bytes;
            $actual = max(0, $actualBytes);

            $lockedQuota->reserved_bytes = max(0, (int) $lockedQuota->reserved_bytes - $reserved);
            $lockedQuota->committed_bytes = (int) $lockedQuota->committed_bytes + $actual;
            $lockedQuota->save();

            $res->committed_bytes = $actual;
            $res->status = 'committed';
            $res->committed_at = now();
            $res->save();

            return true;
        });
    }

    public function release(string $workspaceId, string $reservationId): bool
    {
        return DB::transaction(function () use ($workspaceId, $reservationId) {
            $lockedQuota = $this->quota->lockOrCreate($workspaceId);
            $res = DerivedStorageReservation::forWorkspace($workspaceId)->lockForUpdate()->find($reservationId);
            if (! $res || $res->status !== 'reserved') {
                return false;
            }

            $lockedQuota->reserved_bytes = max(0, (int) $lockedQuota->reserved_bytes - (int) $res->reserved_bytes);
            $lockedQuota->save();

            $res->status = 'released';
            $res->released_at = now();
            $res->save();

            return true;
        });
    }
}
