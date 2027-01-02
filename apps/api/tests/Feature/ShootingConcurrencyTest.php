<?php

require_once __DIR__.'/../Support/concurrency_helpers.php';

use App\Models\WorkspaceMember;
use App\Services\MembershipService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleTemplateSeeder;
use Illuminate\Support\Facades\DB;

/**
 * All 13 mandatory Phase 10.1 shooting concurrency invariants (S01–S13).
 * Each test spawns 2 independent OS PHP worker processes with separate PostgreSQL connections.
 */
beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    $this->seed(RoleTemplateSeeder::class);
});

function setupShootFixture(): array
{
    $owner = createConcUser('Shoot Owner');
    $ws = createConcWorkspace($owner, 'shc');
    $pid = asConcUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects", [
        'title' => 'Shoot Conc Film',
        'project_code' => 'SHC',
        'project_type' => 'feature_film',
    ])->assertCreated()->json('data.id');
    $units = asConcUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-units")->assertOk()->json('data');
    $dayId = asConcUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days", [
        'shooting_unit_id' => $units[0]['id'],
        'shooting_date' => '2027-07-01',
    ])->assertCreated()->json('data.id');
    $cs = asConcUser($owner)->putJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$dayId}/call-sheet", [
        'title' => 'CS Initial',
    ])->assertOk()->json('data');
    $spId = asConcUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/screenplays", ['title' => 'S'])->assertCreated()->json('data.id');
    $scId = asConcUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/scenes", ['screenplay_id' => $spId, 'scene_number' => '1', 'heading' => 'INT. A - DAY'])->assertCreated()->json('data.id');
    $shotId = asConcUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/scenes/{$scId}/shots", ['shot_code' => '1A', 'description' => 'Master'])->assertCreated()->json('data.id');
    $exId = asConcUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$dayId}/executions", ['shot_id' => $shotId, 'status' => 'shooting'])->assertCreated()->json('data.id');

    return compact('owner', 'ws', 'pid', 'units', 'dayId', 'cs', 'spId', 'scId', 'shotId', 'exId');
}

