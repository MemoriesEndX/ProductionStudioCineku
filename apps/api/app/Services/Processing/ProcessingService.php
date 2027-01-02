<?php

namespace App\Services\Processing;

use App\Models\Asset;
use App\Models\AssetVersion;
use App\Models\AssetVersionMediaMetadata;
use App\Models\DerivedAssetArtifact;
use App\Models\MediaProcessingRequest;
use App\Models\Project;
use App\Models\Workspace;
use App\Services\OutboxService;
use App\Services\SecurityAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Authoritative Studio orchestrator for media processing requests,
 * cancellation, retries, and idempotent Engine result registration.
 */
class ProcessingService
{
    public function __construct(private DerivedStorageQuotaService $derivedQuota) {}

    public function logicalKey(string $assetVersionId, string $jobType, string $profile, string $version, bool $isReprocess = false): string
    {
        $base = "{$assetVersionId}:{$jobType}:{$profile}:{$version}";

        return $isReprocess ? $base.':re:'.Str::uuid7()->toString() : $base;
    }

    public function requestProcessing(
        Workspace $workspace,
        Project $project,
        AssetVersion $assetVersion,
        string $jobType,
        int $actorId,
        ?string $profile = null,
        bool $isReprocess = false,
        ?string $idempotencyKey = null,
    ): MediaProcessingRequest {
        $allowedTypes = ['media_metadata', 'image_thumbnail', 'video_thumbnail', 'video_proxy', 'audio_waveform', 'analytics_projection'];
        abort_unless(in_array($jobType, $allowedTypes, true), 422, 'Unsupported processing job type.');

        $profile = $profile ?: (string) config("processing.profiles.{$jobType}", 'default');
        $procVersion = (string) config('processing.processor_version', '1.0.0');
        $estimatedBytes = (int) config("processing.estimated_bytes.{$jobType}", 0);

        return DB::transaction(function () use ($workspace, $project, $assetVersion, $jobType, $actorId, $profile, $procVersion, $estimatedBytes, $isReprocess, $idempotencyKey) {
            $lockedProject = Project::forWorkspace($workspace->id)->lockForUpdate()->findOrFail($project->id);
            abort_if($lockedProject->archived_at !== null, 409, 'Archived projects cannot request media processing.');

            $asset = Asset::forWorkspace($workspace->id)
                ->where('project_id', $lockedProject->id)
                ->lockForUpdate()
                ->findOrFail($assetVersion->asset_id);
            abort_if($asset->lifecycle_state !== 'active', 409, 'Only active assets are eligible for processing.');
            abort_if($asset->is_sensitive || $asset->category === 'contract_document', 403, 'Sensitive contract documents are excluded from automated media processing.');

            $version = AssetVersion::forWorkspace($workspace->id)
                ->where('project_id', $lockedProject->id)
                ->with('object')
                ->findOrFail($assetVersion->id);
            abort_if($version->verification_status !== 'verified', 409, 'Only verified asset versions can be processed.');
            abort_if(! $version->object || ! $version->checksum_sha256, 409, 'Source asset object checksum is missing.');

            $logicalKey = $this->logicalKey($version->id, $jobType, $profile, $procVersion, $isReprocess);
            if (! $isReprocess) {
                $existing = MediaProcessingRequest::forWorkspace($workspace->id)
                    ->where('logical_key', $logicalKey)
                    ->lockForUpdate()
                    ->first();
                if ($existing) {
                    return $existing;
                }
            }

            $requestId = Str::uuid7()->toString();
            $correlationId = Str::uuid7()->toString();

            $reservationId = null;
            if ($estimatedBytes > 0) {
                $res = $this->derivedQuota->reserve($workspace->id, $lockedProject->id, $version->id, $estimatedBytes, $requestId);
                $reservationId = $res->id;
            }

            $req = new MediaProcessingRequest;
            $req->forceFill([
                'id' => $requestId,
                'workspace_id' => $workspace->id,
                'project_id' => $lockedProject->id,
                'asset_id' => $asset->id,
                'asset_version_id' => $version->id,
                'job_type' => $jobType,
                'processor_profile' => $profile,
                'processor_version' => $procVersion,
                'logical_key' => $logicalKey,
                'status' => 'queued',
                'max_attempts' => (int) config('processing.default_max_attempts', 3),
                'idempotency_key' => $idempotencyKey,
                'requested_by' => $actorId,
                'storage_reservation_id' => $reservationId,
                'reserved_bytes' => $estimatedBytes,
                'is_reprocess' => $isReprocess,
                'correlation_id' => $correlationId,
            ])->save();

            OutboxService::record($workspace, 'media.processing.requested', $req->id, [
                'request_id' => $req->id,
                'asset_id' => $asset->id,
                'asset_version_id' => $version->id,
                'job_type' => $jobType,
                'processor_profile' => $profile,
                'processor_version' => $procVersion,
                'logical_key' => $logicalKey,
                'source_object_key' => $version->object->object_key,
                'source_checksum_sha256' => $version->checksum_sha256,
                'source_mime_type' => $version->mime_type,
                'source_byte_size' => (int) $version->byte_size,
                'max_attempts' => (int) $req->max_attempts,
                'is_reprocess' => $isReprocess,
                'storage_reservation_id' => $reservationId,
                'reserved_bytes' => $estimatedBytes,
                'requested_by_user_id' => (string) $actorId,
            ], $lockedProject->id);

            SecurityAudit::record($workspace, 'asset.processing_requested', $req->id, [], [
                'job_type' => $jobType,
                'asset_version_id' => $version->id,
            ]);

            return $req;
        });
    }

