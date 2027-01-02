<?php

use App\Models\Asset;
use App\Models\AssetObject;
use App\Models\AssetUploadSession;
use App\Models\AssetVersion;
use App\Models\Project;
use App\Models\User;
use App\Services\Assets\AssetStorageService;
use App\Services\WorkspaceProvisioning;
use Aws\S3\Exception\S3Exception;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleTemplateSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    $this->seed(RoleTemplateSeeder::class);
});

function secSetup(): array
{
    $owner = User::factory()->create(['email_verified_at' => now()])->refresh();
    $ws = app(WorkspaceProvisioning::class)->create($owner, [
        'name' => 'DAM Sec '.Str::random(5),
        'slug' => 'dams-'.strtolower(Str::random(8)),
    ]);
    auth()->forgetGuards();
    test()->actingAs($owner, 'web')->withSession([
        'version' => $owner->session_version,
        'auth.password_confirmed_at' => 0,
    ]);
    $pid = test()->postJson("/api/v1/workspaces/{$ws->id}/projects", [
        'title' => 'Security Film',
        'project_code' => 'SEC-'.random_int(100, 999),
        'project_type' => 'feature_film',
    ])->assertCreated()->json('data.id');
    app(AssetStorageService::class)->ensureBucketExists();

    return [$owner, $ws, Project::findOrFail($pid)];
}

function secPng(): string
{
    return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
}

function secCleanup(array $keys): void
{
    $storage = app(AssetStorageService::class);
    foreach ($keys as $k) {
        try {
            $storage->deleteObject($k);
        } catch (Throwable) {
        }
    }
}

it('prevents finalized object overwrite when original staging presigned key is replayed', function () {
    [, $ws, $project] = secSetup();
    $storage = app(AssetStorageService::class);
    $keys = [];

    try {
        $fileA = secPng();
        $shaA = hash('sha256', $fileA);
        $fileB = secPng().'OVERWRITE_ATTEMPT';

        $init = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads", [
            'original_filename' => 'immutable.png',
            'declared_mime_type' => 'image/png',
            'expected_byte_size' => strlen($fileA),
            'expected_checksum' => $shaA,
        ])->assertCreated()->json('data');

        $stageKey = $init['session']['staging_object_key'];
        $finalKey = $init['session']['object']['object_key'];
        $keys[] = $stageKey;
        $keys[] = $finalKey;

        // Staging and final keys MUST be distinct.
        expect($stageKey)->not->toBe($finalKey);
        expect($stageKey)->toStartWith('staging/');
        expect($init['upload']['url'])->toContain('/staging/');
        expect($init['upload']['url'])->not->toContain('/objects/');

        // Upload File A to staging & finalize
        $storage->client()->putObject([
            'Bucket' => $storage->bucket(),
            'Key' => $stageKey,
            'Body' => $fileA,
            'ContentType' => 'image/png',
        ]);
        $ver = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$init['session']['id']}/finalize")
            ->assertOk()->json('data');
        expect($ver['checksum_sha256'])->toBe($shaA);

        // Replay write to staging key with different File B BEFORE URL expiration
        $storage->client()->putObject([
            'Bucket' => $storage->bucket(),
            'Key' => $stageKey,
            'Body' => $fileB,
            'ContentType' => 'image/png',
        ]);

        // Finalized object MUST remain untouched with File A's exact SHA-256!
        $reverified = $storage->streamVerifyObject($finalKey);
        expect($reverified['sha256'])->toBe($shaA);
        expect($reverified['byte_size'])->toBe(strlen($fileA));
    } finally {
        secCleanup($keys);
    }
});

it('prevents downgrading sensitive contract_document classification', function () {
    [, $ws, $project] = secSetup();
    $storage = app(AssetStorageService::class);
    $keys = [];

    try {
        $pdf = "%PDF-1.4\n%CineKU synthetic contract\n";
        $init = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads", [
            'original_filename' => 'talent-agreement.pdf',
            'category' => 'contract_document',
            'declared_mime_type' => 'application/pdf',
            'expected_byte_size' => strlen($pdf),
        ])->assertCreated()->json('data');

        $stageKey = $init['session']['staging_object_key'];
        $finalKey = $init['session']['object']['object_key'];
        $keys[] = $stageKey;
        $keys[] = $finalKey;

        $storage->client()->putObject(['Bucket' => $storage->bucket(), 'Key' => $stageKey, 'Body' => $pdf, 'ContentType' => 'application/pdf']);
        $ver = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$init['session']['id']}/finalize")
            ->assertOk()->json('data');

        // Sensitive download uses authenticated_proxy for immediate revocation
        $this->getJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/assets/{$ver['asset_id']}/download")
            ->assertOk()->assertJsonPath('data.mode', 'authenticated_proxy')
            ->assertJsonPath('data.revocation', 'immediate');

        // Attempt to downgrade contract_document -> other MUST return 409
        $this->patchJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/assets/{$ver['asset_id']}", [
            'category' => 'other',
        ])->assertStatus(409);

        expect(Asset::findOrFail($ver['asset_id'])->is_sensitive)->toBeTrue();
    } finally {
        secCleanup($keys);
    }
});

