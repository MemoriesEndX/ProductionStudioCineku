<?php

use App\Models\ActivityLog;
use App\Models\AuditLog;
use App\Models\CrewPosition;
use App\Models\Department;
use App\Models\OutboxEvent;
use App\Models\Permission;
use App\Models\ProductionPhase;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\ProjectMilestone;
use App\Models\ProjectTag;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\UserProfile;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Models\WorkspaceMember;
use Database\Seeders\DemoWorkspaceSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

function rejectWrite(Closure $write, string $state = '23503'): void
{
    try {
        DB::transaction($write);
    } catch (QueryException $e) {
        expect($e->errorInfo[0])->toBe($state);

        return;
    }
    throw new RuntimeException('PostgreSQL accepted an invalid write');
}

beforeEach(function () {
    $this->a = Workspace::factory()->create()->refresh();
    $this->b = Workspace::factory()->create();
    $this->p = Project::factory()->inWorkspace($this->a)->active()->create();
    $this->q = Project::factory()->inWorkspace($this->b)->create();
});

it('generates UUIDv7, defaults and an active owner membership', function () {
    expect($this->a->id[14])->toBe('7')->and($this->a->locale)->toBe('id-ID')->and($this->a->timezone)->toBe('Asia/Jakarta')->and($this->a->default_currency)->toBe('IDR')->and($this->a->members->sole()->user->is($this->a->owner))->toBeTrue();
});
it('keeps bigint users and one profile per user', function () {
    $profile = UserProfile::factory()->create();
    expect($profile->user->profile->is($profile))->toBeTrue();
    rejectWrite(fn () => UserProfile::factory()->create(['user_id' => $profile->user_id]), '23505');
});
it('rejects duplicate members', function () {
    rejectWrite(fn () => WorkspaceMember::factory()->inWorkspace($this->a)->create(['user_id' => $this->a->owner_id]), '23505');
});
it('requires active membership during ownership transfer', function () {
    DB::statement('SET CONSTRAINTS active_owner IMMEDIATE');
    rejectWrite(fn () => $this->a->newQuery()->whereKey($this->a)->update(['owner_id' => $this->b->owner_id]));
    $member = WorkspaceMember::factory()->inWorkspace($this->a)->suspended()->create();
    rejectWrite(fn () => Workspace::whereKey($this->a)->update(['owner_id' => $member->user_id]));
    $member->forceFill(['status' => 'active'])->save();
    $this->a->owner()->associate($member->user)->save();
    expect($this->a->refresh()->owner_id)->toBe($member->user_id);
    rejectWrite(fn () => $member->delete());
});
it('hashes and hides invitation tokens', function () {
    $i = WorkspaceInvitation::factory()->inWorkspace($this->a)->make();
    $token = Str::random(48);
    $i->token = $token;
    $i->save();
    expect($i->refresh()->token_hash)->toBe(hash('sha256', $token))->and($i->toArray())->not->toHaveKeys(['token', 'token_hash']);
    rejectWrite(fn () => DB::table('workspace_invitations')->where('id', $i->id)->update(['token_hash' => 'plaintext']), '23514');
});
it('links workspace roles and global permissions', function () {
    $r = Role::factory()->inWorkspace($this->a)->create();
    $p = Permission::factory()->create();
    $r->grants()->save((new RolePermission)->forceFill(['workspace_id' => $this->a->id, 'permission_id' => $p->id]));
    expect($r->permissions->sole()->is($p))->toBeTrue();
});
it('reads explicitly by workspace and retains decimal precision', function () {
    $this->p->update(['estimated_budget' => '987654321012345678.91']);
    expect(Project::forWorkspace($this->a->id)->sole()->estimated_budget)->toBe('987654321012345678.91')->and(Project::forWorkspace($this->b->id)->find($this->p->id))->toBeNull();
});
it('reserves project keys within each workspace', function ($column) {
    $value = $this->p->$column;
    rejectWrite(fn () => Project::factory()->inWorkspace($this->a)->create([$column => $value]), '23505');
    expect(Project::factory()->inWorkspace($this->b)->create([$column => $value])->exists)->toBeTrue();
})->with(['slug', 'project_code']);
it('checks projects in PostgreSQL', function (array $attrs) {
    rejectWrite(fn () => DB::table('projects')->where('id', $this->p->id)->update($attrs), '23514');
})->with([[['estimated_budget' => '-0.01']], [['start_date' => '2027-02-01', 'target_completion_date' => '2027-01-01']], [['status' => 'invalid']]]);
it('links members phases milestones tags and positions', function () {
    $a = $this->a;
    $attrs = ['project_id' => $this->p->id];
    $m = ProjectMember::factory()->inWorkspace($a)->create($attrs);
    $phase = ProductionPhase::factory()->inWorkspace($a)->create($attrs);
    $milestone = ProjectMilestone::factory()->inWorkspace($a)->create($attrs + ['production_phase_id' => $phase->id]);
    $c = CrewPosition::factory()->inWorkspace($a)->create();
    $tag = ProjectTag::factory()->inWorkspace($a)->create();
    DB::table('project_tag_assignments')->insert($attrs + ['id' => Str::uuid7(), 'workspace_id' => $a->id, 'project_tag_id' => $tag->id]);
    expect($milestone->phase->project->is($this->p))->toBeTrue()->and($m->member->workspace_id)->toBe($a->id)->and($c->department->workspace_id)->toBe($a->id)->and($this->p->tags->sole()->is($tag))->toBeTrue();
});
it('rejects inconsistent references at the database', function ($case) {
    $a = $this->a;
    $b = $this->b;
    $p = $this->p;
    $q = $this->q;
    $row = ['id' => Str::uuid7(), 'workspace_id' => $a->id];
    [$table,$attrs] = match ($case) {
        'role' => ['workspace_member_roles', ['workspace_member_id' => $a->members->first()->id, 'role_id' => Role::factory()->inWorkspace($b)->create()->id]],
        'member' => ['project_members', ['project_id' => $p->id, 'workspace_member_id' => $b->members->first()->id]],
        'project' => ['project_members', ['project_id' => $q->id, 'workspace_member_id' => $a->members->first()->id]],
        'phase' => ['production_phases', ['project_id' => $q->id]],
        'milestone' => ['project_milestones', ['project_id' => $q->id, 'title' => 'x', 'due_date' => now()]],
        'wrong phase' => ['project_milestones', ['project_id' => $p->id, 'title' => 'x', 'due_date' => now(), 'production_phase_id' => ProductionPhase::factory()->inWorkspace($a)->create()->id]],
        'position' => ['crew_positions', ['name' => 'Test', 'department_id' => Department::factory()->inWorkspace($b)->create()->id]],
        'tag' => ['project_tag_assignments', ['project_id' => $p->id, 'project_tag_id' => ProjectTag::factory()->inWorkspace($b)->create()->id]],
        'outbox' => ['outbox_events', ['project_id' => $q->id, 'aggregate_id' => $q->id, 'event_type' => 'test', 'payload' => '{}', 'event_id' => Str::uuid7()]],
    };
    rejectWrite(fn () => DB::table($table)->insert($row + $attrs));
})->with(['role', 'member', 'project', 'phase', 'milestone', 'wrong phase', 'position', 'tag', 'outbox']);
it('retains soft deleted records', function () {
    foreach ([$this->p, $this->a] as $model) {
        $model->delete();
        expect($model->fresh()->trashed())->toBeTrue()->and($model->newQuery()->find($model->id))->toBeNull();
    }
});
it('filters log values and rejects unsafe raw JSON', function ($class) {
    $log = new $class;
    $log->forceFill(['workspace_id' => $this->a->id, 'entity_type' => 'project', 'entity_id' => $this->p->id, 'action' => 'updated', 'correlation_id' => Str::uuid7(), 'request_id' => Str::uuid7(), 'previous_values' => ['password' => 'x'], 'new_values' => ['token' => 'x', 'status' => 'active'], 'metadata' => ['nested' => ['key' => 'x']]])->save();
    expect($log->refresh()->previous_values)->toBe([])->and($log->new_values)->toBe(['status' => 'active'])->and($log->metadata)->toBe([]);
    rejectWrite(fn () => DB::table($log->getTable())->where('id', $log->id)->update(['metadata' => '{"secret":"x"}']), '23514');
})->with(['audit' => [AuditLog::class], 'activity' => [ActivityLog::class]]);
it('enforces unique outbox events', function () {
    $event = OutboxEvent::factory()->inWorkspace($this->a)->create();
    rejectWrite(fn () => OutboxEvent::factory()->inWorkspace($this->a)->create(['event_id' => $event->event_id]), '23505');
});
it('seeds repeatably without changing reference identifiers', function () {
    $this->seed(DemoWorkspaceSeeder::class);
    $ids = fn () => collect(['permissions', 'roles', 'role_permissions', 'departments', 'crew_positions', 'production_phases', 'projects', 'workspaces'])->mapWithKeys(fn ($t) => [$t => DB::table($t)->orderBy('id')->pluck('id')->all()])->all();
    $first = $ids();
    $this->seed(DemoWorkspaceSeeder::class);
    expect($ids())->toEqual($first)->and($this->a->roles()->count())->toBe(11)->and($this->a->departments()->count())->toBe(12)->and($this->p->phases()->count())->toBe(6)->and(Workspace::whereSlug('cineku-creative-studio')->sole()->projects()->count())->toBe(3);
});