    public function requestCancellation(Workspace $workspace, MediaProcessingRequest $request, int $actorId, ?string $reason = null): MediaProcessingRequest
    {
        return DB::transaction(function () use ($workspace, $request, $actorId, $reason) {
            $req = MediaProcessingRequest::forWorkspace($workspace->id)->lockForUpdate()->findOrFail($request->id);
            if ($req->status === 'cancelled' || $req->status === 'cancellation_requested') {
                return $req;
            }
            abort_if($req->status === 'succeeded', 409, 'Completed processing jobs cannot be cancelled.');
            abort_if($req->status === 'failed', 409, 'Failed processing jobs cannot be cancelled.');

            if ($req->status === 'queued') {
                $req->status = 'cancelled';
                $req->cancelled_at = now();
                if ($req->storage_reservation_id) {
                    $this->derivedQuota->release($workspace->id, $req->storage_reservation_id);
                }
            } else {
                $req->status = 'cancellation_requested';
            }
            $req->cancel_requested_by = $actorId;
            $req->cancel_requested_at = now();
            $req->save();

            OutboxService::record($workspace, 'media.processing.cancel_requested', $req->id, [
                'request_id' => $req->id,
                'engine_job_id' => $req->engine_job_id,
                'logical_key' => $req->logical_key,
                'reason' => $reason ? mb_substr($reason, 0, 280) : 'cancelled by user',
                'requested_by_user_id' => (string) $actorId,
            ], $req->project_id);

            SecurityAudit::record($workspace, 'asset.processing_cancelled', $req->id, [], ['status' => $req->status]);

            return $req;
        });
    }

    public function retryFailed(Workspace $workspace, MediaProcessingRequest $request, int $actorId): MediaProcessingRequest
    {
        return DB::transaction(function () use ($workspace, $request, $actorId) {
            $req = MediaProcessingRequest::forWorkspace($workspace->id)->lockForUpdate()->findOrFail($request->id);
            abort_if($req->status !== 'failed', 409, 'Only failed processing jobs can be retried.');

            $version = AssetVersion::forWorkspace($workspace->id)->with('object')->findOrFail($req->asset_version_id);
            $asset = Asset::forWorkspace($workspace->id)->findOrFail($req->asset_id);
            abort_if($asset->lifecycle_state !== 'active', 409, 'Cannot retry processing for a non-active asset.');

            $estimatedBytes = (int) config("processing.estimated_bytes.{$req->job_type}", 0);
            $reservationId = null;
            if ($estimatedBytes > 0) {
                $res = $this->derivedQuota->reserve($workspace->id, $req->project_id, $version->id, $estimatedBytes, $req->id);
                $reservationId = $res->id;
            }

            $newLogicalKey = $this->logicalKey($version->id, $req->job_type, $req->processor_profile, $req->processor_version, true);
            $req->status = 'queued';
            $req->logical_key = $newLogicalKey;
            $req->error_code = null;
            $req->error_message = null;
            $req->progress_percent = null;
            $req->storage_reservation_id = $reservationId;
            $req->reserved_bytes = $estimatedBytes;
            $req->save();

            OutboxService::record($workspace, 'media.processing.requested', $req->id, [
                'request_id' => $req->id,
                'asset_id' => $asset->id,
                'asset_version_id' => $version->id,
                'job_type' => $req->job_type,
                'processor_profile' => $req->processor_profile,
                'processor_version' => $req->processor_version,
                'logical_key' => $newLogicalKey,
                'source_object_key' => $version->object->object_key,
                'source_checksum_sha256' => $version->checksum_sha256,
                'source_mime_type' => $version->mime_type,
                'source_byte_size' => (int) $version->byte_size,
                'max_attempts' => (int) $req->max_attempts,
                'is_reprocess' => true,
                'storage_reservation_id' => $reservationId,
                'reserved_bytes' => $estimatedBytes,
                'requested_by_user_id' => (string) $actorId,
            ], $req->project_id);

            SecurityAudit::record($workspace, 'asset.processing_retried', $req->id, [], ['job_type' => $req->job_type]);

            return $req;
        });
    }

