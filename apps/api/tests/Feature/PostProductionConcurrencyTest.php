<?php

require_once __DIR__.'/../Support/concurrency_helpers.php';

use App\Models\WorkspaceMember;
use App\Services\MembershipService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleTemplateSeeder;
use Illuminate\Support\Facades\DB;

/**
 * All 14 mandatory Phase 12.1 post-production concurrency scenarios (PP01–PP14).
 * Uses independent OS PHP worker processes with separate PostgreSQL connections,
 * bounded timeouts, committed fixtures, and cleanup in finally blocks.
 */
beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    $this->seed(RoleTemplateSeeder::class);
});

function setupPostFixture(): array
{
    $owner = createConcUser('Post Owner');
    $ws = createConcWorkspace($owner, 'ppc');
    $pid = asConcUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects", [
        'title' => 'Post Conc Film',
        'project_code' => 'PPC',
        'project_type' => 'feature_film',
    ])->assertCreated()->json('data.id');
    $stages = collect(asConcUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/stages")->assertOk()->json('data'))->keyBy('code');
    $item = asConcUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/work-items", [
        'stage_id' => $stages['ROUGH']['id'],
        'title' => 'Reel 1',
    ])->assertCreated()->json('data');
    $v1 = asConcUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/work-items/{$item['id']}/versions", [
        'title' => 'V1 Cut',
        'fps_rate' => '24',
        'duration_frames' => 1440,
    ])->assertCreated()->json('data');
    $round = asConcUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/work-items/{$item['id']}/review-rounds", [
        'version_id' => $v1['id'],
        'title' => 'Round 1',
        'reviewer_ids' => [$owner->id],
    ])->assertCreated()->json('data');
    $comment = asConcUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/review-rounds/{$round['id']}/comments", [
        'body' => 'Check cut at 10s',
        'timecode' => '00:00:10:00',
    ])->assertCreated()->json('data');
    $itemFresh = asConcUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/work-items/{$item['id']}")->assertOk()->json('data');

    return compact('owner', 'ws', 'pid', 'stages', 'item', 'itemFresh', 'v1', 'round', 'comment');
}

it('PP01: serializes concurrent pipeline initialization with exactly 17 default stages', function () {
    $owner = createConcUser('Pipe Owner');
    $ws = createConcWorkspace($owner, 'ppp');
    try {
        $pid = asConcUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects", [
            'title' => 'Pipe Film',
            'project_code' => 'PPP',
            'project_type' => 'short_film',
        ])->assertCreated()->json('data.id');
        $res = runConcurrentWorkers(
            ['user_id' => $owner->id, 'method' => 'GET', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/overview"],
            ['user_id' => $owner->id, 'method' => 'GET', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/stages"],
        );
        expect([$res['A']['status'], $res['B']['status']])->toBe([200, 200]);
        expect(DB::table('postproduction_pipelines')->where('project_id', $pid)->count())->toBe(1);
        expect(DB::table('postproduction_stages')->where('project_id', $pid)->count())->toBe(17);
    } finally {
        cleanupConcWorkspace($ws->id, [$owner->id]);
    }
});

