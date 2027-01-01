<?php

use App\Models\User;
use App\Services\Scheduling\WorkingCalendarService;
use App\Services\WorkspaceProvisioning;
use Carbon\CarbonImmutable;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleTemplateSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

function makeSchedUser(string $name = 'Sched User'): User
{
    return User::factory()->create([
        'name' => $name,
        'email' => strtolower(Str::slug($name)).'-'.Str::random(6).'@example.invalid',
        'email_verified_at' => now(),
    ])->refresh();
}

function asSchedUser(User $user)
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

it('computes working day arithmetic across weekends, holidays, special working days, year and leap-year boundaries', function () {
    $svc = app(WorkingCalendarService::class);
    $monFri = [1, 2, 3, 4, 5];
    $exceptions = [
        '2027-01-06' => 'holiday',     // Wednesday holiday
        '2027-01-09' => 'working_day', // Saturday special shoot day
    ];

    // Start Fri 2027-01-01, 2 days -> skips Sat/Sun -> Mon 2027-01-04
    $ef = $svc->addWorkingDays(CarbonImmutable::parse('2027-01-01'), 2, $monFri, []);
    expect($ef->toDateString())->toBe('2027-01-04');

    // Leap year boundary: Mon 2028-02-28, 3 days -> 28, 29, Mar 1
    $leap = $svc->addWorkingDays(CarbonImmutable::parse('2028-02-28'), 3, $monFri, []);
    expect($leap->toDateString())->toBe('2028-03-01');

    // With Wed holiday and Sat special working day: Tue 2027-01-05, 5 days -> Tue(5), Thu(7), Fri(8), Sat(9), Mon(11)
    $exFinish = $svc->addWorkingDays(CarbonImmutable::parse('2027-01-05'), 5, $monFri, $exceptions);
    expect($exFinish->toDateString())->toBe('2027-01-11');

    // 7-day shooting schedule treats Sat/Sun as working days
    $sevenDay = $svc->addWorkingDays(CarbonImmutable::parse('2027-01-01'), 3, [1, 2, 3, 4, 5, 6, 7], []);
    expect($sevenDay->toDateString())->toBe('2027-01-03');
});

