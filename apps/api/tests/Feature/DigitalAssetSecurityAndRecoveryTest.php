<?php

use App\Models\Asset;
use App\Models\AssetObject;
use App\Models\AssetUploadSession;
use App\Models\AssetVersion;
use App\Models\Project;
use App\Models\User;
use App\Services\Assets\AssetStorageService;
use App\Services\WorkspaceProvisioning;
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

it('executes failure injection scenarios FI01-FI10 against real MinIO', function () {
    [, $ws, $project] = secSetup();
    $storage = app(AssetStorageService::class);
    $keys = [];

    try {
        // FI01 & FI03: Upload succeeds in staging, checksum mismatch fails finalization & releases quota
        $png = secPng();
        $badSha = str_repeat('0', 64);
        $init = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads", [
            'original_filename' => 'fi-bad-sha.png',
            'declared_mime_type' => 'image/png',
            'expected_byte_size' => strlen($png),
            'expected_checksum' => $badSha,
        ])->assertCreated()->json('data');
        $keys[] = $init['session']['staging_object_key'];
        $keys[] = $init['session']['object']['object_key'];
        $storage->client()->putObject(['Bucket' => $storage->bucket(), 'Key' => $init['session']['staging_object_key'], 'Body' => $png, 'ContentType' => 'image/png']);
        $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$init['session']['id']}/finalize")
            ->assertStatus(422);
        expect(AssetUploadSession::findOrFail($init['session']['id'])->status)->toBe('failed');
        expect((int) DB::table('workspace_storage_quotas')->where('workspace_id', $ws->id)->value('reserved_bytes'))->toBe(0);
        expect(AssetVersion::where('project_id', $project->id)->count())->toBe(0);

        // FI02 & FI04: Upload succeeds & finalize twice (simulating lost client response) commits once
        $initOk = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads", [
            'original_filename' => 'fi-idempotent.png',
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

        // FI05: Missing finalized object detected by dry-run reconciliation without deleting metadata
        $storage->deleteObject($initOk['session']['object']['object_key']);
        $rec = $this->getJson("/api/v1/workspaces/{$ws->id}/storage/reconciliation")->assertOk()->json('data');
        expect($rec['dry_run'])->toBeTrue();
        expect($rec['has_issues'])->toBeTrue();
        expect(count($rec['missing_objects']))->toBeGreaterThanOrEqual(1);
        expect(AssetObject::findOrFail($initOk['session']['object']['id'])->storage_state)->toBe('verified');

        // FI06 & FI07: Active upload session unaffected by dry-run reconciliation
        $activeInit = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads", [
            'original_filename' => 'fi-active.png',
            'declared_mime_type' => 'image/png',
            'expected_byte_size' => strlen($png),
        ])->assertCreated()->json('data');
        $this->getJson("/api/v1/workspaces/{$ws->id}/storage/reconciliation")->assertOk();
        expect(AssetUploadSession::findOrFail($activeInit['session']['id'])->status)->toBe('initiated');
        expect((int) DB::table('workspace_storage_quotas')->where('workspace_id', $ws->id)->value('reserved_bytes'))->toBe(strlen($png));

        // FI08, FI09, FI10: Abort & repeated abort release reservation exactly once
        $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$activeInit['session']['id']}/abort")->assertOk();
        $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$activeInit['session']['id']}/abort")->assertOk();
        expect((int) DB::table('workspace_storage_quotas')->where('workspace_id', $ws->id)->value('reserved_bytes'))->toBe(0);
    } finally {
        secCleanup($keys);
    }
});
