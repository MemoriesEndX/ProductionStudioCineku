<?php

use App\Models\User;
use App\Services\Screenplays\FountainParserService;
use App\Services\WorkspaceProvisioning;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleTemplateSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(DatabaseTransactions::class);

function makePreprodUser(string $name = 'Writer'): User
{
    return User::factory()->create([
        'name' => $name,
        'email' => strtolower(Str::slug($name)).'-'.Str::random(6).'@example.invalid',
        'email_verified_at' => now(),
    ])->refresh();
}

function asPreprodUser(User $user)
{
    auth()->forgetGuards();

    return test()->actingAs($user, 'web')->withSession([
        'version' => $user->session_version,
        'auth.password_confirmed_at' => 0,
    ]);
}

beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    $this->seed(RoleTemplateSeeder::class);
});

it('parses Fountain subset deterministically with Indonesian text, explicit scene numbers, and duplicate warnings', function () {
    $parser = app(FountainParserService::class);
    $script = "Catatan awal.\r\n\r\nINT. WARUNG KOPI - PAGI #1#\r\nRINA menatap gelas kopi panas.\r\n\r\nEXT. JALAN RAYA - MALAM #12A#\r\nHujan turun deras.\r\n\r\n.FLASHBACK - KAMAR RINA\r\nKenangan masa kecil.\r\n\r\nINT. WARUNG KOPI - PAGI\r\nKopi mulai dingin.";

    $res = $parser->parse($script, 'fountain');
    expect($res['scenes'])->toHaveCount(5);
    expect($res['scenes'][0]['heading'])->toBe('OPENING / UNHEADED');
    expect($res['scenes'][1]['scene_number'])->toBe('1');
    expect($res['scenes'][1]['int_ext'])->toBe('int');
    expect($res['scenes'][1]['time_of_day'])->toBe('morning');
    expect($res['scenes'][2]['scene_number'])->toBe('12A');
    expect($res['scenes'][2]['int_ext'])->toBe('ext');
    expect($res['scenes'][2]['time_of_day'])->toBe('night');
    expect($res['scenes'][3]['heading'])->toBe('FLASHBACK - KAMAR RINA');
    expect(count($res['warnings']))->toBeGreaterThanOrEqual(2);
});