it('calculates deterministic hand-verified CPM diamond graph with float and unscheduled tasks', function () {
    $owner = makeSchedUser('Producer CPM');
    $ws = app(WorkspaceProvisioning::class)->create($owner, ['name' => 'CPM Studio', 'slug' => 'cpm-'.strtolower(Str::random(6))]);

    $projectRes = asSchedUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects", [
        'title' => 'Senja CPM',
        'project_code' => 'SCM',
        'project_type' => 'short_film',
    ])->assertCreated();
    $pid = $projectRes->json('data.id');

    $makeTask = function (string $title, ?string $start, ?string $due, ?int $duration = null) use ($owner, $ws, $pid) {
        $id = asSchedUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/tasks", [
            'title' => $title,
            'start_date' => $start,
            'due_date' => $due,
        ])->assertCreated()->json('data.id');

        if ($duration !== null) {
            asSchedUser($owner)->patchJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/tasks/{$id}", [
                'duration_days' => $duration,
            ])->assertOk();
        }

        return $id;
    };

    // Diamond graph (Mon-Fri):
    // A: Mon 2027-01-04..Tue 2027-01-05 (2d) [CRITICAL]
    // B: depends on A, 3d -> Wed 06..Fri 08 [CRITICAL]
    // C: depends on A, 1d -> Wed 06 (float = 2 working days: Thu 07, Fri 08) [NON-CRITICAL]
    // D: depends on B and C, 2d -> Mon 11..Tue 12 [CRITICAL]
    $a = $makeTask('Task A', '2027-01-04', '2027-01-05', 2);
    $b = $makeTask('Task B', '2027-01-04', '2027-01-06', 3); // intentionally stale dates to test preview/apply
    $c = $makeTask('Task C', '2027-01-04', '2027-01-04', 1);
    $d = $makeTask('Task D', '2027-01-04', '2027-01-05', 2);
    $unscheduled = $makeTask('Unscheduled Idea', null, null);

    asSchedUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/tasks/{$b}/dependencies", ['depends_on_task_id' => $a])->assertCreated();
    asSchedUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/tasks/{$c}/dependencies", ['depends_on_task_id' => $a])->assertCreated();
    asSchedUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/tasks/{$d}/dependencies", ['depends_on_task_id' => $b])->assertCreated();
    asSchedUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/tasks/{$d}/dependencies", ['depends_on_task_id' => $c])->assertCreated();

    $cpm = asSchedUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/schedule/critical-path")
        ->assertOk()
        ->json('data');

    expect($cpm['calculated_start'])->toBe('2027-01-04');
    expect($cpm['calculated_finish'])->toBe('2027-01-12');
    expect($cpm['unscheduled_task_ids'])->toContain($unscheduled);

    $items = collect($cpm['items'])->keyBy('task_id');
    expect($items[$a]['is_critical'])->toBeTrue();
    expect($items[$a]['total_float'])->toBe(0);
    expect($items[$b]['earliest_start'])->toBe('2027-01-06');
    expect($items[$b]['earliest_finish'])->toBe('2027-01-08');
    expect($items[$b]['is_critical'])->toBeTrue();
    expect($items[$c]['earliest_start'])->toBe('2027-01-06');
    expect($items[$c]['earliest_finish'])->toBe('2027-01-06');
    expect($items[$c]['latest_finish'])->toBe('2027-01-08');
    expect($items[$c]['total_float'])->toBe(2);
    expect($items[$c]['is_critical'])->toBeFalse();
    expect($items[$d]['earliest_start'])->toBe('2027-01-11');
    expect($items[$d]['earliest_finish'])->toBe('2027-01-12');
    expect($items[$d]['is_critical'])->toBeTrue();

    // Conflicts should detect FS violations before apply
    $conflicts = asSchedUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/schedule/conflicts")
        ->assertOk()
        ->json('data');
    expect($conflicts['count'])->toBeGreaterThanOrEqual(3);

    // Preview must NOT mutate persisted DB dates
    $preview = asSchedUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/schedule/preview")
        ->assertOk()
        ->json('data');
    expect($preview['change_count'])->toBe(3); // B, C, D shift
    expect(DB::table('tasks')->where('id', $d)->value('start_date'))->toBe('2027-01-04');

    // Stale expected_schedule_version must return 409 Conflict
    asSchedUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/schedule/apply", [
        'expected_schedule_version' => 99,
    ])->assertStatus(409);

    // Atomic apply increments schedule_version and persists new dates + audit + outbox
    $applied = asSchedUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/schedule/apply", [
        'expected_schedule_version' => $preview['schedule_version'],
    ])->assertOk()->json('data');
    expect($applied['schedule_version'])->toBe(2);
    expect($applied['updated_task_count'])->toBe(3);
    expect(DB::table('tasks')->where('id', $d)->value('due_date'))->toBe('2027-01-12');

    // Baseline snapshot + variance after shifting D by 2 working days
    $baselineId = asSchedUser($owner)->postJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/schedule/baselines", [
        'name' => 'Lock v1',
    ])->assertCreated()->json('data.id');

    asSchedUser($owner)->patchJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/tasks/{$d}", [
        'start_date' => '2027-01-13',
        'due_date' => '2027-01-14',
    ])->assertOk();

    $variance = asSchedUser($owner)->getJson("/api/v1/workspaces/{$ws->id}/projects/{$pid}/schedule/variance?baseline_id={$baselineId}")
        ->assertOk()
        ->json('data');
    expect($variance['summary']['delayed'])->toBe(1);
    $dRow = collect($variance['items'])->firstWhere('task_id', $d);
    expect($dRow['finish_variance_days'])->toBe(2);

    // Audit & outbox verification
    expect(DB::table('audit_logs')->where('workspace_id', $ws->id)->where('event_name', 'schedule.applied')->count())->toBe(1);
    expect(DB::table('outbox_events')->where('workspace_id', $ws->id)->where('event_type', 'schedule.applied')->count())->toBe(1);
});

