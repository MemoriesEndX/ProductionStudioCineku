<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Notifications\StudioInvitation;
use App\Services\MembershipService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class InvitationController
{
    public function __construct(private TenantContext $c) {}

    private function workspace(bool $sending = false): Workspace
    {
        $w = $this->c->workspace;
        Gate::authorize('perform', [$w, 'workspace.members.manage']);
        if ($sending) {
            Gate::authorize('perform', [$w, 'workspace.roles.manage']);
            abort_unless($w->settings?->allow_invitations, 403);
        }

        return $w;
    }

    private function pending(bool $sending): WorkspaceInvitation
    {
        $w = $this->workspace($sending);
        $id = request()->route('invitation');
        abort_unless(Str::isUuid($id), 404);
        $i = $w->invitations()->where('status', 'pending')->lockForUpdate()->findOrFail($id);
        $role = $w->roles()->findOrFail($i->role_id);
        abort_unless($this->c->canDelegate($role), 403);

        return $i;
    }

    public function index()
    {
        return $this->workspace()->invitations()->where('status', 'pending')->where('expires_at', '>', now())->orderByDesc('id')->paginate(25, ['id', 'email', 'role_id', 'expires_at']);
    }

    private function send(WorkspaceInvitation $i, string $event)
    {
        $token = Str::random(64);
        $i->token = $token;
        $i->expires_at = now()->addHours(config('studio.invitation_hours'));
        $i->invited_by = auth()->id();
        $i->save();
        SecurityAudit::record($this->c->workspace, $event, $i->id);
        Notification::route('mail', $i->email)->notify(new StudioInvitation($token));

        return response()->json(['data' => $i->only('id', 'email', 'expires_at', 'role_id')], $event === 'invitation.created' ? 201 : 200);
    }

    public function create(Request $r)
    {
        $w = $this->workspace(true);
        $data = $r->validate(['email' => 'required|string|ascii|email:rfc|max:254', 'role_id' => 'required|uuid']);
        $email = strtolower($data['email']);
        $role = $w->roles()->findOrFail($data['role_id']);
        abort_unless($this->c->canDelegate($role), 403);
        abort_if($w->members()->where('status', '!=', 'left')->whereHas('user', fn ($q) => $q->whereRaw('lower(email)=?', [$email]))->exists(), 409);
        $pending = $w->invitations()->whereRaw('lower(email)=?', [$email])->where('status', 'pending');
        (clone $pending)->where('expires_at', '<=', now())->update(['status' => 'expired']);
        abort_if($pending->exists(), 409);

        return $this->send($w->invitations()->make(['email' => $email])->forceFill(['role_id' => $role->id]), 'invitation.created');
    }

    public function resend()
    {
        return $this->send($this->pending(true), 'invitation.resent');
    }

    public function revoke()
    {
        $i = $this->pending(false);
        $i->forceFill(['status' => 'revoked'])->save();
        SecurityAudit::record($this->c->workspace, 'invitation.revoked', $i->id);

        return response()->noContent();
    }

    public function accept(Request $r, MembershipService $service)
    {
        $hash = hash('sha256', $r->validate(['token' => 'required|string|size:64'])['token']);
        $user = $r->user();

        return DB::transaction(function () use ($r, $hash, $user, $service) {
            $id = WorkspaceInvitation::where('token_hash', $hash)->value('workspace_id');
            $w = Workspace::where('status', 'active')->lockForUpdate()->findOrFail($id);
            abort_unless($w->settings?->allow_invitations, 403);
            $i = $w->invitations()->where('token_hash', $hash)->where('email', strtolower($user->email))->where('status', 'pending')->where('expires_at', '>', now())->lockForUpdate()->firstOrFail();
            $role = $w->roles()->findOrFail($i->role_id);
            $issuer = User::where('status', 'active')->findOrFail($i->invited_by);
            $sender = new TenantContext;
            $sender->bind($w, $issuer->id);
            abort_unless($sender->canDelegate($role) && ! array_diff(['workspace.members.manage', 'workspace.roles.manage'], $sender->permissions($sender->member)), 403);
            $member = $w->members()->where('user_id', $user->id)->first();
            abort_if($member && $member->status->value !== 'left', 409);
            $member ??= $w->members()->make();
            $member->forceFill(['user_id' => $user->id, 'status' => 'active', 'joined_at' => now()])->save();
            $service->replace($member, [$role]);
            $i->forceFill(['accepted_at' => now(), 'status' => 'accepted'])->save();
            SecurityAudit::record($w, 'invitation.accepted', $i->id);
            $r->session()->put('workspace', $w->id);

            return ['data' => ['id' => $w->id]];
        });
    }
}