    /**
     * Idempotently consumes and validates an Engine result event.
     * Enforces exact workspace, project, asset_version, cancellation state, and quota accounting.
     *
     * @param  array<string, mixed>  $envelope
     */
    public function consumeEngineResult(array $envelope): string
    {
        $eventId = (string) ($envelope['event_id'] ?? '');
        $eventType = (string) ($envelope['event_type'] ?? '');
        $workspaceId = (string) ($envelope['workspace_id'] ?? '');
        $projectId = isset($envelope['project_id']) ? (string) $envelope['project_id'] : null;
        $payload = (array) ($envelope['payload'] ?? []);

        if ($eventId === '' || $workspaceId === '' || empty($payload['logical_key'])) {
            return 'rejected';
        }

        return DB::transaction(function () use ($eventId, $eventType, $envelope, $workspaceId, $projectId, $payload) {
            $inserted = DB::table('processed_engine_events')->insertOrIgnore([
                'event_id' => $eventId,
                'event_type' => $eventType,
                'schema_version' => (int) ($envelope['schema_version'] ?? 1),
                'workspace_id' => $workspaceId,
                'project_id' => $projectId,
                'outcome' => 'accepted',
                'processed_at' => now(),
            ]);
            if ($inserted === 0) {
                return 'duplicate';
            }

            $req = MediaProcessingRequest::forWorkspace($workspaceId)
                ->where('logical_key', (string) $payload['logical_key'])
                ->lockForUpdate()
                ->first();
            if (! $req) {
                return 'ignored';
            }

            // Reject if already purged/deleted source asset
            $asset = Asset::forWorkspace($workspaceId)->find($req->asset_id);
            if (! $asset || $asset->lifecycle_state === 'purged') {
                if ($req->storage_reservation_id) {
                    $this->derivedQuota->release($workspaceId, $req->storage_reservation_id);
                }

                return 'rejected_purged';
            }

            $newStatus = (string) ($payload['status'] ?? $req->status);
            $req->engine_job_id = $payload['engine_job_id'] ?? $req->engine_job_id;
            $req->attempt_count = (int) ($payload['attempt_count'] ?? $req->attempt_count);

            if ($newStatus === 'running' && in_array($req->status, ['queued', 'retry_scheduled'], true)) {
                $req->status = 'running';
                $req->save();

                return 'updated';
            }

            if ($newStatus === 'cancelled') {
                if ($req->status !== 'succeeded') {
                    $req->status = 'cancelled';
                    $req->cancelled_at = $req->cancelled_at ?: now();
                    $req->save();
                    if ($req->storage_reservation_id) {
                        $this->derivedQuota->release($workspaceId, $req->storage_reservation_id);
                    }
                }

                return 'cancelled';
            }

            if ($newStatus === 'failed' || $newStatus === 'retry_scheduled') {
                if ($req->status !== 'succeeded' && $req->status !== 'cancelled') {
                    $req->status = $newStatus;
                    $req->error_code = $payload['error_code'] ?? null;
                    $req->error_message = isset($payload['error_message']) ? mb_substr((string) $payload['error_message'], 0, 500) : null;
                    $req->save();
                    if ($newStatus === 'failed' && $req->storage_reservation_id) {
                        $this->derivedQuota->release($workspaceId, $req->storage_reservation_id);
                    }
                }

                return $newStatus;
            }

            if ($newStatus === 'succeeded') {
                if ($req->status === 'cancelled') {
                    if ($req->storage_reservation_id) {
                        $this->derivedQuota->release($workspaceId, $req->storage_reservation_id);
                    }

                    return 'rejected_cancelled';
                }

                // Register derived artifact idempotently
                if (! empty($payload['artifact']) && is_array($payload['artifact'])) {
                    $art = $payload['artifact'];
                    $byteSize = max(0, (int) ($art['byte_size'] ?? 0));
                    $objectKey = (string) ($art['object_key'] ?? '');
                    if ($objectKey === '' || ! str_starts_with($objectKey, 'derived/')) {
                        return 'rejected_invalid_key';
                    }
                    $exists = DerivedAssetArtifact::forWorkspace($workspaceId)
                        ->where('asset_version_id', $req->asset_version_id)
                        ->where('artifact_type', (string) $art['artifact_type'])
                        ->where('processor_profile', $req->processor_profile)
                        ->where('processor_version', $req->processor_version)
                        ->exists();

                    if (! $exists) {
                        $rec = new DerivedAssetArtifact;
                        $rec->forceFill([
                            'id' => Str::uuid7()->toString(),
                            'workspace_id' => $workspaceId,
                            'project_id' => $req->project_id,
                            'asset_id' => $req->asset_id,
                            'asset_version_id' => $req->asset_version_id,
                            'processing_request_id' => $req->id,
                            'engine_artifact_id' => $art['engine_artifact_id'] ?? null,
                            'artifact_type' => (string) $art['artifact_type'],
                            'processor_profile' => $req->processor_profile,
                            'processor_version' => $req->processor_version,
                            'object_key' => $objectKey,
                            'byte_size' => $byteSize,
                            'mime_type' => (string) ($art['mime_type'] ?? 'application/octet-stream'),
                            'checksum_sha256' => strtolower((string) ($art['checksum_sha256'] ?? '')),
                            'width' => $art['width'] ?? null,
                            'height' => $art['height'] ?? null,
                            'duration_ms' => $art['duration_ms'] ?? null,
                            'status' => 'ready',
                            'metadata' => (object) (empty($art['metadata']) ? [] : (array) $art['metadata']),
                            'registered_at' => now(),
                        ])->save();

                        if ($req->storage_reservation_id) {
                            $this->derivedQuota->commit($workspaceId, $req->storage_reservation_id, $byteSize);
                        }
                    }
                }

                // Persist verified technical metadata idempotently
                if (! empty($payload['media_metadata']) && is_array($payload['media_metadata'])) {
                    $m = $payload['media_metadata'];
                    $metaRec = AssetVersionMediaMetadata::forWorkspace($workspaceId)
                        ->where('asset_version_id', $req->asset_version_id)
                        ->first() ?? new AssetVersionMediaMetadata;
                    $metaRec->forceFill([
                        'id' => $metaRec->exists ? $metaRec->id : Str::uuid7()->toString(),
                        'workspace_id' => $workspaceId,
                        'project_id' => $req->project_id,
                        'asset_id' => $req->asset_id,
                        'asset_version_id' => $req->asset_version_id,
                        'processing_request_id' => $req->id,
                        'container_format' => $m['container_format'] ?? null,
                        'duration_ms' => $m['duration_ms'] ?? null,
                        'byte_size' => $m['byte_size'] ?? null,
                        'overall_bitrate' => $m['overall_bitrate'] ?? null,
                        'video_codec' => $m['video_codec'] ?? null,
                        'audio_codec' => $m['audio_codec'] ?? null,
                        'width' => $m['width'] ?? null,
                        'height' => $m['height'] ?? null,
                        'pixel_format' => $m['pixel_format'] ?? null,
                        'frame_rate_num' => $m['frame_rate_num'] ?? null,
                        'frame_rate_den' => $m['frame_rate_den'] ?? null,
                        'avg_frame_rate' => $m['avg_frame_rate'] ?? null,
                        'sample_rate' => $m['sample_rate'] ?? null,
                        'channel_count' => $m['channel_count'] ?? null,
                        'stream_count' => (int) ($m['stream_count'] ?? 0),
                        'rotation' => $m['rotation'] ?? null,
                        'color_space' => $m['color_space'] ?? null,
                        'color_transfer' => $m['color_transfer'] ?? null,
                        'color_primaries' => $m['color_primaries'] ?? null,
                        'time_base' => $m['time_base'] ?? null,
                        'timecode' => $m['timecode'] ?? null,
                        'has_video' => (bool) ($m['has_video'] ?? false),
                        'has_audio' => (bool) ($m['has_audio'] ?? false),
                        'is_vfr' => (bool) ($m['is_vfr'] ?? false),
                        'extracted_at' => now(),
                    ])->save();
                }

                $req->status = 'succeeded';
                $req->progress_percent = 100;
                $req->completed_at = now();
                $req->error_code = null;
                $req->error_message = null;
                $req->save();

                return 'succeeded';
            }

            return 'ignored';
        });
    }
}
