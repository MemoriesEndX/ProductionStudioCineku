<?php

use App\Models\AuditLog;
use App\Models\CrewPosition;
use App\Models\Department;
use App\Models\OutboxEvent;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\WorkspaceProvisioning;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleTemplateSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

function makeCrewUser(string $name = 'Crew User'): User
{
    return User::factory()->create([
        'name' => $name,
        'email' => strtolower(Str::slug($name)).'-'.Str::random(6).'@example.invalid',
        'email_verified_at' => now(),
    ])->refresh();
}

function addCrewRoleMember(Workspace $workspace, User $user, string $roleCode): WorkspaceMember
{
    $role = $workspace->roles()->where('code', $roleCode)->sole();
    $member = new WorkspaceMember;
    $member->forceFill([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'status' => 'active',
        'joined_at' => now(),
    ])->save();

    DB::table('workspace_member_roles')->insert([
        'id' => Str::uuid7()->toString(),
        'workspace_id' => $workspace->id,
        'workspace_member_id' => $member->id,
        'role_id' => $role->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $member;
}

function asCrewUser(User $user)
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

    $this->ownerA = makeCrewUser('Owner A');
    $this->ownerB = makeCrewUser('Owner B');

    $prov = app(WorkspaceProvisioning::class);
    $this->workspaceA = $prov->create($this->ownerA, ['name' => 'Studio Crew A', 'slug' => 'studio-crew-a-'.Str::lower(Str::random(5))]);
    $this->workspaceB = $prov->create($this->ownerB, ['name' => 'Studio Crew B', 'slug' => 'studio-crew-b-'.Str::lower(Str::random(5))]);

    $this->projectA = asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects", [
        'title' => 'Film Crew Alpha',
        'project_type' => 'feature_film',
    ])->assertCreated()->json('data.id');
});

it('creates internal and external crew profiles with idempotency and duplicate member prevention', function () {
    $dept = Department::forWorkspace($this->workspaceA->id)->where('name', 'Camera')->sole();
    $pos = CrewPosition::forWorkspace($this->workspaceA->id)->where('department_id', $dept->id)->where('name', 'Director of Photography')->sole();
    $ownerMember = WorkspaceMember::forWorkspace($this->workspaceA->id)->where('user_id', $this->ownerA->id)->sole();

    $extPayload = [
        'classification' => 'external',
        'display_name' => 'Budi Sinematografer',
        'primary_department_id' => $dept->id,
        'primary_position_id' => $pos->id,
        'professional_email' => 'budi@example.invalid',
        'phone' => '+62811111111',
        'location' => 'Jakarta',
        'skills' => ['ARRI Alexa', 'Anamorphic'],
        'portfolio_url' => 'https://example.invalid/budi',
    ];

    $extId = asCrewUser($this->ownerA)
        ->withHeader('Idempotency-Key', 'crew-ext-1')
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/crew", $extPayload)
        ->assertCreated()
        ->assertJsonPath('data.classification', 'external')
        ->assertJsonPath('data.professional_email', 'budi@example.invalid')
        ->json('data.id');

    // Idempotent replay -> 200 same ID
    asCrewUser($this->ownerA)
        ->withHeader('Idempotency-Key', 'crew-ext-1')
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/crew", $extPayload)
        ->assertOk()
        ->assertJsonPath('data.id', $extId);

    // Different payload with same key -> 409 Conflict
    asCrewUser($this->ownerA)
        ->withHeader('Idempotency-Key', 'crew-ext-1')
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/crew", [
            'classification' => 'external',
            'display_name' => 'Nama Berbeda',
        ])
        ->assertConflict();

    // Reject unsafe URL scheme
    asCrewUser($this->ownerA)
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/crew", [
            'classification' => 'external',
            'display_name' => 'Bad URL Crew',
            'portfolio_url' => 'javascript:alert(1)',
        ])
        ->assertUnprocessable();

    // Internal crew link (fresh request without previous Idempotency-Key header)
    asCrewUser($this->ownerA)
        ->withHeader('Idempotency-Key', 'crew-int-1')
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/crew", [
            'classification' => 'internal',
            'workspace_member_id' => $ownerMember->id,
            'display_name' => 'Owner Crew Profile',
        ])
        ->assertCreated()
        ->assertJsonPath('data.classification', 'internal');

    // Duplicate active link to same workspace member -> 409 Conflict
    asCrewUser($this->ownerA)
        ->withHeader('Idempotency-Key', 'crew-int-dup')
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/crew", [
            'classification' => 'internal',
            'workspace_member_id' => $ownerMember->id,
            'display_name' => 'Duplicate Link',
        ])
        ->assertConflict();

    expect(OutboxEvent::forWorkspace($this->workspaceA->id)->where('event_type', 'crew.created')->count())->toBe(2);
    expect(AuditLog::forWorkspace($this->workspaceA->id)->where('event_name', 'crew.linked')->exists())->toBeTrue();
});

