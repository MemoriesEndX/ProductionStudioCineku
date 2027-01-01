<?php

namespace App\Http\Controllers;

use App\Http\Resources\MemberResource;
use App\Models\Permission;
use App\Models\User;
use App\Models\WorkspaceMember;
use App\Services\MembershipService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class MemberController
{
    public function __construct(private TenantContext $c, private MembershipService $service) {}

    private function allowed(string $code = 'workspace.members.manage'): void
    {
        Gate::authorize('perform', [$this->c->workspace, $code]);
    }

    private function target(bool $edit = true): WorkspaceMember
    {
        $this->allowed();
        $id = request()->route('member');
        abort_unless(Str::isUuid($id), 404);
        $member = $this->c->workspace->members()->where('status', '!=', 'left')->findOrFail($id);
        if ($edit) {
            abort_unless($this->c->manageable($member), 403);
        }

        return $member;
    }

    public function index()
    {
        $this->allowed();

        return MemberResource::collection($this->c->workspace->members()->with(['roles.permissions', 'user'])->where('status', '!=', 'left')->orderBy('id')->paginate(25));
    }

    public function show()
    {
        return new MemberResource($this->target(false));
    }

    public function update(Request $r)
    {
        $member = $this->target();
        $member->forceFill($r->validate(['status' => 'required|in:active,suspended']))->save();
        TenantContext::forget($member->workspace_id, $member->user_id);
        SecurityAudit::record($this->c->workspace, 'membership.updated', $member->id);

        return new MemberResource($member);
    }

    public function remove()
    {
        $this->service->remove($this->target());

        return response()->noContent();
    }

    public function leave()
    {
        abort_if($this->c->workspace->owner_id === auth()->id(), 403);
        $this->service->remove($this->c->member);
        session()->forget('workspace');

        return response()->noContent();
    }

    public function roles()
    {
        $this->allowed('workspace.roles.manage');

        return ['data' => $this->c->workspace->roles()->with('permissions')->orderBy('code')->get()->map(fn ($role) => $role->only(['id', 'code', 'name']) + ['assignable' => $this->c->canDelegate($role), 'permissions' => $role->permissions->pluck('code')])];
    }

    public function permissions()
    {
        $this->allowed('workspace.roles.manage');

        return ['data' => Permission::orderBy('code')->get(['id', 'code', 'name'])];
    }

    public function assign(Request $r)
    {
        $this->allowed('workspace.roles.manage');
        $member = $this->target();
        abort_unless($member->status->value === 'active', 409);
        $ids = $r->validate(['roles' => 'required|array|min:1|max:11', 'roles.*' => 'uuid|distinct'])['roles'];
        $roles = $this->c->workspace->roles()->whereIn('id', $ids)->get();
        abort_unless(count($roles) === count($ids), 404);
        foreach ($roles as $role) {
            abort_unless($this->c->canDelegate($role), 403);
        }
        $this->service->replace($member, $roles);
        SecurityAudit::record($this->c->workspace, 'roles.assigned', $member->id);

        return new MemberResource($member);
    }

    public function transfer(Request $r)
    {
        $w = $this->c->workspace;
        Gate::authorize('transfer', $w);
        abort_unless($r->session()->get('auth.password_confirmed_at', 0) > time() - 300, 403);
        $id = $r->validate(['member_id' => 'required|uuid'])['member_id'];
        $next = $w->members()->where('status', 'active')->lockForUpdate()->findOrFail($id);
        abort_if($next->is($this->c->member), 409);
        $user = User::where('status', 'active')->whereNotNull('email_verified_at')->lockForUpdate()->findOrFail($next->user_id);
        $w->owner()->associate($user)->save();
        $this->service->replace($next, [$w->roles()->where('code', 'owner')->sole()]);
        $this->service->replace($this->c->member, [$w->roles()->where('code', 'viewer')->sole()]);
        $r->session()->forget('auth.password_confirmed_at');
        SecurityAudit::record($w, 'ownership.transferred', $w->id);

        return response()->noContent();
    }
}
