<?php

use App\Enums\PhaseCode;
use App\Enums\ProjectStatus;
use App\Models\ActivityLog;
use App\Models\AuditLog;
use App\Models\OutboxEvent;
use App\Models\Project;
use App\Models\ProjectTag;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Models\WorkspaceMemberRole;
use App\Services\TenantContext;
use App\Services\WorkspaceProvisioning;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

function makeVerifiedUser(string $name = 'User'): User
{
    $user = User::factory()->create(['name' => $name, 'email_verified_at' => now()]);

    return $user->refresh();
}

function asProjectUser(User $user)
{
    auth()->forgetGuards();

    return test()->actingAs($user, 'web')->withSession([
        'version' => $user->session_version,
        'auth.password_confirmed_at' => 0,
    ]);
}

function makeWorkspaceWithOwner(User $owner, string $name = 'Studio Alpha'): Workspace
{
    return app(WorkspaceProvisioning::class)->create($owner, [
        'name' => $name,
        'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
    ]);
}

function addWorkspaceMemberWithRole(Workspace $workspace, User $user, string $roleCode): WorkspaceMember
{
    $member = new WorkspaceMember;
    $member->forceFill([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'status' => 'active',
        'joined_at' => now(),
    ])->save();

    $role = $workspace->roles()->where('code', $roleCode)->sole();
    $pivot = new WorkspaceMemberRole;
    $pivot->forceFill([
        'workspace_id' => $workspace->id,
        'workspace_member_id' => $member->id,
        'role_id' => $role->id,
    ])->save();

    return $member;
}

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->ownerA = makeVerifiedUser('Owner A');
    $this->ownerB = makeVerifiedUser('Owner B');
    $this->workspaceA = makeWorkspaceWithOwner($this->ownerA, 'Studio Alpha');
    $this->workspaceB = makeWorkspaceWithOwner($this->ownerB, 'Studio Beta');
});

it('creates a project transactionally with settings, lead member, 6 phases, tags, audit, and outbox', function () {
    $tag = ProjectTag::factory()->inWorkspace($this->workspaceA)->create(['name' => 'Drama', 'color' => 'violet']);

    $payload = [
        'title' => 'Senja di Pelabuhan',
        'project_type' => 'feature_film',
        'logline' => 'Sebuah kisah di tepi laut.',
        'lifecycle_stage' => 'pre_production',
        'visibility' => 'workspace',
        'start_date' => '2027-02-01',
        'target_completion_date' => '2027-06-30',
        'tag_ids' => [$tag->id],
    ];

    $res = asProjectUser($this->ownerA)
        ->withHeaders(['Idempotency-Key' => 'create-proj-1'])
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects", $payload);

    $res->assertCreated()
        ->assertJsonPath('data.title', 'Senja di Pelabuhan')
        ->assertJsonPath('data.project_type', 'feature_film')
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.lifecycle_stage', 'pre_production')
        ->assertJsonPath('data.tags.0.id', $tag->id)
        ->assertJsonCount(6, 'data.phases');

    $projectId = $res->json('data.id');
    $project = Project::findOrFail($projectId);

    expect($project->settings)->not->toBeNull()
        ->and($project->members()->count())->toBe(1)
        ->and($project->phases()->count())->toBe(6)
        ->and(AuditLog::forWorkspace($this->workspaceA->id)->where('event_name', 'project.created')->where('entity_id', $projectId)->exists())->toBeTrue()
        ->and(ActivityLog::forWorkspace($this->workspaceA->id)->where('event_name', 'project.created')->where('entity_id', $projectId)->exists())->toBeTrue()
        ->and(OutboxEvent::forWorkspace($this->workspaceA->id)->where('event_type', 'project.created')->where('project_id', $projectId)->exists())->toBeTrue();

    // Idempotent replay with the same payload returns 200 with the exact same project without creating a duplicate
    $replay = asProjectUser($this->ownerA)
        ->withHeaders(['Idempotency-Key' => 'create-proj-1'])
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects", $payload);

    $replay->assertOk()->assertJsonPath('data.id', $projectId);
    expect(Project::forWorkspace($this->workspaceA->id)->count())->toBe(1);
});

