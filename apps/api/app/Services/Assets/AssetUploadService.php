<?php

namespace App\Services\Assets;

use App\Models\Asset;
use App\Models\AssetFolder;
use App\Models\AssetLifecycleHistory;
use App\Models\AssetObject;
use App\Models\AssetUploadSession;
use App\Models\AssetVersion;
use App\Models\Project;
use App\Models\Workspace;
use App\Services\OutboxService;
use App\Services\SecurityAudit;
use Aws\S3\Exception\S3Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Orchestrates durable upload sessions, real MinIO transfers, streaming SHA-256
 * verification (outside DB locks), and idempotent PostgreSQL finalization.
 */
class AssetUploadService
{
    public function __construct(
        private AssetPolicyService $policy,
        private AssetStorageService $storage,
        private StorageQuotaService $quota,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function initiate(Workspace $workspace, Project $project, int $actorId, array $data, ?string $idempotencyKey = null, ?string $requestOrigin = null): array
    {
        $originalFilename = $this->policy->sanitizeOriginalFilename((string) $data['original_filename']);
        $expectedSize = (int) $data['expected_byte_size'];
        $rule = $this->policy->validateFilePolicy($originalFilename, (string) ($data['declared_mime_type'] ?? ''), $expectedSize);
        $displayName = trim((string) ($data['display_name'] ?? pathinfo($originalFilename, PATHINFO_FILENAME)));
        $category = (string) ($data['category'] ?? 'other');
        $uploadMethod = (string) ($data['upload_method'] ?? ($expectedSize > (int) config('assets.max_single_part_bytes', 25 * 1024 * 1024) ? 'multipart' : 'single_part'));

        if ($uploadMethod === 'single_part' && $expectedSize > (int) config('assets.max_single_part_bytes', 25 * 1024 * 1024)) {
            abort(422, 'File exceeds single-part upload limit. Use multipart upload.');
        }

        $expectedChecksum = isset($data['expected_checksum']) && $data['expected_checksum'] !== ''
            ? Str::lower(trim((string) $data['expected_checksum']))
            : null;
        if ($expectedChecksum !== null && ! preg_match('/^[a-f0-9]{64}$/', $expectedChecksum)) {
            abort(422, 'expected_checksum must be a 64-character lowercase SHA-256 hex digest.');
        }

        $fingerprint = hash('sha256', json_encode([
            'project_id' => $project->id,
            'asset_id' => $data['asset_id'] ?? null,
            'folder_id' => $data['folder_id'] ?? null,
            'original_filename' => $originalFilename,
            'display_name' => $displayName,
            'category' => $category,
            'expected_byte_size' => $expectedSize,
            'declared_mime_type' => $rule['mime'],
            'upload_method' => $uploadMethod,
            'expected_checksum' => $expectedChecksum,
        ], JSON_THROW_ON_ERROR));

        $partSize = $uploadMethod === 'multipart'
            ? max(5 * 1024 * 1024, min((int) ($data['part_size_bytes'] ?? config('assets.multipart_part_size_bytes', 5 * 1024 * 1024)), 64 * 1024 * 1024))
            : null;
        $partCount = $uploadMethod === 'multipart'
            ? max(1, (int) ceil(max(1, $expectedSize) / $partSize))
            : null;
        if ($partCount !== null && $partCount > (int) config('assets.max_multipart_parts', 1000)) {
            abort(422, 'File requires too many multipart parts.');
        }

        /** @var AssetUploadSession $session */
        $session = DB::transaction(function () use ($workspace, $project, $actorId, $data, $idempotencyKey, $fingerprint, $originalFilename, $displayName, $category, $rule, $expectedSize, $expectedChecksum, $uploadMethod, $partSize, $partCount) {
            $lockedProject = Project::forWorkspace($workspace->id)->lockForUpdate()->findOrFail($project->id);
            abort_if($lockedProject->archived_at !== null, 409, 'Archived projects cannot initiate uploads.');

            if ($idempotencyKey !== null && $idempotencyKey !== '') {
                $existing = AssetUploadSession::forWorkspace($workspace->id)
                    ->where('project_id', $lockedProject->id)
                    ->where('actor_id', $actorId)
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();
                if ($existing) {
                    if ($existing->request_fingerprint !== $fingerprint) {
                        abort(409, 'Idempotency-Key reused with different request payload.');
                    }

                    return $existing->load('object');
                }
            }

            $activeCount = AssetUploadSession::forWorkspace($workspace->id)
                ->where('project_id', $lockedProject->id)
                ->whereIn('status', ['initiated', 'uploading', 'uploaded', 'verifying'])
                ->where('expires_at', '>', now())
                ->count();
            abort_if($activeCount >= (int) config('assets.max_active_sessions_per_project', 50), 429, 'Too many active upload sessions for this project.');

            $folderId = $data['folder_id'] ?? null;
            if ($folderId !== null) {
                $folder = AssetFolder::forWorkspace($workspace->id)
                    ->where('project_id', $lockedProject->id)
                    ->whereNull('archived_at')
                    ->findOrFail($folderId);
                $folderId = $folder->id;
            }

            $assetId = $data['asset_id'] ?? null;
            if ($assetId !== null) {
                $asset = Asset::forWorkspace($workspace->id)
                    ->where('project_id', $lockedProject->id)
                    ->lockForUpdate()
                    ->findOrFail($assetId);
                abort_if($asset->lifecycle_state !== 'active', 409, 'Cannot upload a new version to a non-active asset.');
                $assetId = $asset->id;
                $folderId = $asset->folder_id;
            }

            $objectId = Str::uuid7()->toString();
            $objectKey = $this->policy->generateObjectKey($workspace->id, $lockedProject->id, $objectId);

            $object = new AssetObject;
            $object->forceFill([
                'id' => $objectId,
                'workspace_id' => $workspace->id,
                'project_id' => $lockedProject->id,
                'object_key' => $objectKey,
                'storage_disk' => 's3',
                'expected_byte_size' => $expectedSize,
                'declared_mime_type' => $rule['mime'],
                'extension' => $rule['extension'],
                'checksum_algorithm' => 'sha256',
                'expected_checksum' => $expectedChecksum,
                'verification_status' => 'pending',
                'scan_status' => 'not_scanned',
                'storage_state' => 'pending',
            ])->save();

            $sessionId = Str::uuid7()->toString();
            $stagingKey = $this->policy->generateStagingKey($workspace->id, $lockedProject->id, $sessionId);
            $session = new AssetUploadSession;
            $session->forceFill([
                'id' => $sessionId,
                'workspace_id' => $workspace->id,
                'project_id' => $lockedProject->id,
                'actor_id' => $actorId,
                'asset_id' => $assetId,
                'folder_id' => $folderId,
                'object_id' => $object->id,
                'staging_object_key' => $stagingKey,
                'display_name' => $displayName,
                'original_filename' => $originalFilename,
                'category' => $category,
                'declared_mime_type' => $rule['mime'],
                'extension' => $rule['extension'],
                'expected_byte_size' => $expectedSize,
                'expected_checksum' => $expectedChecksum,
                'upload_method' => $uploadMethod,
                'part_size_bytes' => $partSize,
                'expected_part_count' => $partCount,
                'status' => 'initiated',
                'idempotency_key' => $idempotencyKey,
                'request_fingerprint' => $fingerprint,
                'notes' => $data['notes'] ?? null,
                'manual_metadata' => $data['manual_metadata'] ?? [],
                'expires_at' => now()->addSeconds((int) config('assets.session_ttl_seconds', 3600)),
                'version' => 1,
            ])->save();

            // Atomic quota reservation inside the same transaction.
            $this->quota->reserve($workspace->id, $lockedProject->id, $session->id, $expectedSize);

            SecurityAudit::record($workspace, 'asset.upload_initiated', $session->id, [], [
                'upload_method' => $uploadMethod,
                'expected_byte_size' => $expectedSize,
                'category' => $category,
            ]);
            OutboxService::record($workspace, 'asset.upload_initiated', $session->id, [
                'session_id' => $session->id,
                'upload_method' => $uploadMethod,
            ], $lockedProject->id);

            return $session->load('object');
        });

        // External MinIO initialization occurs OUTSIDE database locks.
        $writeKey = $session->staging_object_key ?: $session->object->object_key;
        if ($session->upload_method === 'multipart' && ! $session->s3_upload_id && $session->status === 'initiated') {
            try {
                $this->storage->ensureBucketExists();
                $uploadId = $this->storage->createMultipartUpload($writeKey, $session->declared_mime_type);
                $session->s3_upload_id = $uploadId;
                $session->status = 'uploading';
                $session->save();
            } catch (\Throwable $e) {
                $this->markFailedAndRelease($workspace, $session->id, 'Failed to initialize multipart upload in object storage.');
                throw $e;
            }
        }

        // Always regenerate short-lived presigned upload URLs targeting staging key only (never finalized key).
        $uploadInstructions = null;
        if ($session->status === 'initiated' || $session->status === 'uploading') {
            if ($session->upload_method === 'single_part') {
                $uploadInstructions = $this->storage->presignedPutUrl(
                    $writeKey,
                    $session->declared_mime_type,
                    $requestOrigin,
                );
            } else {
                $uploadInstructions = [
                    'method' => 'multipart',
                    'part_size_bytes' => (int) $session->part_size_bytes,
                    'expected_part_count' => (int) $session->expected_part_count,
                    's3_upload_id' => $session->s3_upload_id,
                ];
            }
        }

        return [
            'session' => $session->fresh(['object', 'parts', 'reservation']),
            'upload' => $uploadInstructions,
        ];
    }

    /**
     * @param  array<int, int>  $partNumbers
     * @return array<int, array<string, mixed>>
     */
    public function signParts(Workspace $workspace, AssetUploadSession $session, array $partNumbers, ?string $requestOrigin = null): array
    {
        abort_if($session->upload_method !== 'multipart', 422, 'Session is not a multipart upload.');
        abort_if(! in_array($session->status, ['initiated', 'uploading'], true), 409, 'Upload session is not open for part signing.');
        abort_if($session->expires_at->isPast(), 409, 'Upload session has expired.');
        abort_if(! $session->s3_upload_id, 409, 'Multipart upload is not initialized.');

        $maxParts = min((int) $session->expected_part_count, (int) config('assets.max_multipart_parts', 1000));
        $unique = array_values(array_unique(array_map('intval', $partNumbers)));
        abort_if(count($unique) === 0 || count($unique) > 20, 422, 'Request between 1 and 20 part numbers at a time.');

        $writeKey = $session->staging_object_key ?: $session->object->object_key;
        $signed = [];
        foreach ($unique as $pn) {
            abort_if($pn < 1 || $pn > $maxParts, 422, "Part number {$pn} is out of range (1..{$maxParts}).");
            $signed[] = $this->storage->presignedPartUrl(
                $writeKey,
                $session->s3_upload_id,
                $pn,
                $requestOrigin,
            );
        }

        return $signed;
    }

    /**
     * Server-side authoritative multipart status (reads actual parts from MinIO).
     *
     * @return array<string, mixed>
     */
    public function multipartStatus(AssetUploadSession $session): array
    {
        $remoteParts = [];
        $writeKey = $session->staging_object_key ?: $session->object->object_key;
        if ($session->upload_method === 'multipart' && $session->s3_upload_id && in_array($session->status, ['initiated', 'uploading', 'uploaded'], true)) {
            $remoteParts = $this->storage->listParts($writeKey, $session->s3_upload_id);
        }

        return [
            'session_id' => $session->id,
            'status' => $session->status,
            'expected_part_count' => $session->expected_part_count,
            'part_size_bytes' => $session->part_size_bytes,
            'expected_byte_size' => $session->expected_byte_size,
            'expires_at' => $session->expires_at->toIso8601String(),
            'uploaded_parts' => $remoteParts,
            'resume_requires_file_reselection' => true,
        ];
    }

    /**
     * Finalize upload: complete multipart if needed, verify real object via streaming SHA-256
     * outside DB locks, then atomically commit asset version & storage quota.
     *
     * @param  array<int, array{part_number: int, etag: string}>|null  $clientParts
     */
    public function finalize(Workspace $workspace, Project $project, AssetUploadSession $session, ?array $clientParts = null): AssetVersion
    {
        // Fast idempotent replay if already completed.
        if ($session->status === 'completed' && $session->asset_version_id) {
            return AssetVersion::forWorkspace($workspace->id)->with(['asset', 'object'])->findOrFail($session->asset_version_id);
        }

        abort_if(in_array($session->status, ['aborted', 'expired', 'failed'], true), 409, "Upload session is {$session->status} and cannot be finalized.");
        abort_if($session->expires_at->isPast(), 409, 'Upload session has expired.');

        $object = $session->object()->firstOrFail();
        $stagingKey = $session->staging_object_key;
        $verifyKey = ($stagingKey && $this->storage->headObject($stagingKey) !== null)
            ? $stagingKey
            : $object->object_key;

        // 1. If multipart and not yet assembled in MinIO, validate against storage-side listParts & complete.
        $etag = $object->etag;
        if ($session->upload_method === 'multipart' && ! in_array($object->storage_state, ['stored', 'verified'], true)) {
            abort_if(! $session->s3_upload_id, 409, 'Multipart upload ID missing.');
            $mpKey = $stagingKey ?: $object->object_key;
            $remoteParts = $this->storage->listParts($mpKey, $session->s3_upload_id);
            if (empty($remoteParts)) {
                // Maybe already completed in a previous interrupted request — check headObject.
                $head = $this->storage->headObject($mpKey) ?? $this->storage->headObject($object->object_key);
                if (! $head) {
                    abort(422, 'No uploaded parts found in storage.');
                }
                $etag = $head['etag'];
            } else {
                $remoteByNum = [];
                foreach ($remoteParts as $rp) {
                    $remoteByNum[$rp['part_number']] = $rp;
                }
                $partsToComplete = [];
                if ($clientParts !== null && count($clientParts) > 0) {
                    foreach ($clientParts as $cp) {
                        $pn = (int) $cp['part_number'];
                        $ce = trim((string) $cp['etag'], '"');
                        if (! isset($remoteByNum[$pn]) || $remoteByNum[$pn]['etag'] !== $ce) {
                            abort(422, "Part {$pn} ETag does not match storage state.");
                        }
                        $partsToComplete[] = ['PartNumber' => $pn, 'ETag' => $remoteByNum[$pn]['etag']];
                    }
                } else {
                    foreach ($remoteParts as $rp) {
                        $partsToComplete[] = ['PartNumber' => $rp['part_number'], 'ETag' => $rp['etag']];
                    }
                }

                // Persist parts locally for auditability (no mass-assignment exposure).
                foreach ($remoteParts as $rp) {
                    DB::table('asset_upload_parts')->upsert(
                        [[
                            'id' => Str::uuid7()->toString(),
                            'workspace_id' => $workspace->id,
                            'project_id' => $project->id,
                            'session_id' => $session->id,
                            'part_number' => $rp['part_number'],
                            'byte_size' => $rp['size'],
                            'etag' => $rp['etag'],
                            'uploaded_at' => now(),
                        ]],
                        ['session_id', 'part_number'],
                        ['byte_size', 'etag', 'uploaded_at'],
                    );
                }

                $etag = $this->storage->completeMultipartUpload($mpKey, $session->s3_upload_id, $partsToComplete);
                $verifyKey = $mpKey;
            }
        }

        // 2. Verify actual object exists and compute streaming SHA-256 OUTSIDE DB locks.
        $head = $this->storage->headObject($verifyKey);
        if (! $head) {
            abort(422, 'Uploaded object not found in storage.');
        }

        $verified = $this->storage->streamVerifyObject($verifyKey);
        $actualSize = (int) $verified['byte_size'];
        $sha256 = $verified['sha256'];

        if ($actualSize !== (int) $session->expected_byte_size) {
            $this->markFailedAndRelease($workspace, $session->id, "Byte size mismatch: expected {$session->expected_byte_size}, got {$actualSize}.", 'mismatch');
            abort(422, "Uploaded byte size ({$actualSize}) does not match expected ({$session->expected_byte_size}).");
        }

        if ($session->expected_checksum !== null && ! hash_equals($session->expected_checksum, $sha256)) {
            $this->markFailedAndRelease($workspace, $session->id, 'SHA-256 checksum mismatch.', 'mismatch');
            abort(422, 'SHA-256 checksum mismatch.');
        }

        $magicType = config("assets.allowed_extensions.{$session->extension}.magic");
        if (! $this->policy->matchesMagicSignature($magicType, $verified['header_bytes'])) {
            $this->markFailedAndRelease($workspace, $session->id, 'File content signature does not match declared file extension.', 'failed');
            abort(415, 'File content signature does not match declared file extension.');
        }

        // 2b. Promote verified staging object to immutable finalized object key (never writable via client URL).
        // Use CopySourceIfMatch with the exact ETag hashed during streamVerifyObject to prevent
        // TOCTOU staging overwrites between SHA-256 verification and promotion.
        if ($verifyKey !== $object->object_key) {
            try {
                $etag = $this->storage->copyObject(
                    $verifyKey,
                    $object->object_key,
                    $session->declared_mime_type,
                    $verified['etag'] ?? null,
                ) ?? $etag;
            } catch (S3Exception $e) {
                if ($e->getStatusCode() === 412 || str_contains((string) $e->getAwsErrorCode(), 'PreconditionFailed')) {
                    $this->markFailedAndRelease($workspace, $session->id, 'Staging object changed concurrently during verification and promotion.', 'mismatch');
                    abort(409, 'Staging object changed concurrently during verification. Please retry the upload.');
                }
                throw $e;
            }
            $promoted = $this->storage->streamVerifyObject($object->object_key);
            if ($promoted['byte_size'] !== $actualSize || ! hash_equals($sha256, $promoted['sha256'])) {
                try {
                    $this->storage->deleteObject($object->object_key);
                } catch (\Throwable) {
                }
                $this->markFailedAndRelease($workspace, $session->id, 'Finalized object integrity verification failed after promotion.', 'mismatch');
                abort(409, 'Finalized object integrity check failed after promotion. Please retry the upload.');
            }
            $etag = $promoted['etag'] ?? $etag;
        }

        // 3. Atomic PostgreSQL finalization under consistent lock order:
        //    Project -> Quota -> UploadSession -> Asset
        $finalVersion = DB::transaction(function () use ($workspace, $project, $session, $object, $actualSize, $sha256, $etag) {
            $lockedProject = Project::forWorkspace($workspace->id)->lockForUpdate()->findOrFail($project->id);
            abort_if($lockedProject->archived_at !== null, 409, 'Archived projects cannot finalize uploads.');

            $lockedQuota = $this->quota->lockOrCreate($workspace->id);
            $lockedSession = AssetUploadSession::forWorkspace($workspace->id)
                ->where('project_id', $lockedProject->id)
                ->lockForUpdate()
                ->findOrFail($session->id);

            if ($lockedSession->status === 'completed' && $lockedSession->asset_version_id) {
                return AssetVersion::forWorkspace($workspace->id)->with(['asset', 'object'])->findOrFail($lockedSession->asset_version_id);
            }
            abort_if(in_array($lockedSession->status, ['aborted', 'expired', 'failed'], true), 409, "Upload session is {$lockedSession->status}.");
            abort_if($lockedSession->expires_at->isPast(), 409, 'Upload session has expired.');

            $lockedObject = AssetObject::forWorkspace($workspace->id)->lockForUpdate()->findOrFail($object->id);
            $lockedObject->actual_byte_size = $actualSize;
            $lockedObject->verified_checksum = $sha256;
            $lockedObject->verification_status = 'verified';
            $lockedObject->verified_at = now();
            $lockedObject->storage_state = 'verified';
            $lockedObject->etag = $etag;
            $lockedObject->save();

            // Create new logical asset or lock existing one for atomic version numbering.
            if ($lockedSession->asset_id) {
                $asset = Asset::forWorkspace($workspace->id)
                    ->where('project_id', $lockedProject->id)
                    ->lockForUpdate()
                    ->findOrFail($lockedSession->asset_id);
                abort_if($asset->lifecycle_state !== 'active', 409, 'Cannot finalize version on a non-active asset.');
                $versionNumber = (int) $asset->next_version_number;
                $asset->next_version_number = $versionNumber + 1;
                $asset->version = (int) $asset->version + 1;
                $isNewAsset = false;
            } else {
                $asset = new Asset;
                $baseName = $this->policy->normalizeName($lockedSession->display_name);
                $displayName = $lockedSession->display_name;
                $candidateNorm = $baseName;
                $exists = Asset::forWorkspace($workspace->id)
                    ->where('project_id', $lockedProject->id)
                    ->where('folder_id', $lockedSession->folder_id)
                    ->where('lifecycle_state', 'active')
                    ->where('normalized_name', $candidateNorm)
                    ->exists();
                if ($exists) {
                    $suffix = substr($lockedSession->id, -6);
                    $displayName = "{$displayName} ({$suffix})";
                    $candidateNorm = $this->policy->normalizeName($displayName);
                }

                $asset->forceFill([
                    'id' => Str::uuid7()->toString(),
                    'workspace_id' => $workspace->id,
                    'project_id' => $lockedProject->id,
                    'folder_id' => $lockedSession->folder_id,
                    'display_name' => $displayName,
                    'normalized_name' => $candidateNorm,
                    'original_filename' => $lockedSession->original_filename,
                    'category' => $lockedSession->category,
                    'lifecycle_state' => 'active',
                    'next_version_number' => 2,
                    'is_sensitive' => $this->policy->isSensitiveCategory($lockedSession->category),
                    'manual_metadata' => $lockedSession->manual_metadata ?? [],
                    'version' => 1,
                    'created_by' => $lockedSession->actor_id,
                ])->save();
                $versionNumber = 1;
                $isNewAsset = true;
            }

            $version = new AssetVersion;
            $version->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $workspace->id,
                'project_id' => $lockedProject->id,
                'asset_id' => $asset->id,
                'object_id' => $lockedObject->id,
                'version_number' => $versionNumber,
                'original_filename' => $lockedSession->original_filename,
                'byte_size' => $actualSize,
                'mime_type' => $lockedSession->declared_mime_type,
                'extension' => $lockedSession->extension,
                'checksum_sha256' => $sha256,
                'verification_status' => 'verified',
                'scan_status' => 'not_scanned',
                'manual_metadata' => $lockedSession->manual_metadata ?? [],
                'notes' => $lockedSession->notes,
                'uploaded_by' => $lockedSession->actor_id,
                'finalized_at' => now(),
            ])->save();

            $asset->current_version_id = $version->id;
            $asset->original_filename = $lockedSession->original_filename;
            $asset->save();

            $lockedSession->asset_id = $asset->id;
            $lockedSession->asset_version_id = $version->id;
            $lockedSession->status = 'completed';
            $lockedSession->completed_at = now();
            $lockedSession->version = (int) $lockedSession->version + 1;
            $lockedSession->save();

            // Commit quota reservation exactly once (using already locked quota).
            $this->quota->commit($workspace->id, $lockedSession->id, $actualSize);

            if ($isNewAsset) {
                $hist = new AssetLifecycleHistory;
                $hist->forceFill([
                    'id' => Str::uuid7()->toString(),
                    'workspace_id' => $workspace->id,
                    'project_id' => $lockedProject->id,
                    'asset_id' => $asset->id,
                    'from_state' => null,
                    'to_state' => 'active',
                    'reason' => 'Initial upload finalized',
                    'actor_id' => $lockedSession->actor_id,
                ])->save();
            }

            SecurityAudit::record($workspace, $isNewAsset ? 'asset.created' : 'asset.version_created', $asset->id, [], [
                'version_number' => $versionNumber,
                'byte_size' => $actualSize,
                'category' => $asset->category,
            ]);
            SecurityAudit::record($workspace, 'asset.upload_completed', $lockedSession->id, [], [
                'asset_id' => $asset->id,
                'version_id' => $version->id,
            ]);
            OutboxService::record($workspace, 'asset.version_created', $asset->id, [
                'asset_id' => $asset->id,
                'version_id' => $version->id,
                'version_number' => $versionNumber,
            ], $lockedProject->id);

            unset($lockedQuota);

            return $version->load(['asset', 'object']);
        });