it('manages screenplay import preview/apply, stale fingerprint 409, stable scene identity, and keeps raw text out of audit logs', function () {
    $owner = makePreprodUser('Showrunner');
    $ws = app(WorkspaceProvisioning::class)->create($owner, ['name' => 'Script Studio', 'slug' => 'sc-'.strtolower(Str::random(6))]);

    $pid = asPreprodUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects", [
        'title' => 'Senja Naskah',
        'project_code' => 'SNK',
        'project_type' => 'short_film',
    ])->assertCreated()->json('data.id');

    $spId = asPreprodUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/screenplays", [
        'title' => 'Senja Draft',
        'screenplay_type' => 'short_film',
    ])->assertCreated()->json('data.id');

    $scriptV1 = "INT. KAFE - SIANG #1#\nRina duduk memegang surat rahasia.";
    $preview1 = asPreprodUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/screenplays/{$spId}/import/preview", [
        'source_format' => 'fountain',
        'source_text' => $scriptV1,
    ])->assertOk()->json('data');

    expect($preview1['summary']['new'])->toBe(1);
    expect(DB::table('scenes')->where('screenplay_id', $spId)->count())->toBe(0); // non-persistent preview

    $applied1 = asPreprodUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/screenplays/{$spId}/import/apply", [
        'expected_version' => $preview1['screenplay_version'],
        'preview_fingerprint' => $preview1['preview_fingerprint'],
        'revision_label' => 'Draft 1',
        'source_format' => 'fountain',
        'source_text' => $scriptV1,
    ])->assertOk()->json('data');
    expect($applied1['scenes_created'])->toBe(1);

    $sceneId = DB::table('scenes')->where('screenplay_id', $spId)->where('scene_number', '1')->value('id');

    // Attach breakdown element, annotation, character, location, task, and shot
    $cats = asPreprodUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/breakdown-categories")->assertOk()->json('data');
    $propsCat = collect($cats)->firstWhere('code', 'props');
    $elId = asPreprodUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/breakdown-elements", [
        'category_id' => $propsCat['id'],
        'name' => 'Surat Rahasia',
    ])->assertCreated()->json('data.id');

    asPreprodUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/scenes/{$sceneId}/breakdown", [
        'element_id' => $elId,
        'quantity' => 1,
        'unit' => 'pcs',
    ])->assertCreated();

    $anId = asPreprodUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/scenes/{$sceneId}/annotations", [
        'element_id' => $elId,
        'selected_text' => 'surat rahasia',
        'start_offset' => 20,
        'end_offset' => 33,
    ])->assertCreated()->json('data.id');

    $chId = asPreprodUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/characters", [
        'name' => 'Rina',
        'character_type' => 'lead',
    ])->assertCreated()->json('data.id');
    asPreprodUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/scenes/{$sceneId}/characters/{$chId}")->assertCreated();

    $locId = asPreprodUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/locations", [
        'name' => 'Kafe Braga',
        'int_ext' => 'int',
        'status' => 'confirmed',
    ])->assertCreated()->json('data.id');
    asPreprodUser($owner)->patchJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/scenes/{$sceneId}", ['production_location_id' => $locId])->assertOk();

    $taskId = asPreprodUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/tasks", ['title' => 'Siapkan surat'])->assertCreated()->json('data.id');
    asPreprodUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/scenes/{$sceneId}/tasks/{$taskId}")->assertCreated();

    $shotId = asPreprodUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/scenes/{$sceneId}/shots", [
        'shot_code' => '1A',
        'description' => 'Close-up surat di meja',
        'shot_size' => 'cu',
        'camera_angle' => 'high',
        'camera_movement' => 'static',
        'focal_length_mm' => 50,
        'frame_rate_fps' => 23.976,
        'estimated_duration_seconds' => 12,
    ])->assertCreated()->json('data.id');

    // Approve shot, then verify material edit invalidates approval -> revision_requested
    asPreprodUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/scenes/{$sceneId}/shots/{$shotId}/transition", [
        'status' => 'approved',
        'reason' => 'Approved by director',
    ])->assertOk();
    $afterEdit = asPreprodUser($owner)->patchJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/scenes/{$sceneId}/shots/{$shotId}", [
        'focal_length_mm' => 85,
    ])->assertOk()->json('data');
    expect($afterEdit['status'])->toBe('revision_requested');
    expect($afterEdit['approved_at'])->toBeNull();

    // Confidentiality: raw screenplay text must NEVER appear in audit_logs or outbox_events
    $rawAudits = DB::table('audit_logs')->where('workspace_id', $ws->id)->get()->toJson();
    expect($rawAudits)->not->toContain('Rina duduk memegang');
    $rawOutbox = DB::table('outbox_events')->where('workspace_id', $ws->id)->get()->toJson();
    expect($rawOutbox)->not->toContain('Rina duduk memegang');

    // Stale preview fingerprint returns 409
    $scriptV2 = "INT. KAFE - SIANG #1#\nRina membuka surat rahasia dan tersenyum.\n\nEXT. TAMAN - SORE #2#\nRina berjalan.";
    $preview2 = asPreprodUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/screenplays/{$spId}/import/preview", [
        'source_format' => 'fountain',
        'source_text' => $scriptV2,
    ])->assertOk()->json('data');

    asPreprodUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/screenplays/{$spId}/import/apply", [
        'expected_version' => $preview1['screenplay_version'],
        'preview_fingerprint' => $preview1['preview_fingerprint'],
        'revision_label' => 'Stale',
        'source_format' => 'fountain',
        'source_text' => $scriptV1,
    ])->assertStatus(409);

    // Apply Draft 2 -> preserves scene ID, breakdown, shot, task link; marks annotation stale
    $applied2 = asPreprodUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/screenplays/{$spId}/import/apply", [
        'expected_version' => $preview2['screenplay_version'],
        'preview_fingerprint' => $preview2['preview_fingerprint'],
        'revision_label' => 'Draft 2',
        'source_format' => 'fountain',
        'source_text' => $scriptV2,
    ])->assertOk()->json('data');
    expect($applied2['scenes_created'])->toBe(1);
    expect($applied2['scenes_updated'])->toBe(1);
    expect(DB::table('scenes')->where('id', $sceneId)->exists())->toBeTrue();
    expect(DB::table('scene_breakdown_elements')->where('scene_id', $sceneId)->count())->toBe(1);
    expect(DB::table('shots')->where('scene_id', $sceneId)->count())->toBe(1);
    expect(DB::table('scene_task_links')->where('scene_id', $sceneId)->count())->toBe(1);
    expect((bool) DB::table('script_annotations')->where('id', $anId)->value('is_stale'))->toBeTrue();

    // Reports work
    $bdRep = asPreprodUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/breakdown-reports")->assertOk()->json('data');
    expect(collect($bdRep['by_category'])->pluck('name'))->toContain('Props');
    $shRep = asPreprodUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shot-reports")->assertOk()->json('data');
    expect($shRep['total_shots'])->toBe(1);
    expect($shRep['total_estimated_seconds'])->toBe(12);
});

