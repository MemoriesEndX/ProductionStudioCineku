<?php

use App\Models\Asset;
use App\Models\AssetObject;
use App\Models\AssetVersion;
use App\Models\AssetVersionMediaMetadata;
use App\Models\DerivedAssetArtifact;
use App\Models\MediaProcessingRequest;
use App\Models\Project;
use App\Models\User;
use App\Services\Processing\DerivedStorageQuotaService;
use App\Services\Processing\OutboxPublisherService;
use App\Services\Processing\ProcessingService;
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

function procSetup(): array
{
    $owner = User::factory()->create(['email_verified_at' => now()])->refresh();
    $ws = app(WorkspaceProvisioning::class)->create($owner, [
        'name' => 'Proc WS '.Str::random(5),
        'slug' => 'proc-'.strtolower(Str::random(8)),
    ]);
    auth()->forgetGuards();
    test()->actingAs($owner, 'web')->withSession([
        'version' => $owner->session_version,
        'auth.password_confirmed_at' => 0,
    ]);
    $pid = test()->postJson("/api/v1/workspaces/{$ws->id}/projects", [
        'title' => 'Engine Test Film',
        'project_code' => 'ENG-'.random_int(100, 999),
        'project_type' => 'feature_film',
    ])->assertCreated()->json('data.id');

    $project = Project::findOrFail($pid);

    return [$owner, $ws, $project];
}

function createVerifiedAssetVersion($ws, $project, $owner, string $category = 'camera_footage', string $mime = 'video/mp4'): array
{
    $objId = Str::uuid7()->toString();
    $assetId = Str::uuid7()->toString();
    $verId = Str::uuid7()->toString();
    $sha = hash('sha256', 'synthetic-video-bytes-'.$objId);
    $key = "workspaces/{$ws->id}/projects/{$project->id}/objects/{$objId}";

    $obj = new AssetObject;
    $obj->forceFill([
        'id' => $objId,
        'workspace_id' => $ws->id,
        'project_id' => $project->id,
        'object_key' => $key,
        'storage_disk' => 's3',
        'expected_byte_size' => 1024000,
        'actual_byte_size' => 1024000,
        'declared_mime_type' => $mime,
        'extension' => $mime === 'application/pdf' ? 'pdf' : 'mp4',
        'checksum_algorithm' => 'sha256',
        'expected_checksum' => $sha,
        'verified_checksum' => $sha,
        'verification_status' => 'verified',
        'scan_status' => 'not_scanned',
        'storage_state' => 'verified',
        'verified_at' => now(),
    ])->save();

    $asset = new Asset;
    $asset->forceFill([
        'id' => $assetId,
        'workspace_id' => $ws->id,
        'project_id' => $project->id,
        'display_name' => 'Test Clip',
        'normalized_name' => 'test-clip-'.substr($assetId, -6),
        'original_filename' => $mime === 'application/pdf' ? 'contract.pdf' : 'clip.mp4',
        'category' => $category,
        'lifecycle_state' => 'active',
        'next_version_number' => 2,
        'is_sensitive' => $category === 'contract_document',
        'manual_metadata' => [],
        'version' => 1,
        'created_by' => $owner->id,
    ])->save();

    $ver = new AssetVersion;
    $ver->forceFill([
        'id' => $verId,
        'workspace_id' => $ws->id,
        'project_id' => $project->id,
        'asset_id' => $asset->id,
        'object_id' => $obj->id,
        'version_number' => 1,
        'original_filename' => $asset->original_filename,
        'byte_size' => 1024000,
        'mime_type' => $mime,
        'extension' => $obj->extension,
        'checksum_sha256' => $sha,
        'verification_status' => 'verified',
        'scan_status' => 'not_scanned',
        'manual_metadata' => [],
        'uploaded_by' => $owner->id,
        'finalized_at' => now(),
    ])->save();

    $asset->current_version_id = $ver->id;
    $asset->save();

    return [$asset, $ver, $obj];
}

it('requests media processing idempotently and rejects sensitive contract documents', function () {
    [$owner, $ws, $project] = procSetup();
    [, $ver] = createVerifiedAssetVersion($ws, $project, $owner);
    [, $sensitiveVer] = createVerifiedAssetVersion($ws, $project, $owner, 'contract_document', 'application/pdf');

    // First request creates processing job + outbox event
    $r1 = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-versions/{$ver->id}/processing", [
        'job_type' => 'media_metadata',
    ])->assertCreated()->json('data');

    // Duplicate non-reprocess request returns identical logical request
    $r2 = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-versions/{$ver->id}/processing", [
        'job_type' => 'media_metadata',
    ])->assertCreated()->json('data');

    expect($r2['id'])->toBe($r1['id']);
    expect(DB::table('outbox_events')->where('event_type', 'media.processing.requested')->where('aggregate_id', $r1['id'])->count())->toBe(1);

    // Sensitive contract_document MUST be denied (403)
    $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-versions/{$sensitiveVer->id}/processing", [
        'job_type' => 'media_metadata',
    ])->assertForbidden();

    // Overview reflects queued count
    $this->getJson("/api/v1/workspaces/{$ws->id}/processing/overview")
        ->assertOk()
        ->assertJsonPath('data.jobs_by_status.queued', 1);
});

