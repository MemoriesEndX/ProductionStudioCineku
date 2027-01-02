<?php

use App\Models\User;
use App\Services\TimecodeService;
use App\Services\WorkspaceProvisioning;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleTemplateSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

function makePpUser(string $name = 'Post Sup'): User
{
    return User::factory()->create([
        'name' => $name,
        'email' => strtolower(Str::slug($name)).'-'.Str::random(6).'@example.invalid',
        'email_verified_at' => now(),
    ])->refresh();
}

function asPpUser(User $user)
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

it('converts rational frame rates and rejects drop-frame timecodes and unsafe reference URLs', function () {
    expect(TimecodeService::framesToSecondsExact(240, 24, 1))->toBe('10.000');
    expect(TimecodeService::framesToSecondsExact(1440, 24, 1))->toBe('60.000');
    expect(TimecodeService::parseTimecodeToFrames('00:01:00:00', 24, 1))->toBe(1440);
    expect(TimecodeService::framesToTimecode(1440, 24, 1))->toBe('00:01:00:00');
    expect(TimecodeService::framesToSecondsExact(250, 25, 1))->toBe('10.000');
    expect(TimecodeService::parseTimecodeToFrames('00:01:00:00', 25, 1))->toBe(1500);
    expect(TimecodeService::framesToSecondsExact(24000, 24000, 1001))->toBe('1001.000');
    expect(TimecodeService::isSafeReferenceUrl('https://review.example.invalid/v1'))->toBeTrue();
    expect(TimecodeService::isSafeReferenceUrl('javascript:alert(1)'))->toBeFalse();
    expect(TimecodeService::isSafeReferenceUrl('file:///etc/passwd'))->toBeFalse();

    expect(fn () => TimecodeService::parseTimecodeToFrames('00:01:00;00', 30000, 1001))->toThrow(InvalidArgumentException::class);
});

it('manages handoff, immutable versions, review blocking change requests, QC gating, and exact progress reference fixtures', function () {
    $owner = makePpUser('Post Producer');
    $ws = app(WorkspaceProvisioning::class)->create($owner, ['name' => 'Post Studio', 'slug' => 'pp-'.strtolower(Str::random(6))]);
    $pid = asPpUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects", [
        'title' => 'Edit Film',
        'project_code' => 'EDT',
        'project_type' => 'feature_film',
    ])->assertCreated()->json('data.id');

    $stages = collect(asPpUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/stages")->assertOk()->json('data'))->keyBy('code');
    expect($stages)->toHaveCount(17);

    // Handoff lifecycle (return requires reason)
    $ho = asPpUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/handoffs", ['title' => 'Day 1 Handoff'])->assertCreated()->json('data');
    expect($ho['snapshot_json']['media_verified'])->toBeFalse();
    asPpUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/handoffs/{$ho['id']}/transition", ['status' => 'returned'])->assertStatus(422);
    asPpUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/handoffs/{$ho['id']}/transition", ['status' => 'accepted'])->assertOk();

    // Work item + V1 + Review Round + Timecoded comment + Blocking Change Request
    $item = asPpUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/work-items", [
        'stage_id' => $stages['ROUGH']['id'],
        'title' => 'Reel 1 Rough Cut',
    ])->assertCreated()->json('data');
    $v1 = asPpUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/work-items/{$item['id']}/versions", [
        'title' => 'Reel 1 V1',
        'fps_rate' => '24',
        'duration_frames' => 2400,
    ])->assertCreated()->json('data');
    expect($v1['label'])->toBe('V1');

    // Reject unsafe URL scheme
    asPpUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/work-items/{$item['id']}/versions", [
        'title' => 'Bad URL',
        'media_reference_url' => 'javascript:alert(1)',
    ])->assertStatus(422);

    $round = asPpUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/work-items/{$item['id']}/review-rounds", [
        'version_id' => $v1['id'],
        'title' => 'Director Notes V1',
        'reviewer_ids' => [$owner->id],
    ])->assertCreated()->json('data');

    // Timecoded comment sentinel excluded from audit logs
    $sentinel = 'SECRET-REVIEW-NOTE-9921';
    $cmt = asPpUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/review-rounds/{$round['id']}/comments", [
        'body' => "Trim intro {$sentinel}",
        'timecode' => '00:00:10:00',
        'category' => 'editorial',
    ])->assertCreated()->json('data');
    expect($cmt['frame_position'])->toBe(240);
    expect(DB::table('audit_logs')->where('workspace_id', $ws->id)->get()->toJson())->not->toContain($sentinel);

    // Blocking change request prevents approval of V1
    asPpUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/review-rounds/{$round['id']}/decisions", [
        'decision' => 'changes_requested',
        'reason' => 'Tighten pacing in scene 2',
    ])->assertOk();
    $itemFresh = asPpUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/work-items/{$item['id']}")->assertOk()->json('data');
    asPpUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/work-items/{$item['id']}/versions/{$v1['id']}/approve", [
        'expected_item_version' => $itemFresh['version'],
    ])->assertStatus(409);

    // Submit V2 (V1 remains intact) & approve V2
    $v2 = asPpUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/work-items/{$item['id']}/versions", ['title' => 'Reel 1 V2'])->assertCreated()->json('data');
    expect($v2['label'])->toBe('V2');
    $itemV2 = asPpUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/work-items/{$item['id']}")->assertOk()->json('data');
    asPpUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/work-items/{$item['id']}/versions/{$v2['id']}/approve", [
        'expected_item_version' => $itemV2['version'],
        'picture_lock' => true,
    ])->assertOk();

    // Deliverable QC gates delivery
    $deliv = asPpUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/deliverables", [
        'title' => 'DCP Master',
        'deliverable_type' => 'digital_cinema_master',
        'source_version_id' => $v2['id'],
    ])->assertCreated()->json('data');
    asPpUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/deliverables/{$deliv['id']}/deliver", ['recipient_label' => 'Cinema'])->assertStatus(409);

    // Fail one required check -> status becomes qc_failed
    $reqChecks = collect($deliv['checks'])->where('is_required', true);
    $first = $reqChecks->first();
    asPpUser($owner)->patchJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/deliverables/{$deliv['id']}/checks/{$first['id']}", [
        'status' => 'failed',
        'notes' => 'Frame drop detected',
    ])->assertOk()->assertJsonPath('data.status', 'qc_failed');

    // Pass all required checks -> ready_for_delivery -> deliver -> accept
    foreach ($reqChecks as $chk) {
        asPpUser($owner)->patchJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/deliverables/{$deliv['id']}/checks/{$chk['id']}", ['status' => 'passed'])->assertOk();
    }
    $delivery = asPpUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/deliverables/{$deliv['id']}/deliver", ['recipient_label' => 'Festival Desk'])->assertCreated()->json('data');
    asPpUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/deliverables/{$deliv['id']}/deliveries/{$delivery['id']}/accept")->assertOk();
});

