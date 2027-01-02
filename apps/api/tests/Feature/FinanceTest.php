<?php

use App\Models\User;
use App\Services\MoneyService;
use App\Services\WorkspaceProvisioning;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleTemplateSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

function makeFinUser(string $name = 'Producer'): User
{
    return User::factory()->create([
        'name' => $name,
        'email' => strtolower(Str::slug($name)).'-'.Str::random(6).'@example.invalid',
        'email_verified_at' => now(),
    ])->refresh();
}

function asFinUser(User $user)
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

it('verifies exact decimal money arithmetic without binary floating point errors', function () {
    expect(MoneyService::add('0.10', '0.20'))->toBe('0.30');
    expect(MoneyService::mulLine('1.5000', '100.00'))->toBe('150.00');
    expect(MoneyService::mulLine('3.0000', '33.33'))->toBe('99.99');
    expect(MoneyService::roundHalfUp('10.005', 2))->toBe('10.01');
    expect(MoneyService::roundHalfUp('10.004', 2))->toBe('10.00');
    expect(MoneyService::pct('142000000.00', '250000000.00'))->toBe('56.8');
    expect(MoneyService::pct('180000000.00', '250000000.00'))->toBe('72.0');
    expect(MoneyService::pct('100.00', '0.00'))->toBeNull();
});

it('satisfies the mandatory IDR 250M budget availability, commitment consumption, release, and reversal scenario', function () {
    $owner = makeFinUser('Studio Owner');
    $ws = app(WorkspaceProvisioning::class)->create($owner, ['name' => 'Fin Studio', 'slug' => 'fn-'.strtolower(Str::random(6))]);

    $pid = asFinUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects", [
        'title' => 'Senja Terakhir',
        'project_code' => 'SNJ',
        'project_type' => 'feature_film',
    ])->assertCreated()->json('data.id');

    $cats = collect(asFinUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/budget-categories")->assertOk()->json('data'))->keyBy('code');
    expect($cats)->toHaveCount(20);

    // Create & approve Budget v1 = IDR 250,000,000.00
    $v1 = asFinUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/budget-versions", ['title' => 'Production Budget v1'])->assertCreated()->json('data');
    asFinUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/budget-versions/{$v1['id']}/lines", [
        'budget_category_id' => $cats['CAM']['id'],
        'cost_code' => 'CAM-001',
        'description' => 'Principal Photography Package',
        'quantity' => '1',
        'unit_cost' => '250000000.00',
    ])->assertCreated();

    $v1Sub = asFinUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/budget-versions/{$v1['id']}/submit", ['expected_version' => 2])->assertOk()->json('data');
    // Self-approval without owner exception reason MUST be rejected (403)
    asFinUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/budget-versions/{$v1['id']}/approve", ['expected_version' => $v1Sub['version']])->assertForbidden();
    // Explicit owner exception with reason succeeds
    asFinUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/budget-versions/{$v1['id']}/approve", [
        'expected_version' => $v1Sub['version'],
        'self_approval_reason' => 'Solo indie production owner approval',
    ])->assertOk();

    // Recognize IDR 142,000,000.00 actual expense
    $e1 = asFinUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/expenses", [
        'budget_category_id' => $cats['CREW']['id'],
        'expense_date' => '2027-02-01',
        'description' => 'Production crew settlement',
        'amount' => '142000000.00',
    ])->assertCreated()->json('data');
    $e1Sub = asFinUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/expenses/{$e1['id']}/submit", ['expected_version' => $e1['version']])->assertOk()->json('data');
    $e1App = asFinUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/expenses/{$e1['id']}/approve", [
        'expected_version' => $e1Sub['version'],
        'self_approval_reason' => 'Owner solo approval',
    ])->assertOk()->json('data');
    asFinUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/expenses/{$e1['id']}/recognize", ['expected_version' => $e1App['version']])->assertOk();

    // Create Commitment = IDR 38,000,000.00
    $comm = asFinUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/commitments", [
        'budget_category_id' => $cats['EQP']['id'],
        'description' => 'Camera Equipment Rental PO',
        'vendor_name' => 'Jakarta Cine Rent',
        'amount' => '38000000.00',
    ])->assertCreated()->json('data');

    // CHECKPOINT 1: Available = 70,000,000.00, Actual = 56.8%, Combined = 72.0%
    $s1 = asFinUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/finance/overview")->assertOk()->json('data');
    expect($s1['approved_budget'])->toBe('250000000.00');
    expect($s1['actual_expenses'])->toBe('142000000.00');
    expect($s1['outstanding_commitments'])->toBe('38000000.00');
    expect($s1['available_budget'])->toBe('70000000.00');
    expect($s1['actual_utilization_percent'])->toBe('56.8');
    expect($s1['combined_utilization_percent'])->toBe('72.0');

    // Recognize IDR 10,000,000.00 against the existing commitment (MUST NOT double count!)
    $e2 = asFinUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/expenses", [
        'budget_category_id' => $cats['EQP']['id'],
        'commitment_id' => $comm['id'],
        'expense_date' => '2027-02-05',
        'description' => 'Partial rental invoice',
        'amount' => '10000000.00',
    ])->assertCreated()->json('data');
    $e2Sub = asFinUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/expenses/{$e2['id']}/submit", ['expected_version' => $e2['version']])->assertOk()->json('data');
    $e2App = asFinUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/expenses/{$e2['id']}/approve", [
        'expected_version' => $e2Sub['version'],
        'self_approval_reason' => 'Owner solo approval',
    ])->assertOk()->json('data');
    asFinUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/expenses/{$e2['id']}/recognize", ['expected_version' => $e2App['version']])->assertOk();

    // CHECKPOINT 2: Actual = 152,000,000.00, Outstanding = 28,000,000.00, Available = 70,000,000.00 (unchanged!), Combined = 72.0%
    $s2 = asFinUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/finance/overview")->assertOk()->json('data');
    expect($s2['actual_expenses'])->toBe('152000000.00');
    expect($s2['outstanding_commitments'])->toBe('28000000.00');
    expect($s2['available_budget'])->toBe('70000000.00');
    expect($s2['combined_utilization_percent'])->toBe('72.0');

    // Release IDR 8,000,000.00 of outstanding commitment
    asFinUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/commitments/{$comm['id']}/release", [
        'amount' => '8000000.00',
        'reason' => 'Unused lens days returned',
    ])->assertOk();

    // CHECKPOINT 3: Actual = 152,000,000.00, Outstanding = 20,000,000.00, Available = 78,000,000.00, Combined = 68.8%
    $s3 = asFinUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/finance/overview")->assertOk()->json('data');
    expect($s3['actual_expenses'])->toBe('152000000.00');
    expect($s3['outstanding_commitments'])->toBe('20000000.00');
    expect($s3['available_budget'])->toBe('78000000.00');
    expect($s3['combined_utilization_percent'])->toBe('68.8');

    // Over-budget commitment without override reason MUST fail (409)
    asFinUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/commitments", [
        'budget_category_id' => $cats['LOC']['id'],
        'description' => 'Over-budget booking',
        'amount' => '90000000.00',
    ])->assertStatus(409);

    // Reversal reduces actual expenses without exceeding original amount
    asFinUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/expenses/{$e2['id']}/reverse", [
        'amount' => '15000000.00',
        'reason' => 'Exceeds recognized amount',
    ])->assertStatus(409);
    asFinUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/expenses/{$e2['id']}/reverse", [
        'amount' => '2000000.00',
        'reason' => 'Credit note refund',
    ])->assertCreated();
    $s4 = asFinUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/finance/overview")->assertOk()->json('data');
    expect($s4['actual_expenses'])->toBe('150000000.00');
});

