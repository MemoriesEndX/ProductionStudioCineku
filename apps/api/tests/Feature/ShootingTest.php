<?php

use App\Models\User;
use App\Services\WorkspaceProvisioning;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleTemplateSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

function makeShootUser(string $name = 'First AD'): User
{
    return User::factory()->create([
        'name' => $name,
        'email' => strtolower(Str::slug($name)).'-'.Str::random(6).'@example.invalid',
        'email_verified_at' => now(),
    ])->refresh();
}

function asShootUser(User $user)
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

it('supports multi-unit same-date days, overnight shooting, call sheet immutable snapshots, and stale publish 409', function () {
    $owner = makeShootUser('Line Producer');
    $ws = app(WorkspaceProvisioning::class)->create($owner, ['name' => 'Shoot Studio', 'slug' => 'sh-'.strtolower(Str::random(6))]);

    $pid = asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects", [
        'title' => 'Malam Jakarta',
        'project_code' => 'MJK',
        'project_type' => 'feature_film',
    ])->assertCreated()->json('data.id');

    // Auto-provision Main Unit + create Second Unit
    $units = asShootUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-units")->assertOk()->json('data');
    expect($units)->toHaveCount(1);
    $mainUnitId = $units[0]['id'];
    $secondUnitId = asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-units", [
        'name' => 'Second Unit',
        'code' => 'UNIT2',
        'unit_type' => 'second',
    ])->assertCreated()->json('data.id');

    // Location A & Location B
    $locA = asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/locations", ['name' => 'Location A', 'int_ext' => 'ext', 'status' => 'confirmed'])->assertCreated()->json('data.id');
    $locB = asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/locations", ['name' => 'Location B', 'int_ext' => 'int', 'status' => 'confirmed'])->assertCreated()->json('data.id');

    // Screenplay & Scene 12
    $spId = asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/screenplays", ['title' => 'Main Script'])->assertCreated()->json('data.id');
    $sceneId = asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/scenes", [
        'screenplay_id' => $spId,
        'scene_number' => '12',
        'heading' => 'EXT. JALAN MALAM - MALAM',
        'int_ext' => 'ext',
        'time_of_day' => 'night',
    ])->assertCreated()->json('data.id');

    // Two units shooting on the SAME local date (including overnight 18:00 -> 04:00 next day!)
    $day1Id = asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days", [
        'shooting_unit_id' => $mainUnitId,
        'production_location_id' => $locA,
        'shooting_date' => '2027-04-10',
        'timezone' => 'Asia/Jakarta',
        'general_call_at' => '2027-04-10T11:00:00Z', // 18:00 WIB
        'estimated_wrap_at' => '2027-04-10T21:00:00Z', // 04:00 WIB next day
    ])->assertCreated()->json('data.id');

    asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days", [
        'shooting_unit_id' => $secondUnitId,
        'production_location_id' => $locB,
        'shooting_date' => '2027-04-10',
    ])->assertCreated();

    // Schedule Scene 12 & call Performer A
    asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$day1Id}/strips", [
        'scene_id' => $sceneId,
        'strip_type' => 'scene',
        'label' => 'Scene 12 Opening',
        'starts_at' => '2027-04-10T12:00:00Z',
        'ends_at' => '2027-04-10T14:00:00Z',
    ])->assertCreated();

    asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$day1Id}/call-assignments", [
        'call_type' => 'cast',
        'display_name' => 'Performer A',
        'role_label' => 'Lead',
    ])->assertCreated();

    // Create & publish Call Sheet Rev 1
    $cs = asShootUser($owner)->putJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$day1Id}/call-sheet", [
        'title' => 'Call Sheet Day 1',
        'operational_contacts' => [['role' => '1st AD', 'name' => 'Budi', 'contact' => 'ext-101']],
    ])->assertOk()->json('data');

    // Missing or malformed expected_state_fingerprint MUST be rejected with 422
    asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$day1Id}/call-sheet/publish", [
        'expected_version' => $cs['version'],
    ])->assertStatus(422);
    asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$day1Id}/call-sheet/publish", [
        'expected_version' => $cs['version'],
        'expected_state_fingerprint' => 'not-a-sha256',
    ])->assertStatus(422);

    $rev1 = asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$day1Id}/call-sheet/publish", [
        'expected_version' => $cs['version'],
        'expected_state_fingerprint' => $cs['state_fingerprint'],
    ])->assertCreated()->json('data');
    expect($rev1['revision_number'])->toBe(1);
    expect($rev1['snapshot_json']['schedule'][0]['scene_number'])->toBe('12');
    expect($rev1['snapshot_json']['location']['name'])->toBe('Location A');

    // Stale expected_version returns 409
    asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$day1Id}/call-sheet/publish", [
        'expected_version' => $cs['version'],
        'expected_state_fingerprint' => $cs['state_fingerprint'],
    ])->assertStatus(409);

    // Mutate scene number & call sheet -> publish Rev 2
    asShootUser($owner)->patchJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/scenes/{$sceneId}", ['scene_number' => '15'])->assertOk();
    $cs2 = asShootUser($owner)->putJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$day1Id}/call-sheet", [
        'title' => 'Call Sheet Day 1 Revised',
    ])->assertOk()->json('data');

    $rev2 = asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$day1Id}/call-sheet/publish", [
        'expected_version' => $cs2['version'],
        'expected_state_fingerprint' => $cs2['state_fingerprint'],
    ])->assertCreated()->json('data');
    expect($rev2['revision_number'])->toBe(2);
    expect($rev2['snapshot_json']['schedule'][0]['scene_number'])->toBe('15');

    // Historical Rev 1 MUST remain superseded with its EXACT original snapshot!
    $revs = collect(asShootUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$day1Id}/call-sheet/revisions")->assertOk()->json('data'))->keyBy('revision_number');
    expect($revs[1]['status'])->toBe('superseded');
    expect($revs[1]['snapshot_json']['schedule'][0]['scene_number'])->toBe('12');
    expect($revs[1]['snapshot_json']['call_sheet_title'])->toBe('Call Sheet Day 1');
});