it('enforces cross-tenant isolation and blocks mutations on archived projects', function () {
    $ownerA = makePreprodUser('Preprod A');
    $wsA = app(WorkspaceProvisioning::class)->create($ownerA, ['name' => 'Studio PA', 'slug' => 'pa-'.strtolower(Str::random(6))]);
    $ownerB = makePreprodUser('Preprod B');
    $wsB = app(WorkspaceProvisioning::class)->create($ownerB, ['name' => 'Studio PB', 'slug' => 'pb-'.strtolower(Str::random(6))]);

    $projA = asPreprodUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/projects", [
        'title' => 'Secret Film',
        'project_code' => 'SFM',
        'project_type' => 'feature_film',
    ])->assertCreated()->json('data.id');

    $spA = asPreprodUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/projects/{$projA}/screenplays", [
        'title' => 'Confidential Script',
    ])->assertCreated()->json('data.id');

    // Cross-tenant isolation returns 404
    asPreprodUser($ownerB)->getJson("/api/v1/workspaces/{$wsB->id}/projects/{$projA}/screenplays")->assertStatus(404);
    asPreprodUser($ownerB)->getJson("/api/v1/workspaces/{$wsB->id}/projects/{$projA}/screenplays/{$spA}")->assertStatus(404);

    // Archived project rejects screenplay creation
    asPreprodUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/projects/{$projA}/archive")->assertOk();
    asPreprodUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/projects/{$projA}/screenplays", [
        'title' => 'Blocked Script',
    ])->assertStatus(409);
});

it('handles UTF-8 BOM, rejects oversized or invalid UTF-8 imports, and validates annotation text slice matches', function () {
    $parser = app(FountainParserService::class);

    // UTF-8 BOM before leading scene heading
    $bom = "\xEF\xBB\xBFINT. RUMAH - MALAM #1#\nDialog dengan karakter Unicode: café ☕";
    $parsed = $parser->parse($bom, 'fountain');
    expect($parsed['scenes'])->toHaveCount(1);
    expect($parsed['scenes'][0]['heading'])->toBe('INT. RUMAH - MALAM');
    expect($parsed['scenes'][0]['time_of_day'])->toBe('night');

    // Oversized > 512 KB rejected with 422
    expect(fn () => $parser->parse(str_repeat('A', 524_289), 'plain_text'))
        ->toThrow(HttpException::class);

    // Invalid UTF-8 rejected with 422
    expect(fn () => $parser->parse("\x80\x81\x82", 'plain_text'))
        ->toThrow(HttpException::class);

    $owner = makePreprodUser('Annot Guard');
    $ws = app(WorkspaceProvisioning::class)->create($owner, ['name' => 'AG Studio', 'slug' => 'ag-'.strtolower(Str::random(6))]);
    $pid = asPreprodUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects", [
        'title' => 'Unicode Film',
        'project_code' => 'UNF',
        'project_type' => 'short_film',
    ])->assertCreated()->json('data.id');

    $spId = asPreprodUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/screenplays", [
        'title' => 'Unicode Script',
    ])->assertCreated()->json('data.id');

    $sentinel = 'RAHASIA-SENTINEL-9988';
    $sceneText = "Rina memegang kopi ☕ dan {$sentinel}.";
    $scId = asPreprodUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/scenes", [
        'screenplay_id' => $spId,
        'scene_number' => '1',
        'heading' => 'INT. KAFE - PAGI',
        'script_text' => $sceneText,
    ])->assertCreated()->json('data.id');

    $cats = asPreprodUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/breakdown-categories")->assertOk()->json('data');
    $elId = asPreprodUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/breakdown-elements", [
        'category_id' => $cats[0]['id'],
        'name' => 'Kopi',
    ])->assertCreated()->json('data.id');

    // Mismatched selected_text at valid offset range must be rejected (422)
    asPreprodUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/scenes/{$scId}/annotations", [
        'element_id' => $elId,
        'selected_text' => 'bukan kopi',
        'start_offset' => 14,
        'end_offset' => 24,
    ])->assertStatus(422);

    // Exact Unicode slice passes (200/201)
    asPreprodUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/scenes/{$scId}/annotations", [
        'element_id' => $elId,
        'selected_text' => 'kopi ☕',
        'start_offset' => 14,
        'end_offset' => 20,
    ])->assertCreated();

    // Sentinel never leaks into audit_logs, activity_logs, or outbox_events
    expect(DB::table('audit_logs')->where('workspace_id', $ws->id)->get()->toJson())->not->toContain($sentinel);
    expect(DB::table('activity_logs')->where('workspace_id', $ws->id)->get()->toJson())->not->toContain($sentinel);
    expect(DB::table('outbox_events')->where('workspace_id', $ws->id)->get()->toJson())->not->toContain($sentinel);
});