it('rejects concurrent staging overwrite between verification and promotion using CopySourceIfMatch', function () {
    [, $ws, $project] = secSetup();
    $storage = app(AssetStorageService::class);
    $keys = [];

    try {
        $fileA = secPng();
        $shaA = hash('sha256', $fileA);
        $fileB = secPng().'CONCURRENT_OVERWRITE';

        $init = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads", [
            'original_filename' => 'toctou.png',
            'declared_mime_type' => 'image/png',
            'expected_byte_size' => strlen($fileA),
            'expected_checksum' => $shaA,
        ])->assertCreated()->json('data');

        $stageKey = $init['session']['staging_object_key'];
        $finalKey = $init['session']['object']['object_key'];
        $keys[] = $stageKey;
        $keys[] = $finalKey;

        // Put File A and hash it to capture ETag A
        $storage->client()->putObject([
            'Bucket' => $storage->bucket(),
            'Key' => $stageKey,
            'Body' => $fileA,
            'ContentType' => 'image/png',
        ]);
        $verified = $storage->streamVerifyObject($stageKey);
        expect($verified['sha256'])->toBe($shaA);
        expect($verified['etag'])->not->toBeNull();

        // Simulate concurrent overwrite to File B on staging BEFORE copyObject executes
        $storage->client()->putObject([
            'Bucket' => $storage->bucket(),
            'Key' => $stageKey,
            'Body' => $fileB,
            'ContentType' => 'image/png',
        ]);

        // Conditional copy with stale ETag MUST fail with 412 Precondition Failed
        $failed = false;
        try {
            $storage->copyObject($stageKey, $finalKey, 'image/png', $verified['etag']);
        } catch (S3Exception $e) {
            $failed = $e->getStatusCode() === 412 || str_contains((string) $e->getAwsErrorCode(), 'PreconditionFailed');
        }
        expect($failed)->toBeTrue();
        expect($storage->headObject($finalKey))->toBeNull();
    } finally {
        secCleanup($keys);
    }
});

it('executes failure injection scenario FI01: staging upload succeeds with checksum mismatch', function () {
    [, $ws, $project] = secSetup();
    $storage = app(AssetStorageService::class);
    $keys = [];
    try {
        $png = secPng();
        $init = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads", [
            'original_filename' => 'fi01-checksum.png',
            'declared_mime_type' => 'image/png',
            'expected_byte_size' => strlen($png),
            'expected_checksum' => str_repeat('0', 64),
        ])->assertCreated()->json('data');
        $keys[] = $init['session']['staging_object_key'];
        $keys[] = $init['session']['object']['object_key'];
        $storage->client()->putObject(['Bucket' => $storage->bucket(), 'Key' => $init['session']['staging_object_key'], 'Body' => $png, 'ContentType' => 'image/png']);
        $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$init['session']['id']}/finalize")
            ->assertStatus(422);
        expect(AssetUploadSession::findOrFail($init['session']['id'])->status)->toBe('failed');
        expect((int) DB::table('workspace_storage_quotas')->where('workspace_id', $ws->id)->value('reserved_bytes'))->toBe(0);
        expect(AssetVersion::where('project_id', $project->id)->count())->toBe(0);
    } finally {
        secCleanup($keys);
    }
});

it('executes failure injection scenario FI02: repeated finalize after success is idempotent', function () {
    [, $ws, $project] = secSetup();
    $storage = app(AssetStorageService::class);
    $keys = [];
    try {
        $png = secPng();
        $initOk = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads", [
            'original_filename' => 'fi02-idempotent.png',
            'declared_mime_type' => 'image/png',
            'expected_byte_size' => strlen($png),
            'expected_checksum' => hash('sha256', $png),
        ])->assertCreated()->json('data');
        $keys[] = $initOk['session']['staging_object_key'];
        $keys[] = $initOk['session']['object']['object_key'];
        $storage->client()->putObject(['Bucket' => $storage->bucket(), 'Key' => $initOk['session']['staging_object_key'], 'Body' => $png, 'ContentType' => 'image/png']);
        $v1 = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$initOk['session']['id']}/finalize")->assertOk()->json('data');
        $v1Replay = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$initOk['session']['id']}/finalize")->assertOk()->json('data');
        expect($v1Replay['id'])->toBe($v1['id']);
        expect((int) DB::table('workspace_storage_quotas')->where('workspace_id', $ws->id)->value('committed_bytes'))->toBe(strlen($png));
    } finally {
        secCleanup($keys);
    }
});

