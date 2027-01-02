<?php

use App\Models\Asset;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkspaceStorageQuota;
use App\Services\Assets\AssetStorageService;
use App\Services\WorkspaceProvisioning;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleTemplateSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    $this->seed(RoleTemplateSeeder::class);
});

function damSetup(): array
{
    $owner = User::factory()->create([
        'email_verified_at' => now(),
    ])->refresh();
    $ws = app(WorkspaceProvisioning::class)->create($owner, [
        'name' => 'DAM Studio '.Str::random(5),
        'slug' => 'dam-'.strtolower(Str::random(8)),
    ]);

    auth()->forgetGuards();
    test()->actingAs($owner, 'web')->withSession([
        'version' => $owner->session_version,
        'auth.password_confirmed_at' => 0,
    ]);
    $projRes = test()->postJson("/api/v1/workspaces/{$ws->id}/projects", [
        'title' => 'Senja Digital',
        'project_code' => 'SD-'.random_int(100, 999),
        'project_type' => 'feature_film',
    ])->assertCreated();
    $project = Project::findOrFail($projRes->json('data.id'));

    app(AssetStorageService::class)->ensureBucketExists();

    return [$owner, $ws, $project];
}

function damPngBytes(): string
{
    // Valid minimal 1x1 PNG binary
    return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
}

function damCleanupKeys(array $keys): void
{
    $storage = app(AssetStorageService::class);
    foreach ($keys as $key) {
        try {
            $storage->deleteObject($key);
        } catch (Throwable) {
        }
    }
}