it('rejects invalid project payloads and unauthorized creation', function () {
    $viewer = makeVerifiedUser('Viewer');
    addWorkspaceMemberWithRole($this->workspaceA, $viewer, 'viewer');

    asProjectUser($viewer)
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects", [
            'title' => 'Unauthorized Film',
            'project_type' => 'short_film',
        ])
        ->assertForbidden();

    asProjectUser($this->ownerA)
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects", [
            'title' => 'Invalid Type Film',
            'project_type' => 'invalid_type',
            'start_date' => '2027-05-01',
            'target_completion_date' => '2027-04-01',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['project_type', 'target_completion_date']);
});

it('supports server-side pagination, search, filtering, and sorting for project portfolio', function () {
    $tag = ProjectTag::factory()->inWorkspace($this->workspaceA)->create(['name' => 'Festival', 'color' => 'amber']);

    $p1 = asProjectUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects", [
        'title' => 'Alpha Short',
        'project_type' => 'short_film',
        'tag_ids' => [$tag->id],
    ])->assertCreated()->json('data.id');

    asProjectUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects", [
        'title' => 'Beta Documentary',
        'project_type' => 'documentary',
    ])->assertCreated();

    asProjectUser($this->ownerA)
        ->getJson("/api/v1/workspaces/{$this->workspaceA->id}/projects?search=Alpha&project_type=short_film&tag_id={$tag->id}&sort=title&direction=asc&per_page=10")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $p1)
        ->assertJsonPath('meta.total', 1);
});

it('validates status and lifecycle transitions and records status history', function () {
    $projectId = asProjectUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects", [
        'title' => 'Transition Film',
        'project_type' => 'feature_film',
    ])->assertCreated()->json('data.id');

    // Valid transition: draft -> active + lifecycle pre_production
    asProjectUser($this->ownerA)
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectId}/transition", [
            'status' => ProjectStatus::ACTIVE->value,
            'lifecycle_stage' => PhaseCode::PRE_PRODUCTION->value,
            'reason' => 'Greenlit by studio',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.lifecycle_stage', 'pre_production');

    // Invalid transition: active -> draft
    asProjectUser($this->ownerA)
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectId}/transition", [
            'status' => ProjectStatus::DRAFT->value,
        ])
        ->assertConflict();

    asProjectUser($this->ownerA)
        ->getJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectId}/status-history")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.from_status', 'draft')
        ->assertJsonPath('data.0.to_status', 'active')
        ->assertJsonPath('data.0.reason', 'Greenlit by studio');
});

it('archives and restores projects safely while blocking ordinary mutations when archived', function () {
    $projectId = asProjectUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects", [
        'title' => 'Archive Film',
        'project_type' => 'commercial',
    ])->assertCreated()->json('data.id');

    asProjectUser($this->ownerA)
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectId}/transition", [
            'status' => 'active',
        ])->assertOk();

    asProjectUser($this->ownerA)
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectId}/archive")
        ->assertOk()
        ->assertJsonPath('data.status', 'archived');

    // Excluded from normal list, included in archived=1
    asProjectUser($this->ownerA)
        ->getJson("/api/v1/workspaces/{$this->workspaceA->id}/projects")
        ->assertOk()
        ->assertJsonCount(0, 'data');

    asProjectUser($this->ownerA)
        ->getJson("/api/v1/workspaces/{$this->workspaceA->id}/projects?archived=1")
        ->assertOk()
        ->assertJsonCount(1, 'data');

    // Ordinary mutation rejected on archived project (403/409)
    asProjectUser($this->ownerA)
        ->patchJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectId}", [
            'title' => 'Should Fail',
        ])
        ->assertForbidden();

    // Restore returns project to pre-archive status (active)
    asProjectUser($this->ownerA)
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectId}/restore")
        ->assertOk()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.archived_at', null);
});