it('manages departments, positions, assignments, department leadership, availability conflicts, and overrides', function () {
    $customDeptId = asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/departments", [
        'name' => 'Stunt Unit',
        'color' => 'amber',
    ])->assertCreated()->json('data.id');

    $customPosId = asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/crew-positions", [
        'department_id' => $customDeptId,
        'name' => 'Stunt Coordinator',
    ])->assertCreated()->json('data.id');

    $crewId = asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/crew", [
        'classification' => 'external',
        'display_name' => 'Siti Stunt',
        'primary_department_id' => $customDeptId,
        'primary_position_id' => $customPosId,
    ])->assertCreated()->json('data.id');

    // Mark unavailable on 2027-03-01..2027-03-05
    asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/crew/{$crewId}/availability", [
        'start_date' => '2027-03-01',
        'end_date' => '2027-03-05',
        'status' => 'unavailable',
        'reason' => 'Booked elsewhere',
    ])->assertCreated();

    // Confirmed assignment during unavailable window without override -> 409 Conflict
    asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/crew", [
        'crew_profile_id' => $crewId,
        'department_id' => $customDeptId,
        'crew_position_id' => $customPosId,
        'status' => 'confirmed',
        'is_department_head' => true,
        'start_date' => '2027-03-02',
        'end_date' => '2027-03-04',
    ])->assertConflict();

    // With explicit override_reason -> 201 Created and audited
    $assignmentId = asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/crew", [
        'crew_profile_id' => $crewId,
        'department_id' => $customDeptId,
        'crew_position_id' => $customPosId,
        'status' => 'confirmed',
        'is_department_head' => true,
        'start_date' => '2027-03-02',
        'end_date' => '2027-03-04',
        'override_reason' => 'Crew shifted call time',
    ])->assertCreated()->assertJsonPath('data.is_department_head', true)->json('data.id');

    expect(AuditLog::forWorkspace($this->workspaceA->id)->where('event_name', 'availability.conflict_overridden')->exists())->toBeTrue();

    // Assigning second department head in same dept demotes the first transactionally
    $crew2Id = asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/crew", [
        'classification' => 'external',
        'display_name' => 'Raka Stunt Lead',
    ])->assertCreated()->json('data.id');

    asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/crew", [
        'crew_profile_id' => $crew2Id,
        'department_id' => $customDeptId,
        'crew_position_id' => $customPosId,
        'status' => 'proposed',
        'is_department_head' => true,
    ])->assertCreated()->assertJsonPath('data.is_department_head', true);

    expect(
        asCrewUser($this->ownerA)->getJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/crew/{$assignmentId}")
            ->assertOk()
            ->json('data.is_department_head')
    )->toBeFalse();
});

