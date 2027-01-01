<?php

use App\Models\Task;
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

function makeTaskUser(string $name = 'Task User'): User
{
    return User::factory()->create([
        'name' => $name,
        'email' => strtolower(Str::slug($name)).'-'.Str::random(6).'@example.invalid',
        'email_verified_at' => now(),
    ])->refresh();
}

function asTaskUser(User $user)
{
    auth()->forgetGuards();

    return test()->actingAs($user, 'web')->withSession([
        'version' => $user->session_version,
        'auth.password_confirmed_at' => 0,
    ]);
}

function addTaskRoleMember(Workspace $workspace, User $user, string $roleCode): WorkspaceMember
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

beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    $this->seed(RoleTemplateSeeder::class);

    $this->ownerA = makeTaskUser('Task Owner A');
    $this->ownerB = makeTaskUser('Task Owner B');
    $prov = app(WorkspaceProvisioning::class);
    $this->workspaceA = $prov->create($this->ownerA, ['name' => 'Studio Task A', 'slug' => 'studio-task-a-'.Str::lower(Str::random(5))]);
    $this->workspaceB = $prov->create($this->ownerB, ['name' => 'Studio Task B', 'slug' => 'studio-task-b-'.Str::lower(Str::random(5))]);

    $this->projectA = asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects", [
        'title' => 'Film Task Alpha',
        'project_type' => 'feature_film',
    ])->assertCreated()->json('data.id');

    $this->projectA2 = asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects", [
        'title' => 'Film Task Beta',
        'project_type' => 'short_film',
    ])->assertCreated()->json('data.id');
});

it('provisions default workflow, creates tasks with atomic codes, supports idempotency, and moves with optimistic concurrency', function () {
    $board = asTaskUser($this->ownerA)
        ->getJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/task-board")
        ->assertOk()
        ->assertJsonCount(5, 'data.columns')
        ->json('data');

    $backlogId = $board['columns'][0]['id'];
    $inProgressId = $board['columns'][2]['id'];
    $doneId = $board['columns'][4]['id'];

    $payload = [
        'title' => 'Scout pelabuhan utara',
        'status_id' => $backlogId,
        'priority' => 'high',
    ];

    $task1 = asTaskUser($this->ownerA)
        ->withHeader('Idempotency-Key', 'task-idemp-1')
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks", $payload)
        ->assertCreated()
        ->assertJsonPath('data.task_code', 'CKU-001-T001')
        ->assertJsonPath('data.version', 1)
        ->json('data');

    // Replay with same payload -> 200 same task
    asTaskUser($this->ownerA)
        ->withHeader('Idempotency-Key', 'task-idemp-1')
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks", $payload)
        ->assertOk()
        ->assertJsonPath('data.id', $task1['id']);

    // Different payload with same key -> 409 Conflict
    asTaskUser($this->ownerA)
        ->withHeader('Idempotency-Key', 'task-idemp-1')
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks", [
            'title' => 'Different Task',
        ])
        ->assertConflict();

    // Move task to In Progress -> version increments to 2
    $moved = asTaskUser($this->ownerA)
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks/{$task1['id']}/move", [
            'target_status_id' => $inProgressId,
            'expected_version' => 1,
        ])
        ->assertOk()
        ->assertJsonPath('data.status_id', $inProgressId)
        ->assertJsonPath('data.version', 2)
        ->json('data');

    // Stale expected_version -> 409 Conflict
    asTaskUser($this->ownerA)
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks/{$task1['id']}/move", [
            'target_status_id' => $doneId,
            'expected_version' => 1,
        ])
        ->assertConflict();

    // Move to Done -> sets completed_at
    $done = asTaskUser($this->ownerA)
        ->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks/{$task1['id']}/move", [
            'target_status_id' => $doneId,
            'expected_version' => $moved['version'],
        ])
        ->assertOk()
        ->json('data');

    expect($done['completed_at'])->not->toBeNull();
});