it('calculates mandatory 40%/60% work item and 60%/40% deliverable progress fixtures', function () {
    $owner = makePpUser('Progress Owner');
    $ws = app(WorkspaceProvisioning::class)->create($owner, ['name' => 'Prog Post', 'slug' => 'ppg-'.strtolower(Str::random(6))]);
    $pid = asPpUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects", [
        'title' => 'Ref Progress Film',
        'project_code' => 'RPF',
        'project_type' => 'short_film',
    ])->assertCreated()->json('data.id');
    $stages = collect(asPpUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/stages")->assertOk()->json('data'))->keyBy('code');

    // 10 active items: 4 completed, 2 approved, 2 in review, 1 changes requested, 1 planned
    $statuses = ['completed', 'completed', 'completed', 'completed', 'approved', 'approved', 'submitted_for_review', 'submitted_for_review', 'changes_requested', 'planned'];
    foreach ($statuses as $idx => $st) {
        $wi = asPpUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/work-items", ['stage_id' => $stages['FINE']['id'], 'title' => "Item {$idx}"])->assertCreated()->json('data');
        if ($st !== 'planned') {
            asPpUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/work-items/{$wi['id']}/transition", ['status' => $st])->assertOk();
        }
    }

    // 5 deliverables: 2 accepted, 1 delivered, 1 ready_for_delivery, 1 qc_failed
    $dStatuses = ['accepted', 'accepted', 'delivered', 'ready_for_delivery', 'qc_failed'];
    foreach ($dStatuses as $idx => $dst) {
        $d = asPpUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/deliverables", ['title' => "Deliv {$idx}"])->assertCreated()->json('data');
        DB::table('deliverables')->where('id', $d['id'])->update(['status' => $dst]);
    }

    $prog = asPpUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/postproduction/overview")->assertOk()->json('data');
    expect((float) $prog['completion_percent'])->toBe(40.0);
    expect((float) $prog['approved_or_completed_percent'])->toBe(60.0);
    expect($prog['work_items_in_review'])->toBe(2);
    expect($prog['work_items_changes_requested'])->toBe(1);
    expect((float) $prog['delivery_percent'])->toBe(60.0);
    expect((float) $prog['acceptance_percent'])->toBe(40.0);
});