it('executes failure injection scenarios FI03-FI04: byte size and magic-byte mismatch release quota', function () {
    [, $ws, $project] = secSetup();
    $storage = app(AssetStorageService::class);
    $keys = [];
    try {
        // FI03: byte size mismatch
        $png = secPng();
        $initSize = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads", [
            'original_filename' => 'fi03-size.png',
            'declared_mime_type' => 'image/png',
            'expected_byte_size' => strlen($png) + 10,
        ])->assertCreated()->json('data');
        $keys[] = $initSize['session']['staging_object_key'];
        $keys[] = $initSize['session']['object']['object_key'];
        $storage->client()->putObject(['Bucket' => $storage->bucket(), 'Key' => $initSize['session']['staging_object_key'], 'Body' => $png, 'ContentType' => 'image/png']);
        $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$initSize['session']['id']}/finalize")
            ->assertStatus(422);
        expect(AssetUploadSession::findOrFail($initSize['session']['id'])->status)->toBe('failed');
        expect((int) DB::table('workspace_storage_quotas')->where('workspace_id', $ws->id)->value('reserved_bytes'))->toBe(0);

        // FI04: magic-byte mismatch (fake PNG header)
        $fake = str_repeat('X', strlen($png));
        $initMagic = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads", [
            'original_filename' => 'fi04-magic.png',
            'declared_mime_type' => 'image/png',
            'expected_byte_size' => strlen($fake),
        ])->assertCreated()->json('data');
        $keys[] = $initMagic['session']['staging_object_key'];
        $keys[] = $initMagic['session']['object']['object_key'];
        $storage->client()->putObject(['Bucket' => $storage->bucket(), 'Key' => $initMagic['session']['staging_object_key'], 'Body' => $fake, 'ContentType' => 'image/png']);
        $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$initMagic['session']['id']}/finalize")
            ->assertStatus(415);
        expect(AssetUploadSession::findOrFail($initMagic['session']['id'])->status)->toBe('failed');
        expect((int) DB::table('workspace_storage_quotas')->where('workspace_id', $ws->id)->value('reserved_bytes'))->toBe(0);
    } finally {
        secCleanup($keys);
    }
});

it('executes failure injection scenarios FI05-FI10: missing object, reconciliation, unfinalized visibility, and abort idempotency', function () {
    [, $ws, $project] = secSetup();
    $storage = app(AssetStorageService::class);
    $keys = [];
    try {
        $png = secPng();
        // FI05: Missing finalized object detected by dry-run reconciliation without deleting metadata
        $initOk = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads", [
            'original_filename' => 'fi05-missing.png',
            'declared_mime_type' => 'image/png',
            'expected_byte_size' => strlen($png),
            'expected_checksum' => hash('sha256', $png),
        ])->assertCreated()->json('data');
        $keys[] = $initOk['session']['staging_object_key'];
        $keys[] = $initOk['session']['object']['object_key'];
        $storage->client()->putObject(['Bucket' => $storage->bucket(), 'Key' => $initOk['session']['staging_object_key'], 'Body' => $png, 'ContentType' => 'image/png']);
        $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$initOk['session']['id']}/finalize")->assertOk();
        $storage->deleteObject($initOk['session']['object']['object_key']);
        $rec = $this->getJson("/api/v1/workspaces/{$ws->id}/storage/reconciliation")->assertOk()->json('data');
        expect($rec['dry_run'])->toBeTrue();
        expect($rec['has_issues'])->toBeTrue();
        expect(count($rec['missing_objects']))->toBeGreaterThanOrEqual(1);
        expect(AssetObject::findOrFail($initOk['session']['object']['id'])->storage_state)->toBe('verified');

        // FI06 & FI07: Active upload session unaffected by dry-run reconciliation
        $activeInit = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads", [
            'original_filename' => 'fi06-active.png',
            'declared_mime_type' => 'image/png',
            'expected_byte_size' => strlen($png),
        ])->assertCreated()->json('data');
        $this->getJson("/api/v1/workspaces/{$ws->id}/storage/reconciliation")->assertOk();
        expect(AssetUploadSession::findOrFail($activeInit['session']['id'])->status)->toBe('initiated');
        expect((int) DB::table('workspace_storage_quotas')->where('workspace_id', $ws->id)->value('reserved_bytes'))->toBe(strlen($png));

        // FI08: Unfinalized session never appears in ready assets listing
        $list = $this->getJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/assets")->assertOk()->json('data');
        $filenames = array_column($list, 'original_filename');
        expect($filenames)->not->toContain('fi06-active.png');

        // FI09 & FI10: Abort & repeated abort release reservation exactly once
        $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$activeInit['session']['id']}/abort")->assertOk();
        $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$activeInit['session']['id']}/abort")->assertOk();
        expect((int) DB::table('workspace_storage_quotas')->where('workspace_id', $ws->id)->value('reserved_bytes'))->toBe(0);
    } finally {
        secCleanup($keys);
    }
});