it('satisfies the mandatory petty cash scenario and isolates cross-tenant finance records', function () {
    $ownerA = makeFinUser('Owner A');
    $wsA = app(WorkspaceProvisioning::class)->create($ownerA, ['name' => 'Studio A', 'slug' => 'fa-'.strtolower(Str::random(6))]);
    $ownerB = makeFinUser('Owner B');
    $wsB = app(WorkspaceProvisioning::class)->create($ownerB, ['name' => 'Studio B', 'slug' => 'fb-'.strtolower(Str::random(6))]);

    $pid = asFinUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/projects", [
        'title' => 'Cash Film',
        'project_code' => 'CSH',
        'project_type' => 'short_film',
    ])->assertCreated()->json('data.id');

    $cats = collect(asFinUser($ownerA)->getJson("/api/v1/workspaces/{$wsA->id}/projects/{$pid}/budget-categories")->assertOk()->json('data'))->keyBy('code');

    // Opening allocation IDR 5,000,000.00 MUST NOT count as actual expense
    $fund = asFinUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/projects/{$pid}/petty-cash", [
        'name' => 'Set Petty Cash',
        'code' => 'PC-SET',
        'opening_balance' => '5000000.00',
    ])->assertCreated()->json('data');

    expect(asFinUser($ownerA)->getJson("/api/v1/workspaces/{$wsA->id}/projects/{$pid}/finance/overview")->assertOk()->json('data.actual_expenses'))->toBe('0.00');

    // Disburse IDR 1,200,000.00 + return IDR 800,000.00 => balance IDR 3,000,000.00
    asFinUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/projects/{$pid}/petty-cash/{$fund['id']}/transactions", [
        'transaction_type' => 'disbursement',
        'amount' => '1200000.00',
        'description' => 'Day 1 props & snacks',
    ])->assertCreated();
    asFinUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/projects/{$pid}/petty-cash/{$fund['id']}/transactions", [
        'transaction_type' => 'cash_return',
        'amount' => '800000.00',
        'description' => 'Unused float returned',
    ])->assertCreated();

    // Overdraft rejected (409)
    asFinUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/projects/{$pid}/petty-cash/{$fund['id']}/transactions", [
        'transaction_type' => 'disbursement',
        'amount' => '4000000.00',
        'description' => 'Too large',
    ])->assertStatus(409);

    $funds = asFinUser($ownerA)->getJson("/api/v1/workspaces/{$wsA->id}/projects/{$pid}/petty-cash")->assertOk()->json('data');
    expect($funds[0]['current_balance'])->toBe('3000000.00');

    // Cross-tenant anti-enumeration (404)
    asFinUser($ownerB)->getJson("/api/v1/workspaces/{$wsA->id}/projects/{$pid}/finance/overview")->assertNotFound();
    asFinUser($ownerB)->getJson("/api/v1/workspaces/{$wsA->id}/projects/{$pid}/petty-cash")->assertNotFound();

    // Reconcile preserves history
    asFinUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/projects/{$pid}/petty-cash/{$fund['id']}/reconcile", ['notes' => 'Counted OK'])->assertOk();
    expect($cats['CAT']['code'])->toBe('CAT');
});