it('enforces privacy for contacts, compensation rates, contracts, and cross-workspace isolation', function () {
    $dept = Department::forWorkspace($this->workspaceA->id)->where('name', 'Camera')->sole();
    $pos = CrewPosition::forWorkspace($this->workspaceA->id)->where('department_id', $dept->id)->where('name', 'Camera Operator')->sole();

    $crewId = asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/crew", [
        'classification' => 'external',
        'display_name' => 'Andi Kamera',
        'professional_email' => 'andi-private@example.invalid',
        'phone' => '+62899999999',
        'primary_department_id' => $dept->id,
        'primary_position_id' => $pos->id,
    ])->assertCreated()->json('data.id');

    $assignmentId = asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/crew", [
        'crew_profile_id' => $crewId,
        'department_id' => $dept->id,
        'crew_position_id' => $pos->id,
        'status' => 'confirmed',
        'negotiated_rate' => 2500000.00,
        'rate_currency' => 'IDR',
        'rate_unit' => 'day',
    ])->assertCreated()->json('data.id');

    asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/crew/{$crewId}/rates", [
        'amount' => 2500000.00,
        'currency' => 'IDR',
        'rate_unit' => 'day',
        'effective_from' => '2027-01-01',
    ])->assertCreated();

    asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/crew/{$assignmentId}/contracts", [
        'reference_number' => 'CNT-001',
        'title' => 'Perjanjian Kerja Kamera',
        'agreed_amount' => 2500000.00,
        'currency' => 'IDR',
        'rate_unit' => 'day',
    ])->assertCreated();

    // Department head has crew.view ONLY -> must NOT see contacts, rates, or contracts
    $deptHead = makeCrewUser('Dept Head');
    addCrewRoleMember($this->workspaceA, $deptHead, 'department_head');

    $profileResp = asCrewUser($deptHead)
        ->getJson("/api/v1/workspaces/{$this->workspaceA->id}/crew/{$crewId}")
        ->assertOk()
        ->assertJsonPath('data.can_view_contacts', false)
        ->assertJsonMissingPath('data.professional_email')
        ->assertJsonMissingPath('data.phone');
    expect($profileResp->json('data'))->not->toHaveKey('professional_email');

    $rosterResp = asCrewUser($deptHead)
        ->getJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/crew/{$assignmentId}")
        ->assertOk()
        ->assertJsonPath('data.can_view_rates', false)
        ->assertJsonMissingPath('data.negotiated_rate');
    expect($rosterResp->json('data'))->not->toHaveKey('negotiated_rate');

    asCrewUser($deptHead)
        ->getJson("/api/v1/workspaces/{$this->workspaceA->id}/crew/{$crewId}/rates")
        ->assertForbidden();

    asCrewUser($deptHead)
        ->getJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/crew/{$assignmentId}/contracts")
        ->assertForbidden();

    // Viewer cannot access crew directory at all
    $viewer = makeCrewUser('Viewer');
    addCrewRoleMember($this->workspaceA, $viewer, 'viewer');
    asCrewUser($viewer)
        ->getJson("/api/v1/workspaces/{$this->workspaceA->id}/crew")
        ->assertForbidden();

    // Workspace B owner cannot access Workspace A crew (404 cross-tenant)
    asCrewUser($this->ownerB)
        ->getJson("/api/v1/workspaces/{$this->workspaceB->id}/crew/{$crewId}")
        ->assertNotFound();
    asCrewUser($this->ownerB)
        ->getJson("/api/v1/workspaces/{$this->workspaceB->id}/crew/{$crewId}/rates")
        ->assertNotFound();
});

it('archives and restores crew profiles and rejects mutations on archived projects', function () {
    $crewId = asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/crew", [
        'classification' => 'external',
        'display_name' => 'Dewi Arsip',
    ])->assertCreated()->json('data.id');

    asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/crew/{$crewId}/archive")
        ->assertOk();

    asCrewUser($this->ownerA)->patchJson("/api/v1/workspaces/{$this->workspaceA->id}/crew/{$crewId}", [
        'display_name' => 'Should Fail',
    ])->assertConflict();

    asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/crew/{$crewId}/restore")
        ->assertOk();

    $dept = Department::forWorkspace($this->workspaceA->id)->where('name', 'Sound')->sole();
    $pos = CrewPosition::forWorkspace($this->workspaceA->id)->where('department_id', $dept->id)->where('name', 'Sound Recordist')->sole();

    asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/archive")
        ->assertOk();

    asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/crew", [
        'crew_profile_id' => $crewId,
        'department_id' => $dept->id,
        'crew_position_id' => $pos->id,
    ])->assertConflict();
});

