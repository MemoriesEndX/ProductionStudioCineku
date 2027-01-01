<?php

use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Notifications\StudioInvitation;
use App\Services\MembershipService;
use App\Services\TenantContext;
use App\Services\WorkspaceProvisioning;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleTemplateSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

function loginStudio(User $user): void
{
    auth()->forgetGuards();
    test()->actingAs($user, 'web')->withSession(['version' => $user->session_version, 'auth.password_confirmed_at' => 0]);
}
function joinStudio(Workspace $w, User $user, string $code = 'viewer')
{
    $member = $w->members()->make();
    $member->forceFill(['user_id' => $user->id])->save();
    app(MembershipService::class)->replace($member, [$w->roles()->whereCode($code)->sole()]);

    return $member;
}
function sentToken(): string
{
    $n = Notification::sent(new AnonymousNotifiable, StudioInvitation::class)->last();

    return Str::after($n->toMail(null)->actionUrl, '#token=');
}
beforeEach(function () {
    Notification::fake();
    if (! DB::table('roles')->where('is_template', true)->exists()) {
        $this->seed(PermissionSeeder::class);
        $this->seed(RoleTemplateSeeder::class);
    }
    $this->password = 'Studio test passphrase 34';
    $this->owner = User::factory()->create(['email_verified_at' => now(), 'password' => $this->password])->refresh();
    $this->other = User::factory()->create(['email_verified_at' => now()])->refresh();
    loginStudio($this->owner);
    $this->w = app(WorkspaceProvisioning::class)->create($this->owner, ['name' => 'A', 'slug' => Str::uuid()->toString()]);
    $this->url = '/api/v1/workspaces/'.$this->w->id;
    $this->viewer = $this->w->roles()->whereCode('viewer')->sole();
    $this->invite = ['email' => $this->other->email, 'role_id' => $this->viewer->id];
});
it('provisions settings, reference data and a single owner', function () {
    $id = $this->postJson('/api/v1/workspaces', ['name' => 'Film', 'slug' => 'film-'.Str::uuid(), 'owner_id' => $this->other->id])->assertCreated()->assertJsonPath('data.owner', true)->json('data.id');
    $w = Workspace::findOrFail($id);
    expect($w->members->sole()->roles->sole()->code)->toBe('owner')->and($w->roles->count())->toBe(11)->and($w->departments->count())->toBe(12)->and($w->settings->allow_invitations)->toBeTrue();
    $this->getJson('/api/v1/workspaces')->assertJsonCount(2, 'data');
    $this->postJson($this->url.'/switch')->assertJsonPath('data.id', $this->w->id)->assertSessionHas('workspace', $this->w->id);
    $this->patchJson($this->url, ['week_start' => 7, 'name' => 'Film A', 'owner_id' => $this->other->id])->assertOk()->assertJsonPath('data.settings.week_start', 7)->assertJsonPath('data.owner', true);
});
it('rolls back provisioning on failure', function () {
    $count = Workspace::count();
    $this->mock(MembershipService::class)->shouldReceive('replace')->once()->andThrow(new LogicException('stop'));
    expect(fn () => app(WorkspaceProvisioning::class)->create($this->owner, ['name' => 'rollback', 'slug' => (string) Str::uuid()]))->toThrow(LogicException::class);
    expect(Workspace::count())->toBe($count);
});
it('conceals other tenant endpoints and nested identifiers', function () {
    loginStudio($this->other);
    $b = app(WorkspaceProvisioning::class)->create($this->other, ['name' => 'B', 'slug' => (string) Str::uuid()]);
    $member = $b->members->sole();
    $inv = WorkspaceInvitation::factory()->inWorkspace($b)->create(['role_id' => $b->roles->first()->id]);
    $prefix = '/api/v1/workspaces/'.$b->id;
    loginStudio($this->owner);
    $this->withHeader('X-Workspace-ID', $this->w->id);
    $body = ['workspace_id' => $this->w->id, 'name' => 'Changed', 'member_id' => $member->id, 'roles' => [$this->viewer->id]];
    foreach ([['GET', ''], ['GET', '/members'], ['GET', '/members/'.$member->id], ['PATCH', ''], ['PUT', '/members/'.$member->id.'/roles'], ['DELETE', '/invitations/'.$inv->id], ['POST', '/transfer-ownership'], ['POST', '/switch']] as [$method,$path]) {
        $this->json($method, $prefix.$path, $body)->assertNotFound();
    }
    $this->getJson($this->url.'/members/'.$member->id)->assertNotFound();
    $this->deleteJson($this->url.'/invitations/'.$inv->id)->assertNotFound();
    $this->getJson('/api/v1/workspaces/not-a-uuid')->assertNotFound();
    $this->getJson('/api/v1/workspaces')->assertJsonCount(1, 'data');
    $this->patchJson($this->url, ['name' => 'A2', 'workspace_id' => $b->id])->assertOk();
    expect($b->refresh()->name)->toBe('B')->and($b->owner_id)->toBe($this->other->id)->and($inv->refresh()->status->value)->toBe('pending')->and($member->roles->sole()->code)->toBe('owner');
    $local = joinStudio($this->w, $this->other);
    $this->putJson($this->url.'/members/'.$local->id.'/roles', ['roles' => [$b->roles->first()->id]])->assertNotFound();
    expect($local->roles->sole()->code)->toBe('viewer');
});
it('rejects unavailable tenants', function ($status) {
    if ($status === 'deleted') {
        $this->w->delete();
    } else {
        $this->w->forceFill(compact('status'))->save();
    }
    $this->getJson($this->url)->assertNotFound();
    $this->getJson('/api/v1/workspaces')->assertJsonCount(0, 'data');
})->with(['deleted', 'suspended', 'archived']);
it('blocks viewer administration and self escalation', function () {
    $m = joinStudio($this->w, $this->other);
    loginStudio($this->other);
    $this->getJson($this->url)->assertOk()->assertJsonPath('data.owner', false);
    $this->patchJson($this->url, ['name' => 'bad'])->assertForbidden();
    $this->postJson($this->url.'/invitations', $this->invite)->assertForbidden();
    $this->putJson($this->url.'/members/'.$m->id.'/roles', ['roles' => [$this->viewer->id]])->assertForbidden();
    $this->postJson($this->url.'/transfer-ownership', ['member_id' => $m->id])->assertForbidden();
    expect($this->w->refresh()->name)->toBe('A');
});
it('restricts administrator delegation and owner changes', function () {
    $admin = joinStudio($this->w, $this->other, 'administrator');
    $m = joinStudio($this->w, User::factory()->create());
    $owner = $this->w->members()->whereUserId($this->owner->id)->sole();
    $this->postJson($this->url.'/leave')->assertForbidden();
    loginStudio($this->other);
    $this->getJson($this->url.'/members')->assertOk()->assertJsonCount(3, 'data');
    $this->getJson($this->url.'/permissions')->assertOk();
    $this->getJson($this->url.'/roles')->assertJsonCount(11, 'data');
    foreach (['owner', 'administrator', 'finance'] as $code) {
        $this->putJson($this->url.'/members/'.$m->id.'/roles', ['roles' => [$this->w->roles()->whereCode($code)->sole()->id]])->assertForbidden();
    }
    $this->deleteJson($this->url.'/members/'.$owner->id)->assertForbidden();
    $this->patchJson($this->url.'/members/'.$owner->id, ['status' => 'suspended'])->assertForbidden();
    $this->putJson($this->url.'/members/'.$m->id.'/roles', ['roles' => [$this->viewer->id]])->assertOk();
    $this->postJson($this->url.'/transfer-ownership', ['member_id' => $admin->id])->assertForbidden();
});
it('revokes grants immediately across role membership and suspension changes', function () {
    $m = joinStudio($this->w, $this->other);
    $url = $this->url.'/members/'.$m->id;
    $this->putJson($url.'/roles', ['roles' => $this->w->roles()->whereIn('code', ['finance', 'director'])->pluck('id')->all()])->assertOk();
    loginStudio($this->other);
    $this->getJson($this->url)->assertJsonFragment(['permissions' => app(TenantContext::class)->permissions($m)]);
    $permissions = $this->getJson($this->url)->json('data.permissions');
    expect($permissions)->toContain('budgets.manage', 'scripts.manage');
    loginStudio($this->owner);
    $this->putJson($url.'/roles', ['roles' => [$this->viewer->id]])->assertOk();
    loginStudio($this->other);
    expect($this->getJson($this->url)->json('data.permissions'))->not->toContain('budgets.manage');
    loginStudio($this->owner);
    $this->patchJson($url, ['status' => 'suspended'])->assertOk();
    $this->withSession(['auth.password_confirmed_at' => time()])->postJson($this->url.'/transfer-ownership', ['member_id' => $m->id])->assertNotFound();
    loginStudio($this->other);
    $this->getJson($this->url)->assertNotFound();
    loginStudio($this->owner);
    $this->patchJson($url, ['status' => 'active'])->assertOk();
    loginStudio($this->other);
    $this->getJson($this->url)->assertOk();
    loginStudio($this->owner);
    $this->deleteJson($url)->assertNoContent();
    loginStudio($this->other);
    $this->getJson($this->url)->assertNotFound();
    expect($this->other->fresh())->not->toBeNull();
});
it('transfers ownership only after recent confirmation and rejects stale owner', function () {
    $m = joinStudio($this->w, $this->other);
    $url = $this->url.'/transfer-ownership';
    $body = ['member_id' => $m->id];
    $this->postJson($url, $body)->assertForbidden();
    $this->postJson('/api/v1/auth/confirm-password', ['password' => $this->password])->assertNoContent();
    $this->postJson($url, $body)->assertNoContent();
    expect($this->w->refresh()->owner_id)->toBe($this->other->id)->and($m->roles->sole()->code)->toBe('owner');
    $this->postJson($url, $body)->assertForbidden();
    $this->patchJson($this->url, ['name' => 'stale'])->assertForbidden();
});
it('checks identity single use and invitation roles', function () {
    $url = $this->url.'/invitations';
    $this->postJson($url, $this->invite)->assertCreated()->assertJsonMissingPath('data.token_hash');
    $token = sentToken();
    $this->getJson($url)->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.token_hash');
    $this->postJson($url, $this->invite)->assertStatus(409);
    $this->postJson('/api/v1/invitations/accept', compact('token'))->assertNotFound();
    loginStudio($this->other);
    $this->postJson('/api/v1/invitations/accept', compact('token'))->assertOk();
    $this->postJson('/api/v1/invitations/accept', compact('token'))->assertNotFound();
    expect($this->other->memberships()->sole()->roles->sole()->code)->toBe('viewer');
    loginStudio($this->owner);
    $this->postJson($url, $this->invite)->assertStatus(409);
});
it('rejects revoked expired and superseded invitations', function ($mode) {
    $url = $this->url.'/invitations';
    $id = $this->postJson($url, $this->invite)->assertCreated()->json('data.id');
    $token = sentToken();
    if ($mode === 'expired') {
        $this->travel(3)->days();
    }
    if ($mode === 'revoked') {
        $this->deleteJson($url.'/'.$id)->assertNoContent();
    }
    if ($mode === 'resent') {
        $this->postJson($url.'/'.$id.'/resend')->assertOk();
    }
    loginStudio($this->other);
    $this->postJson('/api/v1/invitations/accept', compact('token'))->assertNotFound();
    expect($this->other->memberships()->count())->toBe(0);
})->with(['expired', 'revoked', 'resent']);