it('assigns a scoped role and excludes global templates', function () {
    $member = $this->a->members->sole();
    $role = Role::factory()->inWorkspace($this->a)->create();
    $attrs = ['workspace_id' => $this->a->id, 'workspace_member_id' => $member->id];
    DB::table('workspace_member_roles')->insert($attrs + ['id' => Str::uuid7(), 'role_id' => $role->id]);
    expect($member->roles->sole()->is($role))->toBeTrue();
    $template = Role::factory()->create(['workspace_id' => null, 'is_template' => true]);
    rejectWrite(fn () => DB::table('workspace_member_roles')->insert($attrs + ['id' => Str::uuid7(), 'role_id' => $template->id]));
});

it('validates workspace settings, project settings and history', function () {
    $a = $this->a;
    $p = $this->p;
    DB::table('workspace_settings')->insert(['id' => Str::uuid7(), 'workspace_id' => $a->id]);
    rejectWrite(fn () => DB::table('workspace_settings')->insert(['id' => Str::uuid7(), 'workspace_id' => $a->id]), '23505');
    $keys = ['workspace_id' => $a->id, 'project_id' => $p->id];
    DB::table('project_settings')->insert($keys + ['id' => Str::uuid7()]);
    DB::table('project_status_histories')->insert($keys + ['id' => Str::uuid7(), 'changed_by' => $a->owner_id, 'to_status' => 'active']);
    expect($a->settings->week_start)->toBe(1)->and($p->settings->frame_rate)->toBe('24.000')->and($p->histories->sole()->actor->is($a->owner))->toBeTrue();
});

it('rolls an outbox insert back with the aggregate change', function () {
    $title = $this->p->title;
    DB::beginTransaction();
    $this->p->update(['title' => 'Revisi']);
    $event = OutboxEvent::factory()->inWorkspace($this->a)->create(['project_id' => $this->p->id]);
    DB::rollBack();
    expect($this->p->refresh()->title)->toBe($title)->and($event->fresh())->toBeNull();
});
