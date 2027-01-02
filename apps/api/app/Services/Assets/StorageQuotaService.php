<?php

namespace App\Services\Assets;

use App\Models\StorageReservation;
use App\Models\WorkspaceStorageQuota;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Authoritative BIGINT workspace storage quota accounting.
 * Formula: available_bytes = quota_bytes - committed_bytes - reserved_bytes
 * Never uses floating-point arithmetic.
 */
class StorageQuotaService
{
    public function defaultQuotaBytes(): int
    {
        return (int) config('assets.default_quota_bytes', 10_737_418_240);
    }

    /**
     * Read-only summary — NEVER writes to the database on GET.
     *
     * @return array<string, mixed>
     */
    public function summary(string $workspaceId): array
    {
        $quota = WorkspaceStorageQuota::query()->where('workspace_id', $workspaceId)->first();
        if (! $quota) {
            $limit = $this->defaultQuotaBytes();

            return [
                'quota_bytes' => $limit,
                'committed_bytes' => 0,
                'reserved_bytes' => 0,
                'available_bytes' => $limit,
                'is_unlimited' => false,
                'unit_convention' => 'binary_iec',
                'provisioned' => false,
            ];
        }

        $available = $quota->is_unlimited
            ? null
            : max(0, (int) $quota->quota_bytes - (int) $quota->committed_bytes - (int) $quota->reserved_bytes);

        return [
            'quota_bytes' => $quota->quota_bytes,
            'committed_bytes' => (int) $quota->committed_bytes,
            'reserved_bytes' => (int) $quota->reserved_bytes,
            'available_bytes' => $available,
            'is_unlimited' => (bool) $quota->is_unlimited,
            'unit_convention' => 'binary_iec',
            'provisioned' => true,
            'version' => (int) $quota->version,
        ];
    }

    /**
     * Must be called inside an active DB transaction.
     * Uses atomic INSERT ... ON CONFLICT DO NOTHING then SELECT ... FOR UPDATE.
     */
    public function lockOrCreate(string $workspaceId): WorkspaceStorageQuota
    {
        $now = now();
        DB::table('workspace_storage_quotas')->insertOrIgnore([
            'id' => Str::uuid7()->toString(),
            'workspace_id' => $workspaceId,
            'quota_bytes' => $this->defaultQuotaBytes(),
            'committed_bytes' => 0,
            'reserved_bytes' => 0,
            'is_unlimited' => false,
            'version' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return WorkspaceStorageQuota::query()
            ->where('workspace_id', $workspaceId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    public function reserve(string $workspaceId, string $projectId, string $sessionId, int $bytes): StorageReservation
    {
        abort_if($bytes < 0, 422, 'Reserved bytes cannot be negative.');
        $quota = $this->lockOrCreate($workspaceId);

        if (! $quota->is_unlimited) {
            $limit = (int) $quota->quota_bytes;
            $used = (int) $quota->committed_bytes + (int) $quota->reserved_bytes;
            $available = $limit - $used;
            if ($bytes > $available) {
                abort(409, 'Insufficient workspace storage quota.');
            }
        }

        $quota->reserved_bytes = (int) $quota->reserved_bytes + $bytes;
        $quota->version = (int) $quota->version + 1;
        $quota->save();

        $res = new StorageReservation;
        $res->forceFill([
            'id' => Str::uuid7()->toString(),
            'workspace_id' => $workspaceId,
            'project_id' => $projectId,
            'session_id' => $sessionId,
            'reserved_bytes' => $bytes,
            'status' => 'reserved',
        ])->save();

        return $res;
    }

    public function commit(string $workspaceId, string $sessionId, int $actualBytes): void
    {
        $quota = $this->lockOrCreate($workspaceId);
        $res = StorageReservation::query()->where('session_id', $sessionId)->lockForUpdate()->first();
        if (! $res || $res->status !== 'reserved') {
            return; // Exactly-once guard
        }

        $reserved = (int) $res->reserved_bytes;
        if (! $quota->is_unlimited) {
            $netDelta = $actualBytes - $reserved;
            $projected = (int) $quota->committed_bytes + (int) $quota->reserved_bytes + $netDelta;
            if ($projected > (int) $quota->quota_bytes) {
                abort(409, 'Actual uploaded size exceeds available workspace storage quota.');
            }
        }

        $quota->reserved_bytes = max(0, (int) $quota->reserved_bytes - $reserved);
        $quota->committed_bytes = (int) $quota->committed_bytes + $actualBytes;
        $quota->version = (int) $quota->version + 1;
        $quota->save();

        $res->status = 'committed';
        $res->settled_at = now();
        $res->save();
    }

    public function release(string $workspaceId, string $sessionId): void
    {
        $quota = $this->lockOrCreate($workspaceId);
        $res = StorageReservation::query()->where('session_id', $sessionId)->lockForUpdate()->first();
        if (! $res || $res->status !== 'reserved') {
            return;
        }

        $quota->reserved_bytes = max(0, (int) $quota->reserved_bytes - (int) $res->reserved_bytes);
        $quota->version = (int) $quota->version + 1;
        $quota->save();

        $res->status = 'released';
        $res->settled_at = now();
        $res->save();
    }

    public function releaseCommittedForPurge(string $workspaceId, int $freedBytes): void
    {
        if ($freedBytes <= 0) {
            return;
        }
        $quota = $this->lockOrCreate($workspaceId);
        $quota->committed_bytes = max(0, (int) $quota->committed_bytes - $freedBytes);
        $quota->version = (int) $quota->version + 1;
        $quota->save();
    }

    public function updateLimit(string $workspaceId, ?int $quotaBytes, bool $isUnlimited, ?int $actorId): WorkspaceStorageQuota
    {
        $quota = $this->lockOrCreate($workspaceId);
        if (! $isUnlimited) {
            abort_if($quotaBytes === null || $quotaBytes < 0, 422, 'Quota bytes must be a non-negative integer.');
            $used = (int) $quota->committed_bytes + (int) $quota->reserved_bytes;
            if ($quotaBytes < $used) {
                abort(409, 'Quota limit cannot be lower than current committed plus reserved usage.');
            }
        }
        $quota->quota_bytes = $isUnlimited ? null : $quotaBytes;
        $quota->is_unlimited = $isUnlimited;
        $quota->updated_by = $actorId;
        $quota->version = (int) $quota->version + 1;
        $quota->save();

        return $quota;
    }
}
