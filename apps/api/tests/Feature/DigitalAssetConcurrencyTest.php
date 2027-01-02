<?php

use App\Models\Asset;
use App\Models\AssetFolder;
use App\Models\AssetLink;
use App\Models\AssetObject;
use App\Models\AssetPurgeRequest;
use App\Models\AssetUploadSession;
use App\Models\AssetVersion;
use App\Models\Project;
use App\Models\Role;
use App\Models\StorageReservation;
use App\Models\WorkspaceMember;
use App\Models\WorkspaceMemberRole;
use App\Models\WorkspaceStorageQuota;
use App\Services\Assets\AssetStorageService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleTemplateSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/../Support/concurrency_helpers.php';

beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    $this->seed(RoleTemplateSeeder::class);
});

function damConcProject(string $prefix = 'DAM'): array
{
    $owner = createConcUser("Owner {$prefix}");
    $ws = createConcWorkspace($owner, $prefix);
    $project = new Project;
    $project->forceFill([
        'id' => Str::uuid7()->toString(),
        'workspace_id' => $ws->id,
        'title' => "DAM Film {$prefix}",
        'project_code' => strtoupper(substr($prefix, 0, 3)).random_int(100, 999),
        'slug' => strtolower($prefix).'-'.strtolower(Str::random(6)),
        'project_type' => 'feature_film',
        'status' => 'active',
        'lifecycle_stage' => 'production',
        'visibility' => 'workspace',
        'created_by' => $owner->id,
    ])->save();

    $quota = new WorkspaceStorageQuota;
    $quota->forceFill([
        'id' => Str::uuid7()->toString(),
        'workspace_id' => $ws->id,
        'quota_bytes' => 1_000_000_000,
        'committed_bytes' => 0,
        'reserved_bytes' => 0,
        'is_unlimited' => false,
        'version' => 1,
    ])->save();

    return [$owner, $ws, $project, $quota];
}

function damRunRace(array $specA, array $specB): array
{
    $out = runConcurrentWorkers($specA, $specB);

    return [$out['A'], $out['B']];
}

function damSeedObjectAndSession(string $wsId, string $projectId, int $actorId, int $byteSize = 16, ?string $assetId = null, string $status = 'initiated', ?string $expiresAt = null): array
{
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    $payload = str_pad($png, max($byteSize, strlen($png)), "\x00");
    $objId = Str::uuid7()->toString();
    $key = "workspaces/{$wsId}/projects/{$projectId}/objects/{$objId}";

    $obj = new AssetObject;
    $obj->forceFill([
        'id' => $objId,
        'workspace_id' => $wsId,
        'project_id' => $projectId,
        'object_key' => $key,
        'storage_disk' => 's3',
        'expected_byte_size' => strlen($payload),
        'declared_mime_type' => 'image/png',
        'extension' => 'png',
        'checksum_algorithm' => 'sha256',
        'expected_checksum' => hash('sha256', $payload),
        'verification_status' => 'pending',
        'scan_status' => 'not_scanned',
        'storage_state' => 'stored',
    ])->save();

    $session = new AssetUploadSession;
    $session->forceFill([
        'id' => Str::uuid7()->toString(),
        'workspace_id' => $wsId,
        'project_id' => $projectId,
        'actor_id' => $actorId,
        'asset_id' => $assetId,
        'object_id' => $obj->id,
        'display_name' => 'Slate '.Str::random(5),
        'original_filename' => 'slate-'.Str::random(4).'.png',
        'category' => 'production_still',
        'declared_mime_type' => 'image/png',
        'extension' => 'png',
        'expected_byte_size' => strlen($payload),
        'expected_checksum' => hash('sha256', $payload),
        'upload_method' => 'single_part',
        'status' => $status,
        'expires_at' => $expiresAt ?? now()->addHour(),
        'version' => 1,
    ])->save();

    $res = new StorageReservation;
    $res->forceFill([
        'id' => Str::uuid7()->toString(),
        'workspace_id' => $wsId,
        'project_id' => $projectId,
        'session_id' => $session->id,
        'reserved_bytes' => strlen($payload),
        'status' => 'reserved',
    ])->save();

    DB::table('workspace_storage_quotas')->where('workspace_id', $wsId)->increment('reserved_bytes', strlen($payload));

    $storage = app(AssetStorageService::class);
    $storage->ensureBucketExists();
    $storage->client()->putObject([
        'Bucket' => $storage->bucket(),
        'Key' => $key,
        'Body' => $payload,
        'ContentType' => 'image/png',
    ]);

    return [$obj, $session, $key, strlen($payload)];
}