it('enforces subtasks, checklists, circular dependency rejection, blocked move override, comments, and labels', function () {
    $board = asTaskUser($this->ownerA)
        ->getJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/task-board")
        ->assertOk()
        ->json('data');

    $todoId = $board['columns'][1]['id'];
    $activeId = $board['columns'][2]['id'];
    $doneId = $board['columns'][4]['id'];

    $taskA = asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks", [
        'title' => 'Lock Script',
        'status_id' => $todoId,
    ])->assertCreated()->json('data');

    $taskB = asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks", [
        'title' => 'Shot List',
        'status_id' => $todoId,
    ])->assertCreated()->json('data');

    // Subtask under Task A
    $subtask = asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks", [
        'title' => 'Dialogue pass',
        'parent_task_id' => $taskA['id'],
    ])->assertCreated()->json('data');

    // 2nd nesting level rejected
    asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks", [
        'title' => 'Too deep',
        'parent_task_id' => $subtask['id'],
    ])->assertUnprocessable();

    // Checklist item add & toggle
    $checkId = asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks/{$taskA['id']}/checklist", [
        'title' => 'Approve scenes 1-10',
    ])->assertCreated()->json('data.id');

    asTaskUser($this->ownerA)->patchJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks/{$taskA['id']}/checklist/{$checkId}", [
        'is_completed' => true,
    ])->assertOk()->assertJsonPath('data.is_completed', true);

    // Dependency: B depends on A
    asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks/{$taskB['id']}/dependencies", [
        'depends_on_task_id' => $taskA['id'],
    ])->assertCreated();

    // Circular dependency: A depends on B -> 409 Conflict
    asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks/{$taskA['id']}/dependencies", [
        'depends_on_task_id' => $taskB['id'],
    ])->assertConflict();

    // Moving blocked Task B to active without override_reason -> 409 Conflict
    asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks/{$taskB['id']}/move", [
        'target_status_id' => $activeId,
        'expected_version' => 1,
    ])->assertConflict();

    // With override_reason -> 200 OK
    asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks/{$taskB['id']}/move", [
        'target_status_id' => $activeId,
        'expected_version' => 1,
        'override_reason' => 'Draft shot list started early',
    ])->assertOk();

    // Complete Task A -> unblocks Task B
    asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks/{$taskA['id']}/move", [
        'target_status_id' => $doneId,
        'expected_version' => 1,
    ])->assertOk();

    // Comment & label
    $commentId = asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks/{$taskA['id']}/comments", [
        'body' => 'Locked v3 with director.',
    ])->assertCreated()->json('data.id');

    asTaskUser($this->ownerA)->patchJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks/{$taskA['id']}/comments/{$commentId}", [
        'body' => 'Locked v3 final.',
    ])->assertOk()->assertJsonPath('data.body', 'Locked v3 final.');

    $labelId = asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/task-labels", [
        'name' => 'Urgent Camera',
        'color' => 'rose',
    ])->assertCreated()->json('data.id');

    expect($labelId)->not->toBeNull();
});

it('enforces cross-project, cross-workspace isolation, workflow archival migration, and viewer authorization', function () {
    $taskA = asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks", [
        'title' => 'Private Task A1',
    ])->assertCreated()->json('data');

    // Cross-project access -> 404
    asTaskUser($this->ownerA)
        ->getJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA2}/tasks/{$taskA['id']}")
        ->assertNotFound();

    // Cross-workspace access -> 404
    asTaskUser($this->ownerB)
        ->getJson("/api/v1/workspaces/{$this->workspaceB->id}/projects/{$this->projectA}/tasks/{$taskA['id']}")
        ->assertNotFound();

    // Viewer lacks tasks.view -> 403
    $viewer = makeTaskUser('Viewer');
    addTaskRoleMember($this->workspaceA, $viewer, 'viewer');
    asTaskUser($viewer)
        ->getJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/task-board")
        ->assertForbidden();

    // Custom workflow status & archival migration
    $customStatusId = asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/task-workflow/statuses", [
        'name' => 'Color Review',
        'color' => 'violet',
        'category' => 'review',
    ])->assertOk()->json('data.id');

    $moved = asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks/{$taskA['id']}/move", [
        'target_status_id' => $customStatusId,
        'expected_version' => 1,
    ])->assertOk()->json('data');

    // Archiving populated status without replacement_status_id -> 422
    asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/task-workflow/statuses/{$customStatusId}/archive", [])
        ->assertUnprocessable();

    $wf = asTaskUser($this->ownerA)->getJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/task-workflow")->json('data');
    $fallbackId = collect($wf['statuses'])->firstWhere('code', 'todo')['id'];

    asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/task-workflow/statuses/{$customStatusId}/archive", [
        'replacement_status_id' => $fallbackId,
    ])->assertOk();

    expect(Task::find($moved['id'])->status_id)->toBe($fallbackId);
    expect(Task::find($moved['id'])->version)->toBe($moved['version'] + 1);
    expect(DB::table('task_status_histories')->where('task_id', $moved['id'])->where('from_status_id', $customStatusId)->where('to_status_id', $fallbackId)->exists())->toBeTrue();

    // Archive & restore task
    asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks/{$taskA['id']}/archive")->assertOk();
    asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks/{$taskA['id']}/restore")->assertOk();

    // Comment body never leaks into audit_logs or outbox_events
    asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks/{$taskA['id']}/comments", [
        'body' => 'Sensitive internal director remark XYZ-999',
    ])->assertCreated();
    expect(DB::table('audit_logs')->where('workspace_id', $this->workspaceA->id)->get()->toJson())->not->toContain('XYZ-999');
    expect(DB::table('outbox_events')->where('workspace_id', $this->workspaceA->id)->get()->toJson())->not->toContain('XYZ-999');

    // Archived project blocks task mutations (create, move, archive, restore)
    asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/archive")->assertOk();
    asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks", ['title' => 'Blocked Task'])->assertConflict();
    asTaskUser($this->ownerA)->postJson("/api/v1/workspaces/{$this->workspaceA->id}/projects/{$this->projectA}/tasks/{$taskA['id']}/archive")->assertConflict();
});