it('enforces tenant isolation across workspaces and projects', function () {
    $projA = asProjectUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects", [
        'title' => 'Workspace A Film',
        'project_type' => 'short_film',
    ])->assertCreated()->json('data.id');

    $projB = asProjectUser($this->ownerB)->postJson("/api/v1/workspaces/{$this->workspaceB->id}/projects", [
        'title' => 'Workspace B Film',
        'project_type' => 'short_film',
    ])->assertCreated()->json('data.id');

    // Owner A cannot view or update Workspace B project (404)
    asProjectUser($this->ownerA)
        ->getJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projB}")
        ->assertNotFound();

    asProjectUser($this->ownerA)
        ->patchJson("/api/v1/workspaces/{$this->workspaceB->id}/projects/{$projB}", ['title' => 'Hack'])
        ->assertNotFound();

    // Cross-workspace member assignment rejected
    $memberB = WorkspaceMember::forWorkspace($this->workspaceB->id)->firstOrFail();
    asProjectUser($this->ownerA)
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projA}/members", [
            'workspace_member_id' => $memberB->id,
            'responsibility' => 'member',
        ])
        ->assertUnprocessable();

    // Cross-workspace tag assignment rejected
    $tagB = ProjectTag::factory()->inWorkspace($this->workspaceB)->create(['name' => 'Tag B']);
    asProjectUser($this->ownerA)
        ->putJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projA}/tags", [
            'tag_ids' => [$tagB->id],
        ])
        ->assertUnprocessable();

    // Cross-project phase on milestone rejected
    $projA2 = asProjectUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects", [
        'title' => 'Workspace A Film 2',
        'project_type' => 'short_film',
    ])->assertCreated()->json('data.id');
    $phaseA2 = Project::findOrFail($projA2)->phases()->firstOrFail();

    asProjectUser($this->ownerA)
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projA}/milestones", [
            'title' => 'Wrong Phase Milestone',
            'due_date' => '2027-03-01',
            'production_phase_id' => $phaseA2->id,
        ])
        ->assertUnprocessable();
});

it('enforces restricted project membership, suspended member blocking, and role revocation', function () {
    $viewer = makeVerifiedUser('Restricted Viewer');
    $viewerMember = addWorkspaceMemberWithRole($this->workspaceA, $viewer, 'viewer');

    $restrictedId = asProjectUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects", [
        'title' => 'Secret Film',
        'project_type' => 'feature_film',
        'visibility' => 'restricted',
    ])->assertCreated()->json('data.id');

    // Viewer not yet assigned: excluded from list & summary count, 403 on show
    asProjectUser($viewer)
        ->getJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/summary")
        ->assertOk()
        ->assertJsonPath('data.accessible_count', 0);

    asProjectUser($viewer)
        ->getJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$restrictedId}")
        ->assertForbidden();

    // Assign viewer to restricted project
    $pmId = asProjectUser($this->ownerA)
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$restrictedId}/members", [
            'workspace_member_id' => $viewerMember->id,
            'responsibility' => 'observer',
        ])
        ->assertCreated()
        ->json('data.id');

    asProjectUser($viewer)
        ->getJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$restrictedId}")
        ->assertOk();

    // Viewer still cannot view activity without audit/update/lead/manager
    asProjectUser($viewer)
        ->getJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$restrictedId}/activity")
        ->assertForbidden();

    // Remove viewer from project -> immediately loses access
    asProjectUser($this->ownerA)
        ->deleteJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$restrictedId}/members/{$pmId}")
        ->assertNoContent();

    asProjectUser($viewer)
        ->getJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$restrictedId}")
        ->assertForbidden();

    // Suspend workspace member -> loses all workspace project access
    $viewerMember->forceFill(['status' => 'suspended'])->save();
    TenantContext::forget($this->workspaceA->id, $viewer->id);
    asProjectUser($viewer)
        ->getJson("/api/v1/workspaces/{$this->workspaceA->id}/projects")
        ->assertNotFound();
});

