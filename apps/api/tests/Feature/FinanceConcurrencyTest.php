<?php

require_once __DIR__.'/../Support/concurrency_helpers.php';

use App\Models\WorkspaceMember;
use App\Services\MembershipService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleTemplateSeeder;
use Illuminate\Support\Facades\DB;

/**
 * All 15 mandatory Phase 11 financial concurrency scenarios (F01–F15)
 * plus P01 (concurrent initial budget provisioning) and all 3 exact IDR 100,000.00
 * overspending reference variants (two 70,000.00 requests).
 */
beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    $this->seed(RoleTemplateSeeder::class);
});

function setupFinanceFixture(string $baselineAmount = '100000.00'): array
{
    $owner = createConcUser('Fin Owner');
    $ws = createConcWorkspace($owner, 'fnc');
    $pid = asConcUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects", [
        'title' => 'Finance Conc Film',
        'project_code' => 'FNC',
        'project_type' => 'feature_film',
    ])->assertCreated()->json('data.id');

    $cats = collect(asConcUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/budget-categories")->assertOk()->json('data'))->keyBy('code');
    $catId = $cats['EQP']['id'];

    $v1 = asConcUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/budget-versions", ['title' => 'Baseline v1'])->assertCreated()->json('data');
    asConcUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/budget-versions/{$v1['id']}/lines", [
        'budget_category_id' => $catId,
        'cost_code' => 'EQP-001',
        'description' => 'Primary allocation',
        'quantity' => '1',
        'unit_cost' => $baselineAmount,
    ])->assertCreated();
    $v1Sub = asConcUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/budget-versions/{$v1['id']}/submit", ['expected_version' => 2])->assertOk()->json('data');
    $v1App = asConcUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/budget-versions/{$v1['id']}/approve", [
        'expected_version' => $v1Sub['version'],
        'self_approval_reason' => 'Fixture setup',
    ])->assertOk()->json('data');

    return compact('owner', 'ws', 'pid', 'catId', 'cats', 'v1App');
}

it('P01: serializes concurrent initial budget provisioning with zero 500s', function () {
    $owner = createConcUser('Prov Owner');
    $ws = createConcWorkspace($owner, 'prv');
    try {
        $pid = asConcUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects", [
            'title' => 'Prov Film',
            'project_code' => 'PRV',
            'project_type' => 'short_film',
        ])->assertCreated()->json('data.id');

        $res = runConcurrentWorkers(
            ['user_id' => $owner->id, 'method' => 'GET', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/finance/overview"],
            ['user_id' => $owner->id, 'method' => 'GET', 'uri' => "/api/v1/workspaces/{$ws->id}/projects/{$pid}/budget-categories"],
        );
        expect([$res['A']['status'], $res['B']['status']])->toBe([200, 200]);
        expect(DB::table('project_budgets')->where('project_id', $pid)->count())->toBe(1);
        expect(DB::table('budget_categories')->where('project_id', $pid)->count())->toBe(20);
    } finally {
        cleanupConcWorkspace($ws->id, [$owner->id]);
    }
});