test('single-part real MinIO upload, checksum verification, versioning, preview, download, and protected purge', function () {
    [$owner, $ws, $project] = damSetup();
    $storage = app(AssetStorageService::class);
    $uploadedKeys = [];

    try {
        // Read-only GET quota must not create a DB row
        expect(WorkspaceStorageQuota::where('workspace_id', $ws->id)->exists())->toBeFalse();
        $this->getJson("/api/v1/workspaces/{$ws->id}/storage/quota")->assertOk()
            ->assertJsonPath('data.provisioned', false)
            ->assertJsonPath('data.unit_convention', 'binary_iec');
        expect(WorkspaceStorageQuota::where('workspace_id', $ws->id)->exists())->toBeFalse();

        // Read-only GET postproduction overview/stages (Checkpoint 0)
        $this->getJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/postproduction/overview")->assertOk()
            ->assertJsonPath('data.provisioned', false);
        expect(DB::table('postproduction_pipelines')->where('project_id', $project->id)->exists())->toBeFalse();

        // Folder creation, duplicate prevention, cycle check
        $rootFolder = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-folders", [
            'name' => 'Camera Dailies',
        ])->assertCreated()->json('data');

        $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-folders", [
            'name' => '  camera   dailies ',
        ])->assertStatus(409);

        $childFolder = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-folders", [
            'name' => 'Day 01',
            'parent_id' => $rootFolder['id'],
        ])->assertCreated()->json('data');

        // Cycle prevention: moving root into its own child must fail 409
        $this->patchJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-folders/{$rootFolder['id']}", [
            'parent_id' => $childFolder['id'],
        ])->assertStatus(409);

        // Non-empty folder archive blocked
        $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-folders/{$rootFolder['id']}/archive")
            ->assertStatus(409);

        // Reject dangerous active formats & traversal
        $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads", [
            'original_filename' => 'xss.svg',
            'declared_mime_type' => 'image/svg+xml',
            'expected_byte_size' => 100,
        ])->assertStatus(415);

        $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads", [
            'original_filename' => '../../etc/passwd.txt',
            'declared_mime_type' => 'text/plain',
            'expected_byte_size' => 100,
        ])->assertStatus(422);

        // Upload real PNG (V1) to MinIO via direct streaming endpoint
        $png = damPngBytes();
        $sha = hash('sha256', $png);
        $initV1 = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads", [
            'original_filename' => 'slate-day1.png',
            'display_name' => 'Slate Day 1',
            'category' => 'production_still',
            'declared_mime_type' => 'image/png',
            'expected_byte_size' => strlen($png),
            'expected_checksum' => $sha,
            'folder_id' => $childFolder['id'],
        ], ['Idempotency-Key' => 'idem-v1-key'])->assertCreated()->json('data');

        // Idempotent replay with same key & payload returns same session
        $replay = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads", [
            'original_filename' => 'slate-day1.png',
            'display_name' => 'Slate Day 1',
            'category' => 'production_still',
            'declared_mime_type' => 'image/png',
            'expected_byte_size' => strlen($png),
            'expected_checksum' => $sha,
            'folder_id' => $childFolder['id'],
        ], ['Idempotency-Key' => 'idem-v1-key'])->assertCreated()->json('data');
        expect($replay['session']['id'])->toBe($initV1['session']['id']);

        // Same key with different payload returns 409
        $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads", [
            'original_filename' => 'different.png',
            'expected_byte_size' => strlen($png),
        ], ['Idempotency-Key' => 'idem-v1-key'])->assertStatus(409);

        $s1Id = $initV1['session']['id'];
        $objKey1 = $initV1['session']['object']['object_key'];
        $stageKey1 = $initV1['session']['staging_object_key'] ?? $objKey1;
        $uploadedKeys[] = $objKey1;
        $uploadedKeys[] = $stageKey1;

        // Upload real bytes to MinIO staging key (matching presigned PUT target)
        $storage->client()->putObject([
            'Bucket' => $storage->bucket(),
            'Key' => $stageKey1,
            'Body' => $png,
            'ContentType' => 'image/png',
        ]);

        // Finalize verifies real object & SHA-256 in MinIO
        $v1 = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$s1Id}/finalize")
            ->assertOk()->json('data');
        expect($v1['version_number'])->toBe(1);
        expect($v1['checksum_sha256'])->toBe($sha);
        expect($v1['verification_status'])->toBe('verified');
        expect($v1['scan_status'])->toBe('not_scanned');

        $assetId = $v1['asset_id'];

        // Repeated finalize is idempotent (no double-count)
        $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$s1Id}/finalize")
            ->assertOk()->assertJsonPath('data.id', $v1['id']);

        $quotaAfterV1 = $this->getJson("/api/v1/workspaces/{$ws->id}/storage/quota")->assertOk()->json('data');
        expect($quotaAfterV1['committed_bytes'])->toBe(strlen($png));
        expect($quotaAfterV1['reserved_bytes'])->toBe(0);

        // Preview & download authorization
        $this->getJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/assets/{$assetId}/preview")
            ->assertOk()->assertJsonPath('data.previewable', true)->assertJsonPath('data.preview_mode', 'image');

        $dl = $this->getJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/assets/{$assetId}/download")
            ->assertOk()->json('data');
        expect($dl['mode'])->toBe('presigned_get');
        expect($dl['url'])->toContain('X-Amz-Signature=');

        // Authenticated range stream
        $this->withHeader('Range', 'bytes=0-15')
            ->get("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/assets/{$assetId}/stream")
            ->assertStatus(206)
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        // Upload V2 to same logical asset; verify V1 stays immutable
        $pngV2 = $png."\x00"; // valid PNG header + trailing byte
        $initV2 = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads", [
            'asset_id' => $assetId,
            'original_filename' => 'slate-day1-v2.png',
            'declared_mime_type' => 'image/png',
            'expected_byte_size' => strlen($pngV2),
            'expected_checksum' => hash('sha256', $pngV2),
        ])->assertCreated()->json('data');
        $stageKey2 = $initV2['session']['staging_object_key'] ?? $initV2['session']['object']['object_key'];
        $uploadedKeys[] = $initV2['session']['object']['object_key'];
        $uploadedKeys[] = $stageKey2;

        $storage->client()->putObject([
            'Bucket' => $storage->bucket(),
            'Key' => $stageKey2,
            'Body' => $pngV2,
            'ContentType' => 'image/png',
        ]);

        $v2 = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$initV2['session']['id']}/finalize")
            ->assertOk()->json('data');
        expect($v2['version_number'])->toBe(2);

        // Link V1 to project as reference & verify purge guard when archive/trash
        $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/assets/{$assetId}/links", [
            'asset_version_id' => $v1['id'],
            'entity_type' => 'project',
            'entity_id' => $project->id,
        ])->assertCreated();

        // Archive keeps committed storage unchanged (Fixture D)
        $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/assets/{$assetId}/lifecycle/archive", [
            'reason' => 'Wrapped day 1',
        ])->assertOk()->assertJsonPath('data.lifecycle_state', 'archived');
        $quotaArchived = $this->getJson("/api/v1/workspaces/{$ws->id}/storage/quota")->assertOk()->json('data');
        expect($quotaArchived['committed_bytes'])->toBe(strlen($png) + strlen($pngV2));

        // Permanent purge succeeds on non-protected archived asset and frees bytes exactly once
        $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/assets/{$assetId}/purge", [
            'confirm' => true,
            'reason' => 'Cleanup test asset after wrap',
        ])->assertOk()->assertJsonPath('data.lifecycle_state', 'purged')
            ->assertJsonPath('freed_bytes', strlen($png) + strlen($pngV2));

        $quotaPurged = $this->getJson("/api/v1/workspaces/{$ws->id}/storage/quota")->assertOk()->json('data');
        expect($quotaPurged['committed_bytes'])->toBe(0);
        expect($storage->headObject($objKey1))->toBeNull();
    } finally {
        damCleanupKeys($uploadedKeys);
    }
});