it('enforces working calendar rules, calendar event bounds, archived project locks, and tenant isolation', function () {
    $ownerA = makeSchedUser('Owner A');
    $wsA = app(WorkspaceProvisioning::class)->create($ownerA, ['name' => 'Studio A', 'slug' => 'sa-'.strtolower(Str::random(6))]);
    $ownerB = makeSchedUser('Owner B');
    $wsB = app(WorkspaceProvisioning::class)->create($ownerB, ['name' => 'Studio B', 'slug' => 'sb-'.strtolower(Str::random(6))]);

    $projA = asSchedUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/projects", [
        'title' => 'Film A',
        'project_code' => 'FMA',
        'project_type' => 'feature_film',
    ])->assertCreated()->json('data.id');

    // Default calendar created automatically and cannot be archived
    $cals = asSchedUser($ownerA)->getJson("/api/v1/workspaces/{$wsA->id}/working-calendars")
        ->assertOk()
        ->json('data');
    expect($cals)->toHaveCount(1);
    asSchedUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/working-calendars/{$cals[0]['id']}/archive")
        ->assertStatus(422);

    // Calendar exception CRUD
    $exId = asSchedUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/working-calendars/{$cals[0]['id']}/exceptions", [
        'exception_date' => '2027-08-17',
        'exception_type' => 'holiday',
        'name' => 'Independence Day',
    ])->assertCreated()->json('data.id');
    asSchedUser($ownerA)->deleteJson("/api/v1/workspaces/{$wsA->id}/working-calendars/{$cals[0]['id']}/exceptions/{$exId}")
        ->assertOk();

    // Production calendar events + unified feed + 120-day limit
    $evId = asSchedUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/calendar-events", [
        'project_id' => $projA,
        'title' => 'Table Read',
        'category' => 'rehearsal',
        'starts_at' => '2027-02-10T02:00:00Z',
        'ends_at' => '2027-02-10T04:00:00Z',
    ])->assertCreated()->json('data.id');

    $feed = asSchedUser($ownerA)->getJson("/api/v1/workspaces/{$wsA->id}/calendar?start=2027-02-01&end=2027-02-28")
        ->assertOk()
        ->json('data');
    expect(collect($feed['events'])->pluck('id'))->toContain($evId);

    asSchedUser($ownerA)->getJson("/api/v1/workspaces/{$wsA->id}/calendar?start=2027-01-01&end=2027-12-31")
        ->assertStatus(422);

    // Cross-tenant isolation: Owner B cannot access WS A timeline or calendar event
    asSchedUser($ownerB)->getJson("/api/v1/workspaces/{$wsB->id}/projects/{$projA}/timeline")->assertStatus(404);
    asSchedUser($ownerB)->patchJson("/api/v1/workspaces/{$wsB->id}/calendar-events/{$evId}", ['title' => 'Hack'])->assertStatus(404);

    // Archived project blocks schedule apply & event creation
    asSchedUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/projects/{$projA}/archive")->assertOk();
    asSchedUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/projects/{$projA}/schedule/apply", [
        'expected_schedule_version' => 1,
    ])->assertStatus(409);
    asSchedUser($ownerA)->postJson("/api/v1/workspaces/{$wsA->id}/calendar-events", [
        'project_id' => $projA,
        'title' => 'Blocked Event',
        'starts_at' => '2027-02-11T02:00:00Z',
        'ends_at' => '2027-02-11T03:00:00Z',
    ])->assertStatus(409);
});