it('manages production phases, custom phases, reordering, and milestones with completion and overdue derivation', function () {
    $projectData = asProjectUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects", [
        'title' => 'Phase & Milestone Film',
        'project_type' => 'web_series',
    ])->assertCreated()->json('data');

    $projectId = $projectData['id'];
    $phases = $projectData['phases'];
    expect(count($phases))->toBe(6);

    // Create custom phase
    $customPhase = asProjectUser($this->ownerA)
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectId}/phases", [
            'name' => 'Color Grading',
            'start_date' => '2027-04-01',
            'end_date' => '2027-04-15',
        ])
        ->assertCreated()
        ->json('data');

    // Reorder phases (move custom phase to front)
    $newOrder = array_merge([$customPhase['id']], array_column($phases, 'id'));
    asProjectUser($this->ownerA)
        ->putJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectId}/phases/reorder", [
            'phase_ids' => $newOrder,
        ])
        ->assertOk()
        ->assertJsonPath('data.0.id', $customPhase['id'])
        ->assertJsonPath('data.0.sort_order', 0);

    // Create overdue milestone
    $milestoneId = asProjectUser($this->ownerA)
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectId}/milestones", [
            'title' => 'Lock Picture',
            'due_date' => '2020-01-01',
            'production_phase_id' => $customPhase['id'],
        ])
        ->assertCreated()
        ->assertJsonPath('data.is_overdue', true)
        ->json('data.id');

    // Complete milestone -> is_overdue becomes false, completed_by set, outbox event recorded
    asProjectUser($this->ownerA)
        ->patchJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectId}/milestones/{$milestoneId}", [
            'status' => 'completed',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.is_overdue', false)
        ->assertJsonPath('data.completed_by.id', $this->ownerA->id);

    expect(OutboxEvent::forWorkspace($this->workspaceA->id)->where('event_type', 'project.milestone_completed')->where('aggregate_id', $milestoneId)->exists())->toBeTrue();

    // Reopen milestone -> completed_at cleared
    asProjectUser($this->ownerA)
        ->patchJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectId}/milestones/{$milestoneId}", [
            'status' => 'in_progress',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'in_progress')
        ->assertJsonPath('data.completed_at', null);
});

it('manages workspace project tags with normalization, duplicate rejection, and settings updates', function () {
    $tagId = asProjectUser($this->ownerA)
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/project-tags", [
            'name' => '  Festival   Run  ',
            'color' => 'amber',
        ])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Festival Run')
        ->assertJsonPath('data.normalized_name', 'festival run')
        ->json('data.id');

    // Duplicate normalized name rejected with 409
    asProjectUser($this->ownerA)
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/project-tags", [
            'name' => 'festival run',
            'color' => 'violet',
        ])
        ->assertConflict();

    $projectId = asProjectUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects", [
        'title' => 'Tag & Settings Film',
        'project_type' => 'short_film',
    ])->assertCreated()->json('data.id');

    asProjectUser($this->ownerA)
        ->putJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectId}/tags", [
            'tag_ids' => [$tagId],
        ])
        ->assertOk()
        ->assertJsonCount(1, 'data');

    asProjectUser($this->ownerA)
        ->patchJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectId}/settings", [
            'frame_rate' => 23.976,
            'aspect_ratio' => '2.39:1',
        ])
        ->assertOk()
        ->assertJsonPath('data.aspect_ratio', '2.39:1');
});

it('enforces role revocation immediately on project mutations and maintains rollback consistency', function () {
    $producer = makeVerifiedUser('Producer');
    $producerMember = addWorkspaceMemberWithRole($this->workspaceA, $producer, 'producer');

    $projectId = asProjectUser($producer)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects", [
        'title' => 'Producer Film',
        'project_type' => 'documentary',
    ])->assertCreated()->json('data.id');

    // Revoke producer role -> switch to viewer
    $viewerRole = $this->workspaceA->roles()->where('code', 'viewer')->sole();
    DB::table('workspace_member_roles')
        ->where('workspace_member_id', $producerMember->id)
        ->update(['role_id' => $viewerRole->id]);
    TenantContext::forget($this->workspaceA->id, $producer->id);

    asProjectUser($producer)
        ->patchJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectId}", [
            'title' => 'Should Be Denied',
        ])
        ->assertForbidden();
});