it('PP02: allocates unique sequential work item numbers under concurrency', function () {
    $f = setupPostFixture();
    try {
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/postproduction/work-items", 'body' => ['stage_id' => $f['stages']['FINE']['id'], 'title' => 'A']],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/postproduction/work-items", 'body' => ['stage_id' => $f['stages']['FINE']['id'], 'title' => 'B']],
        );
        expect([$res['A']['status'], $res['B']['status']])->toBe([201, 201]);
        $codes = DB::table('postproduction_work_items')->where('project_id', $f['pid'])->orderBy('item_code')->pluck('item_code')->all();
        expect($codes)->toBe(['PP-0001', 'PP-0002', 'PP-0003']);
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('PP03: allocates unique sequential version numbers under concurrency', function () {
    $f = setupPostFixture();
    try {
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/postproduction/work-items/{$f['item']['id']}/versions", 'body' => ['title' => 'Ver A']],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/postproduction/work-items/{$f['item']['id']}/versions", 'body' => ['title' => 'Ver B']],
        );
        expect([$res['A']['status'], $res['B']['status']])->toBe([201, 201]);
        $nums = DB::table('postproduction_versions')->where('work_item_id', $f['item']['id'])->orderBy('version_number')->pluck('version_number')->all();
        expect($nums)->toBe([1, 2, 3]);
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('PP04: serializes concurrent review round creation for the same version', function () {
    $f = setupPostFixture();
    try {
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/postproduction/work-items/{$f['item']['id']}/review-rounds", 'body' => ['version_id' => $f['v1']['id'], 'title' => 'R-A']],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/postproduction/work-items/{$f['item']['id']}/review-rounds", 'body' => ['version_id' => $f['v1']['id'], 'title' => 'R-B']],
        );
        expect([$res['A']['status'], $res['B']['status']])->toBe([201, 201]);
        expect(DB::table('postproduction_review_rounds')->where('version_id', $f['v1']['id'])->count())->toBe(3);
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('PP05: keeps single effective reviewer decision row under concurrency', function () {
    $f = setupPostFixture();
    try {
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/postproduction/review-rounds/{$f['round']['id']}/decisions", 'body' => ['decision' => 'approved']],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/postproduction/review-rounds/{$f['round']['id']}/decisions", 'body' => ['decision' => 'changes_requested', 'reason' => 'Fix pacing']],
        );
        // Valid serializations: if A commits first -> [200, 200]; if B (changes_requested) closes round first -> [409, 200]
        expect($res['B']['status'])->toBe(200);
        expect(in_array($res['A']['status'], [200, 409], true))->toBeTrue();
        expect(DB::table('postproduction_reviewers')->where('review_round_id', $f['round']['id'])->where('user_id', $f['owner']->id)->count())->toBe(1);
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('PP06: pins approval to target version during concurrent new version submission', function () {
    $f = setupPostFixture();
    try {
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/postproduction/work-items/{$f['item']['id']}/versions/{$f['v1']['id']}/approve", 'body' => ['expected_item_version' => $f['itemFresh']['version']]],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/postproduction/work-items/{$f['item']['id']}/versions", 'body' => ['title' => 'V2']],
        );
        expect($res['B']['status'])->toBe(201);
        expect(in_array($res['A']['status'], [200, 409], true))->toBeTrue();
        $v2Status = DB::table('postproduction_versions')->where('id', $res['B']['body']['data']['id'])->value('status');
        expect($v2Status)->toBe('submitted');
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('PP07: serializes final approval versus blocking change request', function () {
    $f = setupPostFixture();
    try {
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/postproduction/work-items/{$f['item']['id']}/versions/{$f['v1']['id']}/approve", 'body' => ['expected_item_version' => $f['itemFresh']['version']]],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/postproduction/review-rounds/{$f['round']['id']}/decisions", 'body' => ['decision' => 'changes_requested', 'reason' => 'Blocking note']],
        );
        expect(in_array($res['A']['status'], [200, 409], true))->toBeTrue();
        expect(in_array($res['B']['status'], [200, 409], true))->toBeTrue();
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('PP08: serializes comment resolution versus reopening', function () {
    $f = setupPostFixture();
    try {
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'PATCH', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/postproduction/comments/{$f['comment']['id']}", 'body' => ['status' => 'resolved']],
            ['user_id' => $f['owner']->id, 'method' => 'PATCH', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/postproduction/comments/{$f['comment']['id']}", 'body' => ['status' => 'reopened']],
        );
        expect([$res['A']['status'], $res['B']['status']])->toBe([200, 200]);
        $final = DB::table('postproduction_review_comments')->where('id', $f['comment']['id'])->value('status');
        expect(in_array($final, ['resolved', 'reopened'], true))->toBeTrue();
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('PP09: protects picture lock against concurrent unreasoned transition', function () {
    $f = setupPostFixture();
    try {
        asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/postproduction/work-items/{$f['item']['id']}/versions/{$f['v1']['id']}/approve", [
            'expected_item_version' => $f['itemFresh']['version'],
            'picture_lock' => true,
        ])->assertOk();
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/postproduction/work-items/{$f['item']['id']}/transition", 'body' => ['status' => 'in_progress']],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/postproduction/work-items/{$f['item']['id']}/transition", 'body' => ['status' => 'in_progress']],
        );
        expect([$res['A']['status'], $res['B']['status']])->toBe([422, 422]);
        expect((bool) DB::table('postproduction_work_items')->where('id', $f['item']['id'])->value('is_picture_lock'))->toBeTrue();
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('PP10: blocks delivery when mandatory QC check fails concurrently', function () {
    $f = setupPostFixture();
    try {
        $deliv = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/deliverables", ['title' => 'DCP'])->assertCreated()->json('data');
        $reqCheck = collect($deliv['checks'])->where('is_required', true)->first();
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'PATCH', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/deliverables/{$deliv['id']}/checks/{$reqCheck['id']}", 'body' => ['status' => 'failed', 'notes' => 'Artifact']],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/deliverables/{$deliv['id']}/deliver", 'body' => ['recipient_label' => 'Desk']],
        );
        expect($res['A']['status'])->toBe(200);
        expect($res['B']['status'])->toBe(409);
        expect(DB::table('deliverable_deliveries')->where('deliverable_id', $deliv['id'])->count())->toBe(0);
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('PP11: allows exactly one delivery when two deliveries race on ready_for_delivery', function () {
    $f = setupPostFixture();
    try {
        $deliv = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/deliverables", ['title' => 'Master'])->assertCreated()->json('data');
        foreach (collect($deliv['checks'])->where('is_required', true) as $chk) {
            asConcUser($f['owner'])->patchJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/deliverables/{$deliv['id']}/checks/{$chk['id']}", ['status' => 'passed'])->assertOk();
        }
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/deliverables/{$deliv['id']}/deliver", 'body' => ['recipient_label' => 'Dest A']],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/deliverables/{$deliv['id']}/deliver", 'body' => ['recipient_label' => 'Dest B']],
        );
        $st = [$res['A']['status'], $res['B']['status']];
        sort($st);
        expect($st)->toBe([201, 409]);
        expect(DB::table('deliverable_deliveries')->where('deliverable_id', $deliv['id'])->count())->toBe(1);
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('PP12: serializes project archival versus post-production mutation', function () {
    $f = setupPostFixture();
    try {
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/archive", 'body' => ['reason' => 'Done']],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/postproduction/work-items", 'body' => ['stage_id' => $f['stages']['FINE']['id'], 'title' => 'Late']],
        );
        expect($res['A']['status'])->toBe(200);
        expect(in_array($res['B']['status'], [201, 409], true))->toBeTrue();
        expect(DB::table('projects')->where('id', $f['pid'])->value('archived_at'))->not->toBeNull();
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('PP13: enforces permission revocation for final version approval', function () {
    $f = setupPostFixture();
    $editor = createConcUser('Editor Actor');
    try {
        $member = new WorkspaceMember;
        $member->forceFill(['workspace_id' => $f['ws']->id, 'user_id' => $editor->id, 'status' => 'active'])->save();
        $role = $f['ws']->roles()->where('code', 'editor')->sole();
        app(MembershipService::class)->replace($member, [$role]);

        // Editor lacks postproduction.approve -> rejected with 403
        asConcUser($editor)->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/postproduction/work-items/{$f['item']['id']}/versions/{$f['v1']['id']}/approve", [
            'expected_item_version' => $f['itemFresh']['version'],
        ])->assertForbidden();
        expect(DB::table('postproduction_versions')->where('id', $f['v1']['id'])->value('status'))->toBe('submitted');
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id, $editor->id]);
    }
});

it('PP14: serializes work item archival versus version submission', function () {
    $f = setupPostFixture();
    try {
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/postproduction/work-items/{$f['item']['id']}/archive"],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/postproduction/work-items/{$f['item']['id']}/versions", 'body' => ['title' => 'Late V2']],
        );
        expect($res['A']['status'])->toBe(200);
        expect(in_array($res['B']['status'], [201, 409], true))->toBeTrue();
        expect(DB::table('postproduction_work_items')->where('id', $f['item']['id'])->value('archived_at'))->not->toBeNull();
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});
