<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Workspace;
use App\Services\TenantContext;

class WorkspacePolicy
{
    public function __construct(private TenantContext $context) {}

    public function perform(User $user, Workspace $w, string $permission): bool
    {
        $c = $this->context;

        return $c->workspace->is($w) && $c->member->user_id === $user->id && in_array($permission, $c->permissions($c->member), true);
    }

    public function transfer(User $user, Workspace $w): bool
    {
        return $this->perform($user, $w, 'workspace.roles.manage') && $w->owner_id === $user->id;
    }
}