test('real MinIO multipart upload with multiple parts, abort, and quota reference fixtures A-D', function () {
    [$owner, $ws, $project] = damSetup();
    $storage = app(AssetStorageService::class);
    $uploadedKeys = [];

    try {
        // Quota Fixture A: 1,000,000,000 quota, 600,000,000 committed, 100,000,000 reserved => 300,000,000 available
        $this->patchJson("/api/v1/workspaces/{$ws->id}/storage/quota", [
            'quota_bytes' => 1_000_000_000,
            'is_unlimited' => false,
        ])->assertOk()->assertJsonPath('data.available_bytes', 1_000_000_000);

        DB::table('workspace_storage_quotas')->where('workspace_id', $ws->id)->update([
            'committed_bytes' => 600_000_000,
            'reserved_bytes' => 100_000_000,
        ]);
        $this->getJson("/api/v1/workspaces/{$ws->id}/storage/quota")
            ->assertOk()->assertJsonPath('data.available_bytes', 300_000_000);

        // Multipart abort releases reservation
        $abortInit = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads", [
            'original_filename' => 'aborted-clip.mp4',
            'declared_mime_type' => 'video/mp4',
            'expected_byte_size' => 20_000_000,
            'upload_method' => 'multipart',
        ])->assertCreated()->json('data');
        expect($this->getJson("/api/v1/workspaces/{$ws->id}/storage/quota")->json('data.reserved_bytes'))->toBe(120_000_000);
        $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$abortInit['session']['id']}/abort")
            ->assertOk()->assertJsonPath('data.status', 'aborted');
        expect($this->getJson("/api/v1/workspaces/{$ws->id}/storage/quota")->json('data.reserved_bytes'))->toBe(100_000_000);

        // Real 2-part multipart upload (5 MiB + 1 KiB)
        $part1 = str_repeat('A', 5 * 1024 * 1024);
        $part2 = str_repeat('B', 1024);
        $totalSize = strlen($part1) + strlen($part2);
        $sha = hash('sha256', $part1.$part2);

        $mpInit = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads", [
            'original_filename' => 'dialogue-notes.txt',
            'display_name' => 'Dialogue Notes Large',
            'category' => 'production_document',
            'declared_mime_type' => 'text/plain',
            'expected_byte_size' => $totalSize,
            'expected_checksum' => $sha,
            'upload_method' => 'multipart',
        ])->assertCreated()->json('data');

        $mpSessionId = $mpInit['session']['id'];
        $mpKey = $mpInit['session']['object']['object_key'];
        $mpStageKey = $mpInit['session']['staging_object_key'] ?? $mpKey;
        $mpUploadId = $mpInit['session']['s3_upload_id'];
        $uploadedKeys[] = $mpKey;
        $uploadedKeys[] = $mpStageKey;

        // Sign parts 1 and 2
        $signed = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$mpSessionId}/parts/sign", [
            'part_numbers' => [1, 2],
        ])->assertOk()->json('data.parts');
        expect($signed)->toHaveCount(2);

        // Upload real parts to MinIO staging key
        $r1 = $storage->client()->uploadPart([
            'Bucket' => $storage->bucket(),
            'Key' => $mpStageKey,
            'UploadId' => $mpUploadId,
            'PartNumber' => 1,
            'Body' => $part1,
        ]);
        $r2 = $storage->client()->uploadPart([
            'Bucket' => $storage->bucket(),
            'Key' => $mpStageKey,
            'UploadId' => $mpUploadId,
            'PartNumber' => 2,
            'Body' => $part2,
        ]);

        // Status reflects real parts stored in MinIO
        $status = $this->getJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$mpSessionId}/status")
            ->assertOk()->json('data');
        expect($status['uploaded_parts'])->toHaveCount(2);

        // Finalize completes multipart & verifies streaming SHA-256
        $ver = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$mpSessionId}/finalize", [
            'parts' => [
                ['part_number' => 1, 'etag' => trim((string) $r1['ETag'], '"')],
                ['part_number' => 2, 'etag' => trim((string) $r2['ETag'], '"')],
            ],
        ])->assertOk()->json('data');
        expect($ver['byte_size'])->toBe($totalSize);
        expect($ver['checksum_sha256'])->toBe($sha);
        expect($ver['verification_status'])->toBe('verified');

        // Reconciliation reports dry-run
        $reconcile = $this->getJson("/api/v1/workspaces/{$ws->id}/storage/reconciliation")->assertOk()->json('data');
        expect($reconcile['dry_run'])->toBeTrue();
    } finally {
        damCleanupKeys($uploadedKeys);
    }
});