it('enforces exact derived storage quota accounting and idempotent result registration', function () {
    [$owner, $ws, $project] = procSetup();
    [$asset, $ver] = createVerifiedAssetVersion($ws, $project, $owner);

    DB::table('workspace_storage_quotas')->updateOrInsert(
        ['workspace_id' => $ws->id],
        [
            'id' => Str::uuid7()->toString(),
            'quota_bytes' => 1_000_000_000,
            'committed_bytes' => 600_000_000,
            'reserved_bytes' => 100_000_000,
            'updated_at' => now(),
            'created_at' => now(),
        ],
    );

    // Reserve 50,000,000 bytes for video proxy
    $quotaSvc = app(DerivedStorageQuotaService::class);
    $res = $quotaSvc->reserve($ws->id, $project->id, $ver->id, 50_000_000);
    expect((int) DB::table('workspace_storage_quotas')->where('workspace_id', $ws->id)->value('reserved_bytes'))->toBe(150_000_000);

    // Create matching processing request pointing to that reservation
    $req = new MediaProcessingRequest;
    $req->forceFill([
        'id' => Str::uuid7()->toString(),
        'workspace_id' => $ws->id,
        'project_id' => $project->id,
        'asset_id' => $asset->id,
        'asset_version_id' => $ver->id,
        'job_type' => 'video_proxy',
        'processor_profile' => 'proxy_720p_h264',
        'processor_version' => '1.0.0',
        'logical_key' => "{$ver->id}:video_proxy:proxy_720p_h264:1.0.0",
        'status' => 'running',
        'storage_reservation_id' => $res->id,
        'reserved_bytes' => 50_000_000,
        'correlation_id' => Str::uuid7()->toString(),
    ])->save();

    $proc = app(ProcessingService::class);
    $artId = Str::uuid7()->toString();
    $evId = Str::uuid7()->toString();
    $envelope = [
        'event_id' => $evId,
        'event_type' => 'media.processing.completed',
        'schema_version' => 1,
        'workspace_id' => $ws->id,
        'project_id' => $project->id,
        'payload' => [
            'engine_job_id' => Str::uuid7()->toString(),
            'logical_key' => $req->logical_key,
            'status' => 'succeeded',
            'attempt_count' => 1,
            'artifact' => [
                'engine_artifact_id' => $artId,
                'artifact_type' => 'proxy',
                'object_key' => "derived/{$ws->id}/{$project->id}/{$ver->id}/proxy_720p_h264/{$artId}.mp4",
                'byte_size' => 30_000_000,
                'mime_type' => 'video/mp4',
                'checksum_sha256' => str_repeat('a', 64),
                'width' => 1280,
                'height' => 720,
                'duration_ms' => 10000,
            ],
            'media_metadata' => [
                'width' => 1920,
                'height' => 1080,
                'frame_rate_num' => 24000,
                'frame_rate_den' => 1001,
                'video_codec' => 'h264',
                'audio_codec' => 'aac',
                'has_video' => true,
                'has_audio' => true,
                'stream_count' => 2,
            ],
        ],
    ];

    expect($proc->consumeEngineResult($envelope))->toBe('succeeded');
    // Duplicate delivery MUST be ignored without double-charging quota or duplicating artifact
    expect($proc->consumeEngineResult($envelope))->toBe('duplicate');

    $q = DB::table('workspace_storage_quotas')->where('workspace_id', $ws->id)->first();
    expect((int) $q->committed_bytes)->toBe(630_000_000);
    expect((int) $q->reserved_bytes)->toBe(100_000_000);
    expect((int) $q->quota_bytes - (int) $q->committed_bytes - (int) $q->reserved_bytes)->toBe(270_000_000);
    expect(DerivedAssetArtifact::where('asset_version_id', $ver->id)->count())->toBe(1);
    expect(AssetVersionMediaMetadata::where('asset_version_id', $ver->id)->first()->frame_rate_num)->toBe(24000);
    expect(AssetVersionMediaMetadata::where('asset_version_id', $ver->id)->first()->frame_rate_den)->toBe(1001);

    // Completed job cannot be cancelled
    $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/processing/jobs/{$req->id}/cancel")
        ->assertStatus(409);
});

it('handles cancellation, failure retry, and outbox claim SKIP LOCKED safety', function () {
    [$owner, $ws, $project] = procSetup();
    [, $ver] = createVerifiedAssetVersion($ws, $project, $owner);

    $r = $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-versions/{$ver->id}/processing", [
        'job_type' => 'audio_waveform',
    ])->assertCreated()->json('data');

    // Outbox publisher claimBatch claims the event once and does not double-claim
    $pub = app(OutboxPublisherService::class);
    $first = $pub->claimBatch('pub-1', 10);
    expect(count($first))->toBeGreaterThanOrEqual(1);
    $second = $pub->claimBatch('pub-2', 10);
    $claimedIds1 = array_column($first, 'id');
    $claimedIds2 = array_column($second, 'id');
    expect(array_intersect($claimedIds1, $claimedIds2))->toBe([]);

    // Cancel queued job releases reservation and is idempotent
    $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/processing/jobs/{$r['id']}/cancel")
        ->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/processing/jobs/{$r['id']}/cancel")
        ->assertOk()->assertJsonPath('data.status', 'cancelled');

    // Retry failed job transitions back to queued
    $req = MediaProcessingRequest::findOrFail($r['id']);
    $req->status = 'failed';
    $req->error_code = 'storage_error';
    $req->save();

    $this->postJson("/api/v1/workspaces/{$ws->id}/projects/{$project->id}/processing/jobs/{$r['id']}/retry")
        ->assertOk()->assertJsonPath('data.status', 'queued');
});