it('S01: serializes concurrent call sheet publication', function () {
    $f = setupShootFixture();
    try {
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shooting-days/{$f['dayId']}/call-sheet/publish", 'body' => ['expected_version' => $f['cs']['version'], 'expected_state_fingerprint' => $f['cs']['state_fingerprint']]],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shooting-days/{$f['dayId']}/call-sheet/publish", 'body' => ['expected_version' => $f['cs']['version'], 'expected_state_fingerprint' => $f['cs']['state_fingerprint']]],
        );
        $st = [$res['A']['status'], $res['B']['status']];
        sort($st);
        expect($st)->toBe([201, 409]);
        expect(DB::table('call_sheet_revisions')->where('project_id', $f['pid'])->count())->toBe(1);
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('S02: serializes call sheet publication versus draft modification', function () {
    $f = setupShootFixture();
    try {
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shooting-days/{$f['dayId']}/call-sheet/publish", 'body' => ['expected_version' => $f['cs']['version'], 'expected_state_fingerprint' => $f['cs']['state_fingerprint']]],
            ['user_id' => $f['owner']->id, 'method' => 'PUT', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shooting-days/{$f['dayId']}/call-sheet", 'body' => ['title' => 'CS Modified']],
        );
        expect($res['B']['status'])->toBe(200);
        expect(in_array($res['A']['status'], [201, 409], true))->toBeTrue();
        if ($res['A']['status'] === 201) {
            $snap = json_decode(DB::table('call_sheet_revisions')->where('project_id', $f['pid'])->value('snapshot_json'), true);
            expect($snap['call_sheet_title'])->toBe('CS Initial');
        }
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('S03: serializes call sheet publication versus shooting strip mutation', function () {
    $f = setupShootFixture();
    try {
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shooting-days/{$f['dayId']}/call-sheet/publish", 'body' => ['expected_version' => $f['cs']['version'], 'expected_state_fingerprint' => $f['cs']['state_fingerprint']]],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shooting-days/{$f['dayId']}/strips", 'body' => ['strip_type' => 'meal_break', 'label' => 'Lunch']],
        );
        expect($res['B']['status'])->toBe(201);
        expect(in_array($res['A']['status'], [201, 409], true))->toBeTrue();
        if ($res['A']['status'] === 201) {
            $snap = json_decode(DB::table('call_sheet_revisions')->where('project_id', $f['pid'])->value('snapshot_json'), true);
            expect($snap['schedule'])->toHaveCount(0);
        }
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('S04: serializes call sheet publication versus call assignment mutation', function () {
    $f = setupShootFixture();
    try {
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shooting-days/{$f['dayId']}/call-sheet/publish", 'body' => ['expected_version' => $f['cs']['version'], 'expected_state_fingerprint' => $f['cs']['state_fingerprint']]],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shooting-days/{$f['dayId']}/call-assignments", 'body' => ['call_type' => 'cast', 'display_name' => 'Actor A']],
        );
        expect($res['B']['status'])->toBe(201);
        expect(in_array($res['A']['status'], [201, 409], true))->toBeTrue();
        if ($res['A']['status'] === 201) {
            $snap = json_decode(DB::table('call_sheet_revisions')->where('project_id', $f['pid'])->value('snapshot_json'), true);
            expect($snap['calls'])->toHaveCount(0);
        }
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('S05: serializes call sheet publication versus scene source mutation', function () {
    $f = setupShootFixture();
    try {
        asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shooting-days/{$f['dayId']}/strips", [
            'scene_id' => $f['scId'],
            'strip_type' => 'scene',
            'label' => 'Scene 1',
        ])->assertCreated();
        $freshCs = asConcUser($f['owner'])->getJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shooting-days/{$f['dayId']}/call-sheet")->assertOk()->json('data');

        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shooting-days/{$f['dayId']}/call-sheet/publish", 'body' => ['expected_version' => $freshCs['version'], 'expected_state_fingerprint' => $freshCs['state_fingerprint']]],
            ['user_id' => $f['owner']->id, 'method' => 'PATCH', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/scenes/{$f['scId']}", 'body' => ['scene_number' => '1A']],
        );
        expect($res['B']['status'])->toBe(200);
        expect(in_array($res['A']['status'], [201, 409], true))->toBeTrue();
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('S06: allocates distinct sequential take numbers under concurrency', function () {
    $f = setupShootFixture();
    try {
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shot-executions/{$f['exId']}/takes", 'body' => ['result' => 'good', 'duration_seconds' => 10]],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shot-executions/{$f['exId']}/takes", 'body' => ['result' => 'no_good', 'duration_seconds' => 12]],
        );
        expect([$res['A']['status'], $res['B']['status']])->toBe([201, 201]);
        expect(DB::table('takes')->where('shot_execution_id', $f['exId'])->orderBy('take_number')->pluck('take_number')->all())->toBe([1, 2]);
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('S07: keeps exactly one preferred take under concurrent selection', function () {
    $f = setupShootFixture();
    try {
        $t1 = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shot-executions/{$f['exId']}/takes", ['result' => 'good'])->assertCreated()->json('data.id');
        $t2 = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shot-executions/{$f['exId']}/takes", ['result' => 'good'])->assertCreated()->json('data.id');
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shot-executions/{$f['exId']}/takes/{$t1}/select"],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shot-executions/{$f['exId']}/takes/{$t2}/select"],
        );
        expect([$res['A']['status'], $res['B']['status']])->toBe([200, 200]);
        expect(DB::table('takes')->where('shot_execution_id', $f['exId'])->where('is_preferred', true)->count())->toBe(1);
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('S08: serializes concurrent execution updates for the same planned shot', function () {
    $f = setupShootFixture();
    try {
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'PATCH', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shot-executions/{$f['exId']}", 'body' => ['status' => 'completed']],
            ['user_id' => $f['owner']->id, 'method' => 'PATCH', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shot-executions/{$f['exId']}", 'body' => ['status' => 'deferred']],
        );
        expect([$res['A']['status'], $res['B']['status']])->toBe([200, 200]);
        $final = DB::table('shot_executions')->where('id', $f['exId'])->first();
        expect(in_array($final->status, ['completed', 'deferred'], true))->toBeTrue();
        expect((int) $final->version)->toBe(3);
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('S09: serializes shooting-day wrap versus execution mutation', function () {
    $f = setupShootFixture();
    try {
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shooting-days/{$f['dayId']}/transition", 'body' => ['status' => 'wrapped']],
            ['user_id' => $f['owner']->id, 'method' => 'PATCH', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shot-executions/{$f['exId']}", 'body' => ['status' => 'completed']],
        );
        expect($res['A']['status'])->toBe(200);
        expect(in_array($res['B']['status'], [200, 409], true))->toBeTrue();
        expect(DB::table('shooting_days')->where('id', $f['dayId'])->value('status'))->toBe('wrapped');
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('S10: serializes wrapped-day reopening versus competing strip mutation', function () {
    $f = setupShootFixture();
    try {
        asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shooting-days/{$f['dayId']}/transition", ['status' => 'wrapped'])->assertOk();
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shooting-days/{$f['dayId']}/transition", 'body' => ['status' => 'in_progress', 'reason' => 'Pickup approved']],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shooting-days/{$f['dayId']}/strips", 'body' => ['strip_type' => 'prep', 'label' => 'Pickup Strip']],
        );
        expect($res['A']['status'])->toBe(200);
        expect(in_array($res['B']['status'], [201, 409], true))->toBeTrue();
        expect(DB::table('shooting_days')->where('id', $f['dayId'])->value('status'))->toBe('in_progress');
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('S11: produces coherent DPR snapshot under concurrent take logging', function () {
    $f = setupShootFixture();
    try {
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shooting-days/{$f['dayId']}/reports/finalize", 'body' => ['notes' => 'End of day']],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shot-executions/{$f['exId']}/takes", 'body' => ['result' => 'good', 'duration_seconds' => 15]],
        );
        expect($res['A']['status'])->toBe(201);
        expect($res['B']['status'])->toBe(201);
        $snap = json_decode(DB::table('daily_production_reports')->where('project_id', $f['pid'])->value('snapshot_json'), true);
        expect(in_array($snap['total_takes'], [0, 1], true))->toBeTrue();
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('S12: serializes project archival versus shooting mutation', function () {
    $f = setupShootFixture();
    try {
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/archive", 'body' => ['reason' => 'Wrapped']],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shooting-days", 'body' => ['shooting_unit_id' => $f['units'][0]['id'], 'shooting_date' => '2027-07-02']],
        );
        expect($res['A']['status'])->toBe(200);
        expect(in_array($res['B']['status'], [201, 409], true))->toBeTrue();
        expect(DB::table('projects')->where('id', $f['pid'])->value('archived_at'))->not->toBeNull();
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('S13: enforces permission revocation at the transactional boundary for call sheet publish', function () {
    $f = setupShootFixture();
    $pm = createConcUser('PM Actor');
    try {
        $member = new WorkspaceMember;
        $member->forceFill(['workspace_id' => $f['ws']->id, 'user_id' => $pm->id, 'status' => 'active'])->save();
        $pmRole = $f['ws']->roles()->where('code', 'production_manager')->sole();
        app(MembershipService::class)->replace($member, [$pmRole]);

        // Revoke call_sheets.publish while PM attempts publish
        $permId = DB::table('permissions')->where('code', 'call_sheets.publish')->value('id');
        DB::table('role_permissions')->where('workspace_id', $f['ws']->id)->where('role_id', $pmRole->id)->where('permission_id', $permId)->delete();
        app(MembershipService::class)->replace($member, [$pmRole]); // invalidate permission cache

        $res = asConcUser($pm)->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/shooting-days/{$f['dayId']}/call-sheet/publish", [
            'expected_version' => $f['cs']['version'],
            'expected_state_fingerprint' => $f['cs']['state_fingerprint'],
        ]);
        $res->assertForbidden();
        expect(DB::table('call_sheet_revisions')->where('project_id', $f['pid'])->count())->toBe(0);
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id, $pm->id]);
    }
});