it('F01: allocates distinct version numbers under concurrent budget version creation', function () {
    $f = setupFinanceFixture();
    try {
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/budget-versions", 'body' => ['title' => 'V-A']],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/budget-versions", 'body' => ['title' => 'V-B']],
        );
        expect([$res['A']['status'], $res['B']['status']])->toBe([201, 201]);
        expect(DB::table('budget_versions')->where('project_id', $f['pid'])->orderBy('version_number')->pluck('version_number')->all())->toBe([1, 2, 3]);
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('F02: keeps at most one approved baseline under competing budget version approvals', function () {
    $f = setupFinanceFixture();
    try {
        $vA = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/budget-versions", ['title' => 'Competing A'])->assertCreated()->json('data');
        asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/budget-versions/{$vA['id']}/lines", ['budget_category_id' => $f['catId'], 'cost_code' => 'A-1', 'description' => 'A', 'quantity' => '1', 'unit_cost' => '120000.00'])->assertCreated();
        $vASub = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/budget-versions/{$vA['id']}/submit", ['expected_version' => 2])->assertOk()->json('data');

        $vB = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/budget-versions", ['title' => 'Competing B'])->assertCreated()->json('data');
        asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/budget-versions/{$vB['id']}/lines", ['budget_category_id' => $f['catId'], 'cost_code' => 'B-1', 'description' => 'B', 'quantity' => '1', 'unit_cost' => '130000.00'])->assertCreated();
        $vBSub = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/budget-versions/{$vB['id']}/submit", ['expected_version' => 2])->assertOk()->json('data');

        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/budget-versions/{$vA['id']}/approve", 'body' => ['expected_version' => $vASub['version'], 'self_approval_reason' => 'Approve A']],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/budget-versions/{$vB['id']}/approve", 'body' => ['expected_version' => $vBSub['version'], 'self_approval_reason' => 'Approve B']],
        );
        expect([$res['A']['status'], $res['B']['status']])->toBe([200, 200]);
        expect(DB::table('budget_versions')->where('project_id', $f['pid'])->where('status', 'approved')->count())->toBe(1);
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('F03: allocates distinct expense numbers under concurrency', function () {
    $f = setupFinanceFixture();
    try {
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses", 'body' => ['budget_category_id' => $f['catId'], 'expense_date' => '2027-03-01', 'description' => 'Exp A', 'amount' => '10000.00']],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses", 'body' => ['budget_category_id' => $f['catId'], 'expense_date' => '2027-03-01', 'description' => 'Exp B', 'amount' => '10000.00']],
        );
        expect([$res['A']['status'], $res['B']['status']])->toBe([201, 201]);
        expect(DB::table('expense_requests')->where('project_id', $f['pid'])->orderBy('expense_number')->pluck('expense_number')->all())->toBe(['EXP-0001', 'EXP-0002']);
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('F04: prevents overspending on two concurrent expense approvals (100k vs two 70k)', function () {
    $f = setupFinanceFixture('100000.00');
    try {
        $eA = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses", ['budget_category_id' => $f['catId'], 'expense_date' => '2027-03-01', 'description' => 'Exp A', 'amount' => '70000.00'])->assertCreated()->json('data');
        $eASub = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$eA['id']}/submit", ['expected_version' => 1])->assertOk()->json('data');
        $eB = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses", ['budget_category_id' => $f['catId'], 'expense_date' => '2027-03-01', 'description' => 'Exp B', 'amount' => '70000.00'])->assertCreated()->json('data');
        $eBSub = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$eB['id']}/submit", ['expected_version' => 1])->assertOk()->json('data');

        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$eA['id']}/approve", 'body' => ['expected_version' => $eASub['version'], 'self_approval_reason' => 'Race A']],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$eB['id']}/approve", 'body' => ['expected_version' => $eBSub['version'], 'self_approval_reason' => 'Race B']],
        );
        $st = [$res['A']['status'], $res['B']['status']];
        sort($st);
        expect($st)->toBe([200, 409]);
        $sum = asConcUser($f['owner'])->getJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/finance/overview")->assertOk()->json('data');
        expect($sum['additional_approved_reservations'])->toBe('70000.00');
        expect($sum['available_budget'])->toBe('30000.00');
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('F05: prevents overspending on two concurrent commitments (100k vs two 70k)', function () {
    $f = setupFinanceFixture('100000.00');
    try {
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/commitments", 'body' => ['budget_category_id' => $f['catId'], 'description' => 'PO A', 'amount' => '70000.00']],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/commitments", 'body' => ['budget_category_id' => $f['catId'], 'description' => 'PO B', 'amount' => '70000.00']],
        );
        $st = [$res['A']['status'], $res['B']['status']];
        sort($st);
        expect($st)->toBe([201, 409]);
        $sum = asConcUser($f['owner'])->getJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/finance/overview")->assertOk()->json('data');
        expect($sum['outstanding_commitments'])->toBe('70000.00');
        expect($sum['available_budget'])->toBe('30000.00');
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('F06: prevents overspending on expense approval versus commitment creation (100k vs two 70k)', function () {
    $f = setupFinanceFixture('100000.00');
    try {
        $eA = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses", ['budget_category_id' => $f['catId'], 'expense_date' => '2027-03-01', 'description' => 'Exp A', 'amount' => '70000.00'])->assertCreated()->json('data');
        $eASub = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$eA['id']}/submit", ['expected_version' => 1])->assertOk()->json('data');

        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$eA['id']}/approve", 'body' => ['expected_version' => $eASub['version'], 'self_approval_reason' => 'Race']],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/commitments", 'body' => ['budget_category_id' => $f['catId'], 'description' => 'PO A', 'amount' => '70000.00']],
        );
        $st = [$res['A']['status'], $res['B']['status']];
        sort($st);
        expect($st[1])->toBe(409);
        expect(in_array($st[0], [200, 201], true))->toBeTrue();
        $sum = asConcUser($f['owner'])->getJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/finance/overview")->assertOk()->json('data');
        expect($sum['available_budget'])->toBe('30000.00');
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('F07: allows exactly one recognition under concurrent expense recognition', function () {
    $f = setupFinanceFixture();
    try {
        $e = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses", ['budget_category_id' => $f['catId'], 'expense_date' => '2027-03-01', 'description' => 'E', 'amount' => '25000.00'])->assertCreated()->json('data');
        $eSub = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$e['id']}/submit", ['expected_version' => 1])->assertOk()->json('data');
        $eApp = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$e['id']}/approve", ['expected_version' => $eSub['version'], 'self_approval_reason' => 'OK'])->assertOk()->json('data');

        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$e['id']}/recognize", 'body' => ['expected_version' => $eApp['version']]],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$e['id']}/recognize", 'body' => ['expected_version' => $eApp['version']]],
        );
        $st = [$res['A']['status'], $res['B']['status']];
        sort($st);
        expect($st)->toBe([200, 409]);
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('F08: prevents overconsumption of a single commitment under concurrent recognition', function () {
    $f = setupFinanceFixture();
    try {
        $comm = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/commitments", ['budget_category_id' => $f['catId'], 'description' => 'Limited PO', 'amount' => '50000.00'])->assertCreated()->json('data');
        $eA = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses", ['budget_category_id' => $f['catId'], 'commitment_id' => $comm['id'], 'expense_date' => '2027-03-01', 'description' => 'Inv A', 'amount' => '35000.00'])->assertCreated()->json('data');
        $eASub = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$eA['id']}/submit", ['expected_version' => 1])->assertOk()->json('data');
        $eAApp = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$eA['id']}/approve", ['expected_version' => $eASub['version'], 'self_approval_reason' => 'OK'])->assertOk()->json('data');

        $eB = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses", ['budget_category_id' => $f['catId'], 'commitment_id' => $comm['id'], 'expense_date' => '2027-03-01', 'description' => 'Inv B', 'amount' => '35000.00'])->assertCreated()->json('data');
        $eBSub = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$eB['id']}/submit", ['expected_version' => 1])->assertOk()->json('data');
        $eBApp = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$eB['id']}/approve", ['expected_version' => $eBSub['version'], 'self_approval_reason' => 'OK'])->assertOk()->json('data');

        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$eA['id']}/recognize", 'body' => ['expected_version' => $eAApp['version']]],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$eB['id']}/recognize", 'body' => ['expected_version' => $eBApp['version']]],
        );
        $st = [$res['A']['status'], $res['B']['status']];
        sort($st);
        expect($st)->toBe([200, 409]);
        $row = DB::table('cost_commitments')->where('id', $comm['id'])->first();
        expect((string) $row->consumed_amount)->toBe('35000.00');
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('F09: prevents duplicate full reversals under concurrency', function () {
    $f = setupFinanceFixture();
    try {
        $e = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses", ['budget_category_id' => $f['catId'], 'expense_date' => '2027-03-01', 'description' => 'E', 'amount' => '15000.00'])->assertCreated()->json('data');
        $eSub = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$e['id']}/submit", ['expected_version' => 1])->assertOk()->json('data');
        $eApp = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$e['id']}/approve", ['expected_version' => $eSub['version'], 'self_approval_reason' => 'OK'])->assertOk()->json('data');
        asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$e['id']}/recognize", ['expected_version' => $eApp['version']])->assertOk();

        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$e['id']}/reverse", 'body' => ['amount' => '15000.00', 'reason' => 'Rev A']],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$e['id']}/reverse", 'body' => ['amount' => '15000.00', 'reason' => 'Rev B']],
        );
        $st = [$res['A']['status'], $res['B']['status']];
        sort($st);
        expect($st)->toBe([201, 409]);
        expect(DB::table('expense_reversals')->where('expense_request_id', $e['id'])->count())->toBe(1);
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('F10: prevents overdraft under concurrent petty cash disbursements', function () {
    $f = setupFinanceFixture();
    try {
        $fund = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/petty-cash", ['name' => 'PC', 'code' => 'PC-1', 'opening_balance' => '100000.00'])->assertCreated()->json('data.id');
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/petty-cash/{$fund}/transactions", 'body' => ['transaction_type' => 'disbursement', 'amount' => '70000.00', 'description' => 'D1']],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/petty-cash/{$fund}/transactions", 'body' => ['transaction_type' => 'disbursement', 'amount' => '70000.00', 'description' => 'D2']],
        );
        $st = [$res['A']['status'], $res['B']['status']];
        sort($st);
        expect($st)->toBe([201, 409]);
        expect((string) DB::table('petty_cash_funds')->where('id', $fund)->value('current_balance'))->toBe('30000.00');
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('F11: serializes petty cash reconciliation versus cash disbursement', function () {
    $f = setupFinanceFixture();
    try {
        $fund = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/petty-cash", ['name' => 'PC', 'code' => 'PC-R', 'opening_balance' => '100000.00'])->assertCreated()->json('data.id');
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/petty-cash/{$fund}/reconcile", 'body' => ['notes' => 'Counted']],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/petty-cash/{$fund}/transactions", 'body' => ['transaction_type' => 'disbursement', 'amount' => '20000.00', 'description' => 'Late coffee']],
        );
        expect($res['A']['status'])->toBe(200);
        expect($res['B']['status'])->toBe(201);
        expect((string) DB::table('petty_cash_funds')->where('id', $fund)->value('current_balance'))->toBe('80000.00');
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('F12: serializes budget amendment approval versus expense approval', function () {
    $f = setupFinanceFixture('100000.00');
    try {
        $amend = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/budget-versions/{$f['v1App']['id']}/amend", ['amendment_reason' => 'Add contingency'])->assertCreated()->json('data');
        asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/budget-versions/{$amend['id']}/lines", ['budget_category_id' => $f['catId'], 'cost_code' => 'CTG-1', 'description' => 'Extra', 'quantity' => '1', 'unit_cost' => '50000.00'])->assertCreated();
        $amSub = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/budget-versions/{$amend['id']}/submit", ['expected_version' => 2])->assertOk()->json('data');

        $exp = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses", ['budget_category_id' => $f['catId'], 'expense_date' => '2027-03-01', 'description' => 'Exp', 'amount' => '80000.00'])->assertCreated()->json('data');
        $expSub = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$exp['id']}/submit", ['expected_version' => 1])->assertOk()->json('data');

        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/budget-versions/{$amend['id']}/approve", 'body' => ['expected_version' => $amSub['version'], 'self_approval_reason' => 'Approve amend']],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$exp['id']}/approve", 'body' => ['expected_version' => $expSub['version'], 'self_approval_reason' => 'Approve exp']],
        );
        expect([$res['A']['status'], $res['B']['status']])->toBe([200, 200]);
        $sum = asConcUser($f['owner'])->getJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/finance/overview")->assertOk()->json('data');
        expect($sum['approved_budget'])->toBe('150000.00');
        expect($sum['available_budget'])->toBe('70000.00');
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('F13: prevents duplicate expense transition under concurrent submission', function () {
    $f = setupFinanceFixture();
    try {
        $e = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses", ['budget_category_id' => $f['catId'], 'expense_date' => '2027-03-01', 'description' => 'Idem E', 'amount' => '10000.00'])->assertCreated()->json('data');
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$e['id']}/submit", 'body' => ['expected_version' => 1]],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$e['id']}/submit", 'body' => ['expected_version' => 1]],
        );
        $st = [$res['A']['status'], $res['B']['status']];
        sort($st);
        expect($st)->toBe([200, 409]);
        expect(DB::table('financial_approval_histories')->where('entity_id', $e['id'])->where('action', 'submitted')->count())->toBe(1);
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('F14: serializes project archival versus financial mutation', function () {
    $f = setupFinanceFixture();
    try {
        $res = runConcurrentWorkers(
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/archive", 'body' => ['reason' => 'Wrapped']],
            ['user_id' => $f['owner']->id, 'method' => 'POST', 'uri' => "/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/commitments", 'body' => ['budget_category_id' => $f['catId'], 'description' => 'Late PO', 'amount' => '10000.00']],
        );
        expect($res['A']['status'])->toBe(200);
        expect(in_array($res['B']['status'], [201, 409], true))->toBeTrue();
        expect(DB::table('projects')->where('id', $f['pid'])->value('archived_at'))->not->toBeNull();
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id]);
    }
});

