<?php

namespace App\Services;

use App\Models\WorkspaceMember;
use App\Models\WorkspaceMemberRole;

class MembershipService
{
    public function replace(WorkspaceMember $member, iterable $roles): void
    {
        $member->assignments()->delete();
        foreach ($roles as $role) {
            abort_unless($role->workspace_id === $member->workspace_id, 404);
            $member->assignments()->save((new WorkspaceMemberRole)->forceFill(['workspace_id' => $member->workspace_id, 'role_id' => $role->id]));
        }
        $member->unsetRelation('roles');
        TenantContext::forget($member->workspace_id, $member->user_id);
    }

    public function remove(WorkspaceMember $member): void
    {
        $this->replace($member, []);
        $member->forceFill(['status' => 'left'])->save();
        $member->workspace->invitations()->where('invited_by', $member->user_id)->where('status', 'pending')->update(['status' => 'revoked']);
        SecurityAudit::record($member->workspace, 'membership.removed', $member->id);
    }
}