it('calculates mandatory 60% unique shot progress without double counting repeated executions and protects continuity confidentiality', function () {
    $owner = makeShootUser('Script Sup');
    $ws = app(WorkspaceProvisioning::class)->create($owner, ['name' => 'Prog Studio', 'slug' => 'pg-'.strtolower(Str::random(6))]);

    $pid = asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects", [
        'title' => 'Progress Film',
        'project_code' => 'PRF',
        'project_type' => 'short_film',
    ])->assertCreated()->json('data.id');

    $units = asShootUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-units")->assertOk()->json('data');
    $day1 = asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days", [
        'shooting_unit_id' => $units[0]['id'],
        'shooting_date' => '2027-05-01',
    ])->assertCreated()->json('data.id');
    $day2 = asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days", [
        'shooting_unit_id' => $units[0]['id'],
        'shooting_date' => '2027-05-02',
    ])->assertCreated()->json('data.id');

    $spId = asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/screenplays", ['title' => 'S'])->assertCreated()->json('data.id');
    $sc1 = asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/scenes", ['screenplay_id' => $spId, 'scene_number' => '1', 'heading' => 'INT. A - DAY'])->assertCreated()->json('data.id');

    $shots = [];
    for ($i = 1; $i <= 5; $i++) {
        $shots[] = asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/scenes/{$sc1}/shots", [
            'shot_code' => "1S{$i}",
            'description' => "Shot {$i}",
        ])->assertCreated()->json('data.id');
    }

    // Complete shots 0, 1, 2; defer shot 3; leave shot 4 pending
    $ex0 = asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$day1}/executions", ['shot_id' => $shots[0], 'status' => 'completed'])->assertCreated()->json('data.id');
    asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$day1}/executions", ['shot_id' => $shots[1], 'status' => 'completed'])->assertCreated();
    asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$day1}/executions", ['shot_id' => $shots[2], 'status' => 'completed'])->assertCreated();
    asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$day1}/executions", ['shot_id' => $shots[3], 'status' => 'deferred'])->assertCreated();
    // Repeated execution of shot 0 on Day 2 MUST NOT inflate unique completed count!
    asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$day2}/executions", ['shot_id' => $shots[0], 'status' => 'completed'])->assertCreated();

    // Multiple takes + preferred selection
    $t1 = asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shot-executions/{$ex0}/takes", ['result' => 'no_good', 'duration_seconds' => 15])->assertCreated()->json('data');
    $t2 = asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shot-executions/{$ex0}/takes", ['result' => 'good', 'duration_seconds' => 25])->assertCreated()->json('data');
    expect($t1['take_number'])->toBe(1);
    expect($t2['take_number'])->toBe(2);
    asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shot-executions/{$ex0}/takes/{$t2['id']}/select")->assertOk();

    // Continuity note sentinel excluded from audit logs
    $sentinel = 'CONT-PRIVATE-7744';
    asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$day1}/continuity-notes", [
        'category' => 'wardrobe',
        'body' => "Jaket bernoda kopi {$sentinel}",
    ])->assertCreated();
    expect(DB::table('audit_logs')->where('workspace_id', $ws->id)->get()->toJson())->not->toContain($sentinel);

    // Mandatory progress assertions: 3/5 unique shots = 60.0%
    $prog = asShootUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-progress")->assertOk()->json('data');
    expect($prog['planned_shots'])->toBe(5);
    expect($prog['unique_shots_completed'])->toBe(3);
    expect((float) $prog['shot_completion_percent'])->toBe(60.0);
    expect($prog['total_takes'])->toBe(2);
    expect($prog['good_takes'])->toBe(1);
    expect($prog['recorded_footage_seconds'])->toBe(40);

    // Wrapped day cannot be reopened without reason
    asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$day1}/transition", ['status' => 'wrapped'])->assertOk();
    asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$day1}/transition", ['status' => 'in_progress'])->assertStatus(422);

    // Finalize Daily Production Report snapshot
    $dpr = asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$day1}/reports/finalize", ['notes' => 'Good day on set'])->assertCreated()->json('data');
    expect($dpr['status'])->toBe('finalized');
    expect($dpr['snapshot_json']['unique_shots_completed'])->toBe(3);
    expect($dpr['snapshot_json']['total_takes'])->toBe(2);

    // Wrapped day guards block strip/execution/take mutations until explicitly reopened
    asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$day1}/strips", [
        'strip_type' => 'prep',
        'label' => 'Late Change',
    ])->assertStatus(409);
    asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shot-executions/{$ex0}/takes", [
        'result' => 'good',
    ])->assertStatus(409);
    asShootUser($owner)->patchJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shot-executions/{$ex0}", [
        'status' => 'deferred',
    ])->assertStatus(409);

    // Explicit reopen with reason restores mutability & preserves historical DPR Rev 1
    asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$day1}/transition", [
        'status' => 'in_progress',
        'reason' => 'Pickup shot approved by producer',
    ])->assertOk();
    asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shot-executions/{$ex0}/takes", [
        'result' => 'good',
        'duration_seconds' => 10,
    ])->assertCreated();
    $dpr2 = asShootUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$day1}/reports/finalize", ['notes' => 'Revised wrap'])->assertCreated()->json('data');
    expect($dpr2['revision_number'])->toBe(2);
    expect($dpr2['snapshot_json']['total_takes'])->toBe(3);
    $historicalDpr1 = DB::table('daily_production_reports')->where('id', $dpr['id'])->first();
    expect(json_decode($historicalDpr1->snapshot_json, true)['total_takes'])->toBe(2);
});