function damCleanupS3(array $keys): void
{
    $storage = app(AssetStorageService::class);
    foreach ($keys as $k) {
        try {
            $storage->deleteObject($k);
        } catch (Throwable) {
        }
    }
}

it('DAM01 — concurrent folder creation with identical normalized sibling name allows exactly one', function () {
    [$owner, $ws, $project] = damConcProject('DAM01');
    try {
        $uri = "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-folders";
        $res = damRunRace(
            ['method' => 'POST', 'uri' => $uri, 'user_id' => $owner->id, 'body' => ['name' => 'Sound Rolls']],
            ['method' => 'POST', 'uri' => $uri, 'user_id' => $owner->id, 'body' => ['name' => '  sound   rolls ']],
        );
        $statuses = collect($res)->pluck('status')->sort()->values()->all();
        expect($statuses)->toBe([201, 409]);
        expect(AssetFolder::where('project_id', $project->id)->count())->toBe(1);
    } finally {
        cleanupConcWorkspace($ws->id, [$owner->id]);
    }
});

it('DAM02 — concurrent folder moves that would create a cycle serialize cleanly', function () {
    [$owner, $ws, $project] = damConcProject('DAM02');
    try {
        $a = (new AssetFolder)->forceFill(['id' => Str::uuid7()->toString(), 'workspace_id' => $ws->id, 'project_id' => $project->id, 'name' => 'A', 'normalized_name' => 'a', 'depth' => 0, 'version' => 1, 'created_by' => $owner->id]);
        $a->save();
        $b = (new AssetFolder)->forceFill(['id' => Str::uuid7()->toString(), 'workspace_id' => $ws->id, 'project_id' => $project->id, 'name' => 'B', 'normalized_name' => 'b', 'depth' => 0, 'version' => 1, 'created_by' => $owner->id]);
        $b->save();

        $res = damRunRace(
            ['method' => 'PATCH', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-folders/{$a->id}", 'user_id' => $owner->id, 'body' => ['parent_id' => $b->id]],
            ['method' => 'PATCH', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-folders/{$b->id}", 'user_id' => $owner->id, 'body' => ['parent_id' => $a->id]],
        );
        $statuses = collect($res)->pluck('status')->sort()->values()->all();
        expect($statuses)->toBe([200, 409]);
        $a->refresh();
        $b->refresh();
        expect($a->parent_id === $b->id && $b->parent_id === $a->id)->toBeFalse();
    } finally {
        cleanupConcWorkspace($ws->id, [$owner->id]);
    }
});

it('DAM03 — concurrent upload-session creation with identical Idempotency-Key returns one session', function () {
    [$owner, $ws, $project] = damConcProject('DAM03');
    try {
        $uri = "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads";
        $body = ['original_filename' => 'idem.png', 'display_name' => 'Idem', 'category' => 'production_still', 'declared_mime_type' => 'image/png', 'expected_byte_size' => 1024];
        $res = damRunRace(
            ['method' => 'POST', 'uri' => $uri, 'user_id' => $owner->id, 'body' => $body, 'headers' => ['Idempotency-Key' => 'dam03-same-key']],
            ['method' => 'POST', 'uri' => $uri, 'user_id' => $owner->id, 'body' => $body, 'headers' => ['Idempotency-Key' => 'dam03-same-key']],
        );
        expect(collect($res)->pluck('status')->all())->toBe([201, 201]);
        expect(AssetUploadSession::where('project_id', $project->id)->count())->toBe(1);
        expect((int) DB::table('workspace_storage_quotas')->where('workspace_id', $ws->id)->value('reserved_bytes'))->toBe(1024);
    } finally {
        cleanupConcWorkspace($ws->id, [$owner->id]);
    }
});

it('DAM04 — concurrent quota reservations exceeding 300MB available (Fixture B: two 200MB requests)', function () {
    [$owner, $ws, $project] = damConcProject('DAM04');
    try {
        DB::table('workspace_storage_quotas')->where('workspace_id', $ws->id)->update([
            'quota_bytes' => 1_000_000_000,
            'committed_bytes' => 600_000_000,
            'reserved_bytes' => 100_000_000,
        ]);
        $uri = "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads";
        $res = damRunRace(
            ['method' => 'POST', 'uri' => $uri, 'user_id' => $owner->id, 'body' => ['original_filename' => 'a.mp4', 'declared_mime_type' => 'video/mp4', 'expected_byte_size' => 200_000_000, 'upload_method' => 'multipart']],
            ['method' => 'POST', 'uri' => $uri, 'user_id' => $owner->id, 'body' => ['original_filename' => 'b.mp4', 'declared_mime_type' => 'video/mp4', 'expected_byte_size' => 200_000_000, 'upload_method' => 'multipart']],
        );
        $statuses = collect($res)->pluck('status')->sort()->values()->all();
        expect($statuses)->toBe([201, 409]);
        $q = DB::table('workspace_storage_quotas')->where('workspace_id', $ws->id)->first();
        expect((int) $q->reserved_bytes)->toBe(300_000_000);
        expect((int) $q->quota_bytes - (int) $q->committed_bytes - (int) $q->reserved_bytes)->toBe(100_000_000);
    } finally {
        cleanupConcWorkspace($ws->id, [$owner->id]);
    }
});

it('DAM05 — concurrent quota limit reduction vs upload reservation prevents oversubscription', function () {
    [$owner, $ws, $project] = damConcProject('DAM05');
    try {
        DB::table('workspace_storage_quotas')->where('workspace_id', $ws->id)->update([
            'quota_bytes' => 100_000_000,
            'committed_bytes' => 0,
            'reserved_bytes' => 0,
        ]);
        $res = damRunRace(
            ['method' => 'PATCH', 'uri' => "/api/v1/workspaces/{$ws->id}/storage/quota", 'user_id' => $owner->id, 'body' => ['quota_bytes' => 10_000_000, 'is_unlimited' => false]],
            ['method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads", 'user_id' => $owner->id, 'body' => ['original_filename' => 'big.mp4', 'declared_mime_type' => 'video/mp4', 'expected_byte_size' => 50_000_000, 'upload_method' => 'multipart']],
        );
        $q = DB::table('workspace_storage_quotas')->where('workspace_id', $ws->id)->first();
        expect((int) $q->committed_bytes + (int) $q->reserved_bytes)->toBeLessThanOrEqual((int) $q->quota_bytes);
        expect(in_array(409, collect($res)->pluck('status')->all(), true))->toBeTrue();
    } finally {
        cleanupConcWorkspace($ws->id, [$owner->id]);
    }
});

it('DAM06 — concurrent finalization of same upload session creates exactly one version and commits once', function () {
    [$owner, $ws, $project] = damConcProject('DAM06');
    $keys = [];
    try {
        [, $session, $key, $size] = damSeedObjectAndSession($ws->id, $project->id, $owner->id);
        $keys[] = $key;
        $uri = "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$session->id}/finalize";
        $res = damRunRace(
            ['method' => 'POST', 'uri' => $uri, 'user_id' => $owner->id],
            ['method' => 'POST', 'uri' => $uri, 'user_id' => $owner->id],
        );
        expect(collect($res)->pluck('status')->all())->toBe([200, 200]);
        expect(AssetVersion::where('project_id', $project->id)->count())->toBe(1);
        $q = DB::table('workspace_storage_quotas')->where('workspace_id', $ws->id)->first();
        expect((int) $q->committed_bytes)->toBe($size);
        expect((int) $q->reserved_bytes)->toBe(0);
    } finally {
        damCleanupS3($keys);
        cleanupConcWorkspace($ws->id, [$owner->id]);
    }
});

it('DAM07 — concurrent version uploads for same logical asset assign unique sequential version numbers', function () {
    [$owner, $ws, $project] = damConcProject('DAM07');
    $keys = [];
    try {
        $asset = new Asset;
        $asset->forceFill([
            'id' => Str::uuid7()->toString(), 'workspace_id' => $ws->id, 'project_id' => $project->id,
            'display_name' => 'Master Still', 'normalized_name' => 'master still', 'original_filename' => 'v1.png',
            'category' => 'production_still', 'lifecycle_state' => 'active', 'next_version_number' => 1, 'version' => 1, 'created_by' => $owner->id,
        ])->save();

        [, $s1, $k1] = damSeedObjectAndSession($ws->id, $project->id, $owner->id, 68, $asset->id);
        [, $s2, $k2] = damSeedObjectAndSession($ws->id, $project->id, $owner->id, 69, $asset->id);
        $keys[] = $k1;
        $keys[] = $k2;

        $res = damRunRace(
            ['method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$s1->id}/finalize", 'user_id' => $owner->id],
            ['method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$s2->id}/finalize", 'user_id' => $owner->id],
        );
        expect(collect($res)->pluck('status')->all())->toBe([200, 200]);
        $nums = AssetVersion::where('asset_id', $asset->id)->orderBy('version_number')->pluck('version_number')->all();
        expect($nums)->toBe([1, 2]);
    } finally {
        damCleanupS3($keys);
        cleanupConcWorkspace($ws->id, [$owner->id]);
    }
});

it('DAM08 — upload finalization vs session abort resolves to a single consistent terminal state', function () {
    [$owner, $ws, $project] = damConcProject('DAM08');
    $keys = [];
    try {
        [, $s, $key] = damSeedObjectAndSession($ws->id, $project->id, $owner->id);
        $keys[] = $key;
        $res = damRunRace(
            ['method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$s->id}/finalize", 'user_id' => $owner->id],
            ['method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$s->id}/abort", 'user_id' => $owner->id],
        );
        $s->refresh();
        expect(in_array($s->status, ['completed', 'aborted'], true))->toBeTrue();
        expect(collect($res)->pluck('status')->contains(409))->toBeTrue();
        expect((int) DB::table('workspace_storage_quotas')->where('workspace_id', $ws->id)->value('reserved_bytes'))->toBe(0);
    } finally {
        damCleanupS3($keys);
        cleanupConcWorkspace($ws->id, [$owner->id]);
    }
});

it('DAM09 — expired upload session rejects finalization with 409', function () {
    [$owner, $ws, $project] = damConcProject('DAM09');
    $keys = [];
    try {
        [, $s, $key] = damSeedObjectAndSession($ws->id, $project->id, $owner->id, 68, null, 'initiated', now()->subMinute()->toIso8601String());
        $keys[] = $key;
        $res = damRunRace(
            ['method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$s->id}/finalize", 'user_id' => $owner->id],
            ['method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$s->id}/finalize", 'user_id' => $owner->id],
        );
        expect(collect($res)->pluck('status')->all())->toBe([409, 409]);
        expect(AssetVersion::where('project_id', $project->id)->count())->toBe(0);
    } finally {
        damCleanupS3($keys);
        cleanupConcWorkspace($ws->id, [$owner->id]);
    }
});

it('DAM10 — asset archive vs version finalization serializes cleanly', function () {
    [$owner, $ws, $project] = damConcProject('DAM10');
    $keys = [];
    try {
        $asset = (new Asset)->forceFill([
            'id' => Str::uuid7()->toString(), 'workspace_id' => $ws->id, 'project_id' => $project->id,
            'display_name' => 'Archive Race', 'normalized_name' => 'archive race', 'original_filename' => 'ar.png',
            'category' => 'production_still', 'lifecycle_state' => 'active', 'next_version_number' => 1, 'version' => 1, 'created_by' => $owner->id,
        ]);
        $asset->save();
        [, $s, $key] = damSeedObjectAndSession($ws->id, $project->id, $owner->id, 68, $asset->id);
        $keys[] = $key;

        $res = damRunRace(
            ['method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/assets/{$asset->id}/lifecycle/archive", 'user_id' => $owner->id],
            ['method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$s->id}/finalize", 'user_id' => $owner->id],
        );
        expect($res[0]['status'])->toBe(200);
        expect(in_array($res[1]['status'], [200, 409], true))->toBeTrue();
        expect($asset->refresh()->lifecycle_state)->toBe('archived');
    } finally {
        damCleanupS3($keys);
        cleanupConcWorkspace($ws->id, [$owner->id]);
    }
});

it('DAM11 — project archival vs upload finalization blocks post-archive finalization', function () {
    [$owner, $ws, $project] = damConcProject('DAM11');
    $keys = [];
    try {
        [, $s, $key] = damSeedObjectAndSession($ws->id, $project->id, $owner->id);
        $keys[] = $key;
        $res = damRunRace(
            ['method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/archive", 'user_id' => $owner->id],
            ['method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$s->id}/finalize", 'user_id' => $owner->id],
        );
        expect($res[0]['status'])->toBe(200);
        expect(in_array($res[1]['status'], [200, 409], true))->toBeTrue();
        expect($project->refresh()->archived_at)->not->toBeNull();
    } finally {
        damCleanupS3($keys);
        cleanupConcWorkspace($ws->id, [$owner->id]);
    }
});

it('DAM12 — permission revocation prevents unauthorized upload finalization', function () {
    [$owner, $ws, $project] = damConcProject('DAM12');
    $viewer = createConcUser('Dam Viewer');
    $mem = new WorkspaceMember;
    $mem->forceFill([
        'id' => Str::uuid7()->toString(), 'workspace_id' => $ws->id, 'user_id' => $viewer->id,
        'status' => 'active', 'joined_at' => now(),
    ])->save();
    $role = Role::where('workspace_id', $ws->id)->where('code', 'viewer')->firstOrFail();
    (new WorkspaceMemberRole)->forceFill([
        'workspace_id' => $ws->id, 'workspace_member_id' => $mem->id, 'role_id' => $role->id,
    ])->save();

    $keys = [];
    try {
        [, $s, $key] = damSeedObjectAndSession($ws->id, $project->id, $viewer->id);
        $keys[] = $key;
        $res = damRunRace(
            ['method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$s->id}/finalize", 'user_id' => $viewer->id],
            ['method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$s->id}/finalize", 'user_id' => $viewer->id],
        );
        expect(collect($res)->pluck('status')->all())->toBe([403, 403]);
        expect(AssetVersion::where('project_id', $project->id)->count())->toBe(0);
    } finally {
        damCleanupS3($keys);
        cleanupConcWorkspace($ws->id, [$owner->id, $viewer->id]);
    }
});

it('DAM13 — permanent purge blocked when protected historical reference exists', function () {
    [$owner, $ws, $project] = damConcProject('DAM13');
    $keys = [];
    try {
        [$obj, , $key, $size] = damSeedObjectAndSession($ws->id, $project->id, $owner->id);
        $keys[] = $key;
        $asset = (new Asset)->forceFill([
            'id' => Str::uuid7()->toString(), 'workspace_id' => $ws->id, 'project_id' => $project->id,
            'display_name' => 'Protected', 'normalized_name' => 'protected', 'original_filename' => 'p.png',
            'category' => 'master', 'lifecycle_state' => 'archived', 'next_version_number' => 2, 'version' => 1, 'created_by' => $owner->id, 'archived_at' => now(),
        ]);
        $asset->save();
        $ver = (new AssetVersion)->forceFill([
            'id' => Str::uuid7()->toString(), 'workspace_id' => $ws->id, 'project_id' => $project->id,
            'asset_id' => $asset->id, 'object_id' => $obj->id, 'version_number' => 1,
            'original_filename' => 'p.png', 'byte_size' => $size, 'mime_type' => 'image/png', 'extension' => 'png',
            'verification_status' => 'verified', 'scan_status' => 'not_scanned', 'uploaded_by' => $owner->id,
        ]);
        $ver->save();
        $asset->current_version_id = $ver->id;
        $asset->save();

        (new AssetLink)->forceFill([
            'id' => Str::uuid7()->toString(), 'workspace_id' => $ws->id, 'project_id' => $project->id,
            'asset_id' => $asset->id, 'asset_version_id' => $ver->id, 'entity_type' => 'deliverable',
            'entity_id' => Str::uuid7()->toString(), 'role' => 'master', 'is_protected_reference' => true, 'created_by' => $owner->id,
        ])->save();

        $res = damRunRace(
            ['method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/assets/{$asset->id}/purge", 'user_id' => $owner->id, 'body' => ['confirm' => true, 'reason' => 'Attempt purge protected']],
            ['method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/assets/{$asset->id}/purge", 'user_id' => $owner->id, 'body' => ['confirm' => true, 'reason' => 'Attempt purge protected']],
        );
        expect(collect($res)->pluck('status')->all())->toBe([409, 409]);
        expect($asset->refresh()->lifecycle_state)->toBe('archived');
    } finally {
        damCleanupS3($keys);
        cleanupConcWorkspace($ws->id, [$owner->id]);
    }
});

it('DAM14 — concurrent purge requests for same physical object execute purge exactly once', function () {
    [$owner, $ws, $project] = damConcProject('DAM14');
    $keys = [];
    try {
        [$obj, , $key, $size] = damSeedObjectAndSession($ws->id, $project->id, $owner->id);
        $keys[] = $key;
        $obj->actual_byte_size = $size;
        $obj->storage_state = 'verified';
        $obj->save();
        DB::table('workspace_storage_quotas')->where('workspace_id', $ws->id)->update(['committed_bytes' => $size, 'reserved_bytes' => 0]);

        $asset = (new Asset)->forceFill([
            'id' => Str::uuid7()->toString(), 'workspace_id' => $ws->id, 'project_id' => $project->id,
            'display_name' => 'Purgeable', 'normalized_name' => 'purgeable', 'original_filename' => 'd.png',
            'category' => 'other', 'lifecycle_state' => 'trashed', 'next_version_number' => 2, 'version' => 1, 'created_by' => $owner->id, 'trashed_at' => now(),
        ]);
        $asset->save();
        $ver = (new AssetVersion)->forceFill([
            'id' => Str::uuid7()->toString(), 'workspace_id' => $ws->id, 'project_id' => $project->id,
            'asset_id' => $asset->id, 'object_id' => $obj->id, 'version_number' => 1,
            'original_filename' => 'd.png', 'byte_size' => $size, 'mime_type' => 'image/png', 'extension' => 'png',
            'verification_status' => 'verified', 'scan_status' => 'not_scanned', 'uploaded_by' => $owner->id,
        ]);
        $ver->save();
        $asset->current_version_id = $ver->id;
        $asset->save();

        $uri = "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/assets/{$asset->id}/purge";
        $res = damRunRace(
            ['method' => 'POST', 'uri' => $uri, 'user_id' => $owner->id, 'body' => ['confirm' => true, 'reason' => 'Approved cleanup']],
            ['method' => 'POST', 'uri' => $uri, 'user_id' => $owner->id, 'body' => ['confirm' => true, 'reason' => 'Approved cleanup']],
        );
        $statuses = collect($res)->pluck('status')->sort()->values()->all();
        expect(in_array($statuses, [[200, 409], [200, 200]], true))->toBeTrue();
        expect(AssetPurgeRequest::where('object_id', $obj->id)->count())->toBe(1);
        expect((int) DB::table('workspace_storage_quotas')->where('workspace_id', $ws->id)->value('committed_bytes'))->toBe(0);
    } finally {
        damCleanupS3($keys);
        cleanupConcWorkspace($ws->id, [$owner->id]);
    }
});

it('DAM15 — dry-run reconciliation concurrent with upload finalization never deletes or corrupts', function () {
    [$owner, $ws, $project] = damConcProject('DAM15');
    $keys = [];
    try {
        [, $s, $key, $size] = damSeedObjectAndSession($ws->id, $project->id, $owner->id);
        $keys[] = $key;
        $res = damRunRace(
            ['method' => 'GET', 'uri' => "/api/v1/workspaces/{$ws->id}/storage/reconciliation", 'user_id' => $owner->id],
            ['method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-uploads/{$s->id}/finalize", 'user_id' => $owner->id],
        );
        expect($res[0]['status'])->toBe(200);
        expect($res[1]['status'])->toBe(200);
        expect(AssetVersion::where('project_id', $project->id)->count())->toBe(1);
        expect((int) DB::table('workspace_storage_quotas')->where('workspace_id', $ws->id)->value('committed_bytes'))->toBe($size);
    } finally {
        damCleanupS3($keys);
        cleanupConcWorkspace($ws->id, [$owner->id]);
    }
});

it('DAM16 — concurrent restoration with conflicting folder name allows exactly one', function () {
    [$owner, $ws, $project] = damConcProject('DAM16');
    try {
        $f1 = (new AssetFolder)->forceFill(['id' => Str::uuid7()->toString(), 'workspace_id' => $ws->id, 'project_id' => $project->id, 'name' => 'Selects', 'normalized_name' => 'selects', 'depth' => 0, 'version' => 1, 'created_by' => $owner->id, 'archived_at' => now()]);
        $f1->save();
        $f2 = (new AssetFolder)->forceFill(['id' => Str::uuid7()->toString(), 'workspace_id' => $ws->id, 'project_id' => $project->id, 'name' => 'Selects', 'normalized_name' => 'selects', 'depth' => 0, 'version' => 1, 'created_by' => $owner->id, 'archived_at' => now()]);
        $f2->save();

        $res = damRunRace(
            ['method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-folders/{$f1->id}/restore", 'user_id' => $owner->id],
            ['method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$project->id}/asset-folders/{$f2->id}/restore", 'user_id' => $owner->id],
        );
        expect(collect($res)->pluck('status')->sort()->values()->all())->toBe([200, 409]);
        expect(AssetFolder::where('project_id', $project->id)->whereNull('archived_at')->count())->toBe(1);
    } finally {
        cleanupConcWorkspace($ws->id, [$owner->id]);
    }
});
