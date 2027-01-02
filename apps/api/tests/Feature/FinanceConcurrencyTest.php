<?php

use App\Models\User;
use App\Services\WorkspaceProvisioning;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleTemplateSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Deterministic multi-process PostgreSQL concurrency harness.
 *
 * IMPORTANT: Intentionally does NOT use DatabaseTransactions so that fixtures are
 * committed and visible to independent PHP worker processes using separate PostgreSQL connections.
 * Every test deletes its isolated workspace and users in a finally block.
 */
function runConcurrentWorkers(array $specA, array $specB): array
{
    $barrierDir = sys_get_temp_dir().'/cineku-conc-'.Str::random(12);
    mkdir($barrierDir, 0700, true);
    $workerScript = __DIR__.'/../Support/concurrency-worker.php';

    $start = function (array $spec, string $id) use ($barrierDir, $workerScript) {
        $payload = json_encode([...$spec, 'barrier_dir' => $barrierDir, 'worker_id' => $id], JSON_THROW_ON_ERROR);
        $cmd = [PHP_BINARY, $workerScript, $payload];
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($proc)) {
            throw new RuntimeException("Failed to spawn worker {$id}");
        }
        fclose($pipes[0]);

        return ['proc' => $proc, 'pipes' => $pipes];
    };

    try {
        $w1 = $start($specA, 'A');
        $w2 = $start($specB, 'B');

        // Wait until BOTH workers have bootstrapped Laravel & connected to PostgreSQL
        $deadline = microtime(true) + 15.0;
        while (! (file_exists("{$barrierDir}/ready-A") && file_exists("{$barrierDir}/ready-B"))) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('Workers failed to reach barrier in time');
            }
            usleep(5000);
        }

        // Release both workers simultaneously
        file_put_contents("{$barrierDir}/go", '1');

        $results = [];
        foreach (['A' => $w1, 'B' => $w2] as $id => $w) {
            $stdout = stream_get_contents($w['pipes'][1]);
            $stderr = stream_get_contents($w['pipes'][2]);
            fclose($w['pipes'][1]);
            fclose($w['pipes'][2]);
            $exit = proc_close($w['proc']);
            if ($exit !== 0) {
                throw new RuntimeException("Worker {$id} exited {$exit}: {$stderr} {$stdout}");
            }
            $results[$id] = json_decode(trim($stdout), true, 512, JSON_THROW_ON_ERROR);
        }

        return $results;
    } finally {
        foreach (glob("{$barrierDir}/*") ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($barrierDir);
    }
}

function cleanupWorkspace(string $wsId, array $userIds): void
{
    $tables = [
        'outbox_events', 'activity_logs', 'audit_logs',
        'petty_cash_transactions', 'petty_cash_funds', 'financial_approval_histories',
        'expense_reversals', 'expense_line_items', 'expense_requests', 'cost_commitments',
        'budget_line_items', 'budget_versions', 'budget_categories', 'project_budgets',
        'daily_production_reports', 'production_issues', 'continuity_notes', 'takes',
        'shot_executions', 'call_sheet_revisions', 'call_sheets', 'shooting_call_assignments',
        'shooting_strip_shots', 'shooting_strips', 'shooting_days', 'shooting_units',
        'shot_task_links', 'scene_task_links', 'shot_status_histories', 'shots',
        'script_annotations', 'scene_breakdown_elements', 'breakdown_elements',
        'breakdown_categories', 'scene_characters', 'scenes', 'characters',
        'production_locations', 'screenplay_revisions', 'screenplays',
        'schedule_baseline_items', 'schedule_baselines', 'production_calendar_events',
        'working_calendar_exceptions', 'working_calendars', 'project_schedule_settings',
        'task_label_assignments', 'task_labels', 'task_comments', 'task_dependencies',
        'task_checklist_items', 'task_assignees', 'tasks', 'task_statuses', 'task_workflows',
        'project_tag_assignments', 'project_tags', 'project_milestones', 'production_phases',
        'project_status_histories', 'project_members', 'project_settings', 'projects',
        'workspace_member_roles', 'workspace_members', 'role_permissions', 'roles',
        'crew_positions', 'departments', 'workspace_settings',
    ];
    foreach ($tables as $t) {
        if ($t === 'workspace_members') {
            continue;
        }
        if (DB::getSchemaBuilder()->hasTable($t)) {
            DB::table($t)->where('workspace_id', $wsId)->delete();
        }
    }
    DB::transaction(function () use ($wsId) {
        DB::statement('SET CONSTRAINTS ALL DEFERRED');
        DB::table('workspace_members')->where('workspace_id', $wsId)->delete();
        DB::table('workspaces')->where('id', $wsId)->delete();
    });
    if ($userIds) {
        DB::table('user_profiles')->whereIn('user_id', $userIds)->delete();
        DB::table('users')->whereIn('id', $userIds)->delete();
    }
}

beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    $this->seed(RoleTemplateSeeder::class);
});

it('executes independent-connection concurrency for budget provisioning, overspending, commitments, recognition, reversal, petty cash, and shooting', function () {
    $owner = User::factory()->create([
        'name' => 'Conc Owner',
        'email' => 'conc-'.Str::random(8).'@example.invalid',
        'email_verified_at' => now(),
    ])->refresh();
    $ws = app(WorkspaceProvisioning::class)->create($owner, ['name' => 'Conc Studio', 'slug' => 'cs-'.strtolower(Str::random(8))]);
    $userIds = [$owner->id];

    try {
        // Create project via HTTP (committed)
        $pid = test()->actingAs($owner, 'web')->withSession(['version' => $owner->session_version, 'auth.password_confirmed_at' => 0])
            ->postJson("/api/v1/workspaces/{$ws->id}/projects", [
                'title' => 'Concurrency Film',
                'project_code' => 'CNC',
                'project_type' => 'feature_film',
            ])->assertCreated()->json('data.id');

        // 1. Concurrent initial budget provisioning (zero 500s, exactly 1 budget + 20 categories)
        $prov = runConcurrentWorkers(
            ['user_id' => $owner->id, 'method' => 'GET', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/finance/overview"],
            ['user_id' => $owner->id, 'method' => 'GET', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/budget-categories"],
        );
        expect([$prov['A']['status'], $prov['B']['status']])->toBe([200, 200]);
        expect(DB::table('project_budgets')->where('project_id', $pid)->count())->toBe(1);
        expect(DB::table('budget_categories')->where('project_id', $pid)->count())->toBe(20);

        $catId = DB::table('budget_categories')->where('project_id', $pid)->where('code', 'EQP')->value('id');

        // 2. Concurrent budget version creation -> distinct version numbers [1, 2]
        $vers = runConcurrentWorkers(
            ['user_id' => $owner->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/budget-versions", 'body' => ['title' => 'V-A']],
            ['user_id' => $owner->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/budget-versions", 'body' => ['title' => 'V-B']],
        );
        expect([$vers['A']['status'], $vers['B']['status']])->toBe([201, 201]);
        $verNums = DB::table('budget_versions')->where('project_id', $pid)->orderBy('version_number')->pluck('version_number')->all();
        expect($verNums)->toBe([1, 2]);

        // Set up approved baseline of IDR 100,000.00 for overspending fixtures
        $vA = $vers['A']['body']['data']['id'];
        test()->actingAs($owner, 'web')->withSession(['version' => $owner->session_version, 'auth.password_confirmed_at' => 0])
            ->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/budget-versions/{$vA}/lines", [
                'budget_category_id' => $catId,
                'cost_code' => 'EQP-001',
                'description' => 'Limited Allocation',
                'quantity' => '1',
                'unit_cost' => '100000.00',
            ])->assertCreated();
        $vASub = test()->actingAs($owner, 'web')->withSession(['version' => $owner->session_version, 'auth.password_confirmed_at' => 0])
            ->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/budget-versions/{$vA}/submit", ['expected_version' => 2])->assertOk()->json('data');
        test()->actingAs($owner, 'web')->withSession(['version' => $owner->session_version, 'auth.password_confirmed_at' => 0])
            ->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/budget-versions/{$vA}/approve", [
                'expected_version' => $vASub['version'],
                'self_approval_reason' => 'Fixture setup',
            ])->assertOk();

        // 3. MANDATORY OVERSPENDING FIXTURE: Two concurrent commitments of IDR 70,000.00 against IDR 100,000.00!
        $overspend = runConcurrentWorkers(
            ['user_id' => $owner->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/commitments", 'body' => ['budget_category_id' => $catId, 'description' => 'PO A', 'amount' => '70000.00']],
            ['user_id' => $owner->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/commitments", 'body' => ['budget_category_id' => $catId, 'description' => 'PO B', 'amount' => '70000.00']],
        );
        $statuses = [$overspend['A']['status'], $overspend['B']['status']];
        sort($statuses);
        expect($statuses)->toBe([201, 409]);
        expect(DB::table('cost_commitments')->where('project_id', $pid)->count())->toBe(1);
        expect((string) DB::table('cost_commitments')->where('project_id', $pid)->sum('original_amount'))->toBe('70000.00');

        // 4. Concurrent expense numbering (two drafts -> distinct EXP-0001 / EXP-0002)
        $exps = runConcurrentWorkers(
            ['user_id' => $owner->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/expenses", 'body' => ['budget_category_id' => $catId, 'expense_date' => '2027-03-01', 'description' => 'Exp A', 'amount' => '10000.00']],
            ['user_id' => $owner->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/expenses", 'body' => ['budget_category_id' => $catId, 'expense_date' => '2027-03-01', 'description' => 'Exp B', 'amount' => '10000.00']],
        );
        expect([$exps['A']['status'], $exps['B']['status']])->toBe([201, 201]);
        $expNums = DB::table('expense_requests')->where('project_id', $pid)->orderBy('expense_number')->pluck('expense_number')->all();
        expect($expNums)->toBe(['EXP-0001', 'EXP-0002']);

        // 5. Concurrent expense recognition (exactly one wins 200, other gets 409)
        $eA = $exps['A']['body']['data']['id'];
        $eASub = test()->actingAs($owner, 'web')->withSession(['version' => $owner->session_version, 'auth.password_confirmed_at' => 0])
            ->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/expenses/{$eA}/submit", ['expected_version' => 1])->assertOk()->json('data');
        $eAApp = test()->actingAs($owner, 'web')->withSession(['version' => $owner->session_version, 'auth.password_confirmed_at' => 0])
            ->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/expenses/{$eA}/approve", [
                'expected_version' => $eASub['version'],
                'self_approval_reason' => 'Fixture setup',
            ])->assertOk()->json('data');
        $rec = runConcurrentWorkers(
            ['user_id' => $owner->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/expenses/{$eA}/recognize", 'body' => ['expected_version' => $eAApp['version']]],
            ['user_id' => $owner->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/expenses/{$eA}/recognize", 'body' => ['expected_version' => $eAApp['version']]],
        );
        $recStatuses = [$rec['A']['status'], $rec['B']['status']];
        sort($recStatuses);
        expect($recStatuses)->toBe([200, 409]);

        // 6. Concurrent full reversal of recognized expense (exactly one wins 201, other gets 409)
        $rev = runConcurrentWorkers(
            ['user_id' => $owner->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/expenses/{$eA}/reverse", 'body' => ['amount' => '10000.00', 'reason' => 'Race A']],
            ['user_id' => $owner->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/expenses/{$eA}/reverse", 'body' => ['amount' => '10000.00', 'reason' => 'Race B']],
        );
        $revStatuses = [$rev['A']['status'], $rev['B']['status']];
        sort($revStatuses);
        expect($revStatuses)->toBe([201, 409]);
        expect(DB::table('expense_reversals')->where('expense_request_id', $eA)->count())->toBe(1);

        // 7. Concurrent petty cash disbursement against IDR 100,000.00 (two 70,000.00 -> 1 wins, balance 30,000.00!)
        $fund = test()->actingAs($owner, 'web')->withSession(['version' => $owner->session_version, 'auth.password_confirmed_at' => 0])
            ->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/petty-cash", [
                'name' => 'Race Fund',
                'code' => 'PC-R',
                'opening_balance' => '100000.00',
            ])->assertCreated()->json('data.id');
        $pc = runConcurrentWorkers(
            ['user_id' => $owner->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/petty-cash/{$fund}/transactions", 'body' => ['transaction_type' => 'disbursement', 'amount' => '70000.00', 'description' => 'Disb A']],
            ['user_id' => $owner->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/petty-cash/{$fund}/transactions", 'body' => ['transaction_type' => 'disbursement', 'amount' => '70000.00', 'description' => 'Disb B']],
        );
        $pcStatuses = [$pc['A']['status'], $pc['B']['status']];
        sort($pcStatuses);
        expect($pcStatuses)->toBe([201, 409]);
        expect((string) DB::table('petty_cash_funds')->where('id', $fund)->value('current_balance'))->toBe('30000.00');

        // 8. Concurrent Call Sheet publication (exactly one wins 201, other gets 409)
        $units = test()->actingAs($owner, 'web')->withSession(['version' => $owner->session_version, 'auth.password_confirmed_at' => 0])
            ->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-units")->assertOk()->json('data');
        $dayId = test()->actingAs($owner, 'web')->withSession(['version' => $owner->session_version, 'auth.password_confirmed_at' => 0])
            ->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days", [
                'shooting_unit_id' => $units[0]['id'],
                'shooting_date' => '2027-07-01',
            ])->assertCreated()->json('data.id');
        $cs = test()->actingAs($owner, 'web')->withSession(['version' => $owner->session_version, 'auth.password_confirmed_at' => 0])
            ->putJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$dayId}/call-sheet", ['title' => 'CS Race'])
            ->assertOk()->json('data');
        $pub = runConcurrentWorkers(
            ['user_id' => $owner->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$dayId}/call-sheet/publish", 'body' => ['expected_version' => $cs['version'], 'expected_state_fingerprint' => $cs['state_fingerprint']]],
            ['user_id' => $owner->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$dayId}/call-sheet/publish", 'body' => ['expected_version' => $cs['version'], 'expected_state_fingerprint' => $cs['state_fingerprint']]],
        );
        $pubStatuses = [$pub['A']['status'], $pub['B']['status']];
        sort($pubStatuses);
        expect($pubStatuses)->toBe([201, 409]);
        expect(DB::table('call_sheet_revisions')->where('project_id', $pid)->count())->toBe(1);

        // 9. Concurrent take creation & numbering (distinct T1, T2)
        $spId = test()->actingAs($owner, 'web')->withSession(['version' => $owner->session_version, 'auth.password_confirmed_at' => 0])
            ->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/screenplays", ['title' => 'Conc Script'])->assertCreated()->json('data.id');
        $scId = test()->actingAs($owner, 'web')->withSession(['version' => $owner->session_version, 'auth.password_confirmed_at' => 0])
            ->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/scenes", ['screenplay_id' => $spId, 'scene_number' => '1', 'heading' => 'INT. A - DAY'])->assertCreated()->json('data.id');
        $shotId = test()->actingAs($owner, 'web')->withSession(['version' => $owner->session_version, 'auth.password_confirmed_at' => 0])
            ->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/scenes/{$scId}/shots", ['shot_code' => '1A', 'description' => 'Master'])->assertCreated()->json('data.id');
        $exId = test()->actingAs($owner, 'web')->withSession(['version' => $owner->session_version, 'auth.password_confirmed_at' => 0])
            ->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/shooting-days/{$dayId}/executions", ['shot_id' => $shotId, 'status' => 'shooting'])->assertCreated()->json('data.id');

        $takes = runConcurrentWorkers(
            ['user_id' => $owner->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/shot-executions/{$exId}/takes", 'body' => ['result' => 'good', 'duration_seconds' => 10]],
            ['user_id' => $owner->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/shot-executions/{$exId}/takes", 'body' => ['result' => 'no_good', 'duration_seconds' => 12]],
        );
        expect([$takes['A']['status'], $takes['B']['status']])->toBe([201, 201]);
        $takeNums = DB::table('takes')->where('shot_execution_id', $exId)->orderBy('take_number')->pluck('take_number')->all();
        expect($takeNums)->toBe([1, 2]);

        // 10. Concurrent preferred-take selection (at most 1 is_preferred = true)
        $tA = $takes['A']['body']['data']['id'];
        $tB = $takes['B']['body']['data']['id'];
        $pref = runConcurrentWorkers(
            ['user_id' => $owner->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/shot-executions/{$exId}/takes/{$tA}/select"],
            ['user_id' => $owner->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/shot-executions/{$exId}/takes/{$tB}/select"],
        );
        expect([$pref['A']['status'], $pref['B']['status']])->toBe([200, 200]);
        expect(DB::table('takes')->where('shot_execution_id', $exId)->where('is_preferred', true)->count())->toBe(1);

        // 11. Expense approval vs commitment creation against remaining IDR 30,000.00 (both try 20,000.00 -> 1 wins, 1 gets 409)
        $eC = test()->actingAs($owner, 'web')->withSession(['version' => $owner->session_version, 'auth.password_confirmed_at' => 0])
            ->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/expenses", ['budget_category_id' => $catId, 'expense_date' => '2027-03-02', 'description' => 'Exp C', 'amount' => '20000.00'])->assertCreated()->json('data');
        $eCSub = test()->actingAs($owner, 'web')->withSession(['version' => $owner->session_version, 'auth.password_confirmed_at' => 0])
            ->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/expenses/{$eC['id']}/submit", ['expected_version' => 1])->assertOk()->json('data');
        $raceEC = runConcurrentWorkers(
            ['user_id' => $owner->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/expenses/{$eC['id']}/approve", 'body' => ['expected_version' => $eCSub['version'], 'self_approval_reason' => 'Race test']],
            ['user_id' => $owner->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/commitments", 'body' => ['budget_category_id' => $catId, 'description' => 'PO C', 'amount' => '20000.00']],
        );
        $ecStatuses = [$raceEC['A']['status'], $raceEC['B']['status']];
        sort($ecStatuses);
        expect($ecStatuses[1])->toBe(409);
        expect(in_array($ecStatuses[0], [200, 201], true))->toBeTrue();
    } finally {
        cleanupWorkspace($ws->id, $userIds);
    }
});