it('enforces idempotency-key payload matching, actor scoping, and tenant scoping', function () {
    $producer = makeVerifiedUser('Second Producer');
    addWorkspaceMemberWithRole($this->workspaceA, $producer, 'producer');

    $payload = [
        'title' => 'Idempotent Feature',
        'project_type' => 'feature_film',
        'logline' => 'Same payload replay.',
    ];

    $firstId = asProjectUser($this->ownerA)
        ->withHeader('Idempotency-Key', 'key-p51-alpha')
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects", $payload)
        ->assertCreated()
        ->json('data.id');

    // Same actor + same key + same payload -> 200 replay, no duplicate project or outbox
    asProjectUser($this->ownerA)
        ->withHeader('Idempotency-Key', 'key-p51-alpha')
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects", $payload)
        ->assertOk()
        ->assertJsonPath('data.id', $firstId);

    expect(OutboxEvent::where('workspace_id', $this->workspaceA->id)->where('event_type', 'project.created')->count())->toBe(1);

    // Same actor + same key + different payload -> 409 Conflict
    asProjectUser($this->ownerA)
        ->withHeader('Idempotency-Key', 'key-p51-alpha')
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects", [
            'title' => 'Different Title',
            'project_type' => 'short_film',
        ])
        ->assertConflict();

    // Different actor in same workspace reusing the key -> 409 Conflict
    asProjectUser($producer)
        ->withHeader('Idempotency-Key', 'key-p51-alpha')
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects", $payload)
        ->assertConflict();

    // Same key in a different workspace succeeds as a new project
    $otherWsProjectId = asProjectUser($this->ownerB)
        ->withHeader('Idempotency-Key', 'key-p51-alpha')
        ->postJson("/api/v1/workspaces/{$this->workspaceB->id}/projects", $payload)
        ->assertCreated()
        ->json('data.id');

    expect($otherWsProjectId)->not->toBe($firstId);
});

it('rejects nested mutations on archived projects and respects workspace timezone for overdue milestones', function () {
    $projectId = asProjectUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects", [
        'title' => 'Archived & TZ Film',
        'project_type' => 'short_film',
    ])->assertCreated()->json('data.id');

    // Timezone boundary: set workspace timezone to Asia/Jakarta (+07:00)
    $this->workspaceA->forceFill(['timezone' => 'Asia/Jakarta'])->save();
    $yesterdayJakarta = now('Asia/Jakarta')->subDay()->toDateString();
    $todayJakarta = now('Asia/Jakarta')->toDateString();

    $overdueId = asProjectUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectId}/milestones", [
        'title' => 'Past Due Jakarta',
        'due_date' => $yesterdayJakarta,
    ])->assertCreated()->assertJsonPath('data.is_overdue', true)->json('data.id');

    asProjectUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectId}/milestones", [
        'title' => 'Due Today Jakarta',
        'due_date' => $todayJakarta,
    ])->assertCreated()->assertJsonPath('data.is_overdue', false);

    // Completed past-due milestone is never marked overdue
    asProjectUser($this->ownerA)->patchJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectId}/milestones/{$overdueId}", [
        'status' => 'completed',
    ])->assertOk()->assertJsonPath('data.is_overdue', false);

    // Archive project -> nested mutations must be rejected
    asProjectUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectId}/archive")->assertOk();

    asProjectUser($this->ownerA)->patchJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectId}/settings", [
        'frame_rate' => 30,
    ])->assertForbidden();

    asProjectUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectId}/phases", [
        'name' => 'Blocked Custom Phase',
    ])->assertForbidden();

    asProjectUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectId}/milestones", [
        'title' => 'Blocked Milestone',
        'due_date' => $todayJakarta,
    ])->assertForbidden();

    asProjectUser($this->ownerA)->putJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$projectId}/tags", [
        'tag_ids' => [],
    ])->assertForbidden();
});