it('rejects stale call sheet state_fingerprint, isolates cross-tenant shooting resources, and guards archived projects', function () {
    $ownerA = makeShootUser('Producer A');
    $wsA = app(WorkspaceProvisioning::class)->create($ownerA, ['name' => 'Studio A', 'slug' => 'sa-'.strtolower(Str::random(6))]);
    $ownerB = makeShootUser('Producer B');
    $wsB = app(WorkspaceProvisioning::class)->create($ownerB, ['name' => 'Studio B', 'slug' => 'sb-'.strtolower(Str::random(6))]);

    $pidA = asShootUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/projects", [
        'title' => 'Film A',
        'project_code' => 'FLMA',
        'project_type' => 'short_film',
    ])->assertCreated()->json('data.id');

    $pidB = asShootUser($ownerB)->postJson("/api/v1/workspaces/{$wsB->id}/projects", [
        'title' => 'Film B',
        'project_code' => 'FLMB',
        'project_type' => 'short_film',
    ])->assertCreated()->json('data.id');

    $unitsA = asShootUser($ownerA)->getJson("/api/v1/workspaces/{$wsA->id}/projects/{$pidA}/shooting-units")->assertOk()->json('data');
    $dayA = asShootUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/projects/{$pidA}/shooting-days", [
        'shooting_unit_id' => $unitsA[0]['id'],
        'shooting_date' => '2027-06-01',
    ])->assertCreated()->json('data.id');

    // Cross-tenant isolation: Workspace B cannot view or modify Workspace A's shooting day (conceals existence with 404)
    asShootUser($ownerB)->getJson("/api/v1/workspaces/{$wsB->id}/projects/{$pidB}/shooting-days/{$dayA}")->assertNotFound();
    asShootUser($ownerB)->getJson("/api/v1/workspaces/{$wsA->id}/projects/{$pidA}/shooting-days/{$dayA}")->assertNotFound();

    // Call sheet fingerprint detects schedule mutations even when call_sheets.version has NOT changed
    $cs = asShootUser($ownerA)->putJson("/api/v1/workspaces/{$wsA->id}/projects/{$pidA}/shooting-days/{$dayA}/call-sheet", [
        'title' => 'CS Day 1',
    ])->assertOk()->json('data');
    expect($cs['state_fingerprint'])->toHaveLength(64);

    asShootUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/projects/{$pidA}/shooting-days/{$dayA}/strips", [
        'strip_type' => 'meal_break',
        'label' => 'Lunch Break',
    ])->assertCreated();

    asShootUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/projects/{$pidA}/shooting-days/{$dayA}/call-sheet/publish", [
        'expected_version' => $cs['version'],
        'expected_state_fingerprint' => $cs['state_fingerprint'],
    ])->assertStatus(409);

    $freshCs = asShootUser($ownerA)->getJson("/api/v1/workspaces/{$wsA->id}/projects/{$pidA}/shooting-days/{$dayA}/call-sheet")->assertOk()->json('data');
    asShootUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/projects/{$pidA}/shooting-days/{$dayA}/call-sheet/publish", [
        'expected_version' => $freshCs['version'],
        'expected_state_fingerprint' => $freshCs['state_fingerprint'],
    ])->assertCreated();

    // Archived project blocks new shooting units and days
    asShootUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/projects/{$pidA}/archive", ['reason' => 'Wrapped project'])->assertOk();
    asShootUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/projects/{$pidA}/shooting-units", [
        'name' => 'Late Unit',
        'code' => 'LATE',
        'unit_type' => 'custom',
    ])->assertStatus(409);
    asShootUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/projects/{$pidA}/shooting-days", [
        'shooting_unit_id' => $unitsA[0]['id'],
        'shooting_date' => '2027-06-02',
    ])->assertStatus(409);
});