        // Clean up staging object only after DB transaction commits (never risk deleting before commit).
        if ($stagingKey) {
            try {
                $this->storage->deleteObject($stagingKey);
            } catch (\Throwable) {
                // Orphaned staging object will be flagged by dry-run reconciliation.
            }
        }

        return $finalVersion;
    }

    public function abort(Workspace $workspace, AssetUploadSession $session, ?string $reason = null): AssetUploadSession
    {
        $locked = DB::transaction(function () use ($workspace, $session, $reason) {
            $s = AssetUploadSession::forWorkspace($workspace->id)->lockForUpdate()->findOrFail($session->id);
            if ($s->status === 'aborted') {
                return $s;
            }
            abort_if($s->status === 'completed', 409, 'Completed upload sessions cannot be aborted.');

            $s->status = 'aborted';
            $s->aborted_at = now();
            $s->failure_reason = $reason ? mb_substr($reason, 0, 500) : 'Aborted by user';
            $s->version = (int) $s->version + 1;
            $s->save();

            $this->quota->release($workspace->id, $s->id);

            SecurityAudit::record($workspace, 'asset.upload_aborted', $s->id, [], ['reason' => 'user_aborted']);

            return $s;
        });

        if ($locked->upload_method === 'multipart' && $locked->s3_upload_id) {
            $abortKey = $locked->staging_object_key ?: $locked->object()->value('object_key');
            if ($abortKey) {
                $this->storage->abortMultipartUpload($abortKey, $locked->s3_upload_id);
            }
        }

        return $locked->fresh(['object', 'reservation']);
    }

    public function markFailedAndRelease(Workspace $workspace, string $sessionId, string $reason, string $verificationStatus = 'failed'): void
    {
        DB::transaction(function () use ($workspace, $sessionId, $reason, $verificationStatus) {
            $s = AssetUploadSession::forWorkspace($workspace->id)->lockForUpdate()->find($sessionId);
            if (! $s || in_array($s->status, ['completed', 'aborted', 'failed', 'expired'], true)) {
                return;
            }
            $s->status = 'failed';
            $s->failure_reason = mb_substr($reason, 0, 500);
            $s->version = (int) $s->version + 1;
            $s->save();

            $obj = AssetObject::forWorkspace($workspace->id)->lockForUpdate()->find($s->object_id);
            if ($obj && $obj->storage_state !== 'verified') {
                $obj->verification_status = $verificationStatus;
                $obj->save();
            }

            $this->quota->release($workspace->id, $s->id);
            SecurityAudit::record($workspace, 'asset.upload_failed', $s->id, [], ['verification_status' => $verificationStatus]);
        });
    }
}