it('prevents in-flight cache population from restoring revoked permissions after commit', function () {
    $m = joinStudio($this->w, $this->other);
    $this->putJson($this->url.'/members/'.$m->id.'/roles', [
        'roles' => [$this->w->roles()->whereCode('finance')->sole()->id],
    ])->assertOk();

    $staleKey = TenantContext::cacheKey($this->w->id, $m->user_id);
    // Simulate an in-flight read capturing the pre-commit cache key and old permissions,
    // then a concurrent transaction revoking the role via the API and committing,
    // followed by the in-flight read writing stale data to its captured key.
    $this->putJson($this->url.'/members/'.$m->id.'/roles', [
        'roles' => [$this->viewer->id],
    ])->assertOk();
    Cache::put($staleKey, ['budgets.manage'], 300);

    $context = new TenantContext;
    $context->bind($this->w, $m->user_id);
    expect($context->permissions($m->fresh()))->not->toContain('budgets.manage');
});

it('never re-enables old cache generations when the Redis version key is evicted', function () {
    $m = joinStudio($this->w, $this->other);
    $this->putJson($this->url.'/members/'.$m->id.'/roles', [
        'roles' => [$this->w->roles()->whereCode('finance')->sole()->id],
    ])->assertOk();

    $oldKey = TenantContext::cacheKey($this->w->id, $m->user_id);
    Cache::put($oldKey, ['budgets.manage'], 300);

    $this->putJson($this->url.'/members/'.$m->id.'/roles', [
        'roles' => [$this->viewer->id],
    ])->assertOk();

    // Simulate Redis evicting the version key while the old permission entry still has TTL.
    Cache::forget(TenantContext::versionKey($this->w->id, $m->user_id));

    $newKey = TenantContext::cacheKey($this->w->id, $m->user_id);
    expect($newKey)->not->toBe($oldKey);

    $context = new TenantContext;
    $context->bind($this->w, $m->user_id);
    expect($context->permissions($m->fresh()))->not->toContain('budgets.manage');
});

it('keeps permissions accurate when a database transaction rolls back', function () {
    $m = joinStudio($this->w, $this->other);
    $this->putJson($this->url.'/members/'.$m->id.'/roles', [
        'roles' => [$this->w->roles()->whereCode('finance')->sole()->id],
    ])->assertOk();

    try {
        DB::transaction(function () use ($m) {
            TenantContext::forget($this->w->id, $m->user_id);
            throw new RuntimeException('simulated rollback');
        });
    } catch (RuntimeException) {
    }

    $context = new TenantContext;
    $context->bind($this->w, $m->user_id);
    expect($context->permissions($m->fresh()))->toContain('budgets.manage');
});