it('F15: enforces permission revocation at the transactional boundary for expense approval', function () {
    $f = setupFinanceFixture();
    $fin = createConcUser('Finance Actor');
    try {
        $member = new WorkspaceMember;
        $member->forceFill(['workspace_id' => $f['ws']->id, 'user_id' => $fin->id, 'status' => 'active'])->save();
        $finRole = $f['ws']->roles()->where('code', 'finance')->sole();
        app(MembershipService::class)->replace($member, [$finRole]);

        $e = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses", ['budget_category_id' => $f['catId'], 'expense_date' => '2027-03-01', 'description' => 'Revoke test', 'amount' => '10000.00'])->assertCreated()->json('data');
        $eSub = asConcUser($f['owner'])->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$e['id']}/submit", ['expected_version' => 1])->assertOk()->json('data');

        $permId = DB::table('permissions')->where('code', 'expenses.approve')->value('id');
        DB::table('role_permissions')->where('workspace_id', $f['ws']->id)->where('role_id', $finRole->id)->where('permission_id', $permId)->delete();
        app(MembershipService::class)->replace($member, [$finRole]);

        asConcUser($fin)->postJson("/api/v1/workspaces/{$f['ws']->id}/projects/{$f['pid']}/expenses/{$e['id']}/approve", ['expected_version' => $eSub['version']])->assertForbidden();
        expect(DB::table('expense_requests')->where('id', $e['id'])->value('status'))->toBe('submitted');
    } finally {
        cleanupConcWorkspace($f['ws']->id, [$f['owner']->id, $fin->id]);
    }
});