it('enforces cross-project isolation, invalid transitions, rate immutability, and sanitized audit/outbox payloads', function () {
    $projectA2 = asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects", [
        'title' => 'Film Crew Beta',
        'project_type' => 'short_film',
    ])->assertCreated()->json('data.id');

    $dept = Department::forWorkspace($this->workspaceA->id)->where('name', 'Lighting')->sole();
    $pos = CrewPosition::forWorkspace($this->workspaceA->id)->where('department_id', $dept->id)->where('name', 'Gaffer')->sole();

    $crewId = asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/crew", [
        'classification' => 'external',
        'display_name' => 'Tono Gaffer',
        'professional_email' => 'tono-secret@example.invalid',
        'phone' => '+62812345678',
    ])->assertCreated()->json('data.id');

    $assignmentId = asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/crew", [
        'crew_profile_id' => $crewId,
        'department_id' => $dept->id,
        'crew_position_id' => $pos->id,
        'status' => 'proposed',
        'negotiated_rate' => 1500000.00,
        'rate_currency' => 'IDR',
        'rate_unit' => 'day',
    ])->assertCreated()->json('data.id');

    // Cross-project assignment & contract isolation -> 404
    asCrewUser($this->ownerA)
        ->getJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectA2}/crew/{$assignmentId}")
        ->assertNotFound();

    asCrewUser($this->ownerA)
        ->getJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectA2}/crew/{$assignmentId}/contracts")
        ->assertNotFound();

    // Valid transition to completed, then invalid transition completed -> confirmed returns 409
    asCrewUser($this->ownerA)
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/crew/{$assignmentId}/transition", [
            'status' => 'confirmed',
        ])->assertOk();

    asCrewUser($this->ownerA)
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/crew/{$assignmentId}/transition", [
            'status' => 'completed',
        ])->assertOk();

    asCrewUser($this->ownerA)
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/crew/{$assignmentId}/transition", [
            'status' => 'confirmed',
        ])->assertConflict();

    // Adding a new reference rate does NOT alter the historical negotiated_rate on the assignment
    asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/crew/{$crewId}/rates", [
        'amount' => 3000000.00,
        'currency' => 'IDR',
        'rate_unit' => 'day',
        'effective_from' => '2027-06-01',
    ])->assertCreated();

    expect(
        asCrewUser($this->ownerA)
            ->getJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/crew/{$assignmentId}")
            ->assertOk()
            ->json('data.negotiated_rate')
    )->toBe('1500000.00');

    // Verify no private email/phone or raw monetary rate leaks into audit logs or outbox events
    $auditsJson = DB::table('audit_logs')->where('workspace_id', $this->workspaceA->id)->get()->toJson();
    expect($auditsJson)->not->toContain('tono-secret@example.invalid')
        ->and($auditsJson)->not->toContain('+62812345678')
        ->and($auditsJson)->not->toContain('3000000');

    $outboxJson = DB::table('outbox_events')->where('workspace_id', $this->workspaceA->id)->get()->toJson();
    expect($outboxJson)->not->toContain('tono-secret@example.invalid')
        ->and($outboxJson)->not->toContain('1500000');

    // Archive department & position -> assigning archived dept/pos fails with 422
    asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/departments/{$dept->id}/archive")->assertOk();
    asCrewUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectA2}/crew", [
        'crew_profile_id' => $crewId,
        'department_id' => $dept->id,
        'crew_position_id' => $pos->id,
    ])->assertUnprocessable();
});
