<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Workspace;
use App\Services\TenantContext;

class CrewPolicy
{
    public function __construct(private TenantContext $context) {}

    private function has(User $user, Workspace $w, string $permission): bool
    {
        $c = $this->context;

        return $c->workspace->is($w)
            && $c->member->user_id === $user->id
            && in_array($permission, $c->permissions($c->member), true);
    }

    public function viewDirectory(User $user, Workspace $w): bool
    {
        return $this->has($user, $w, 'crew.view');
    }

    public function manageDirectory(User $user, Workspace $w): bool
    {
        return $this->has($user, $w, 'crew.manage');
    }

    public function viewContacts(User $user, Workspace $w): bool
    {
        return $this->has($user, $w, 'crew.contacts.view');
    }

    public function viewRates(User $user, Workspace $w): bool
    {
        return $this->has($user, $w, 'crew.rates.view');
    }

    public function manageRates(User $user, Workspace $w): bool
    {
        return $this->has($user, $w, 'crew.rates.manage');
    }

    public function viewContracts(User $user, Workspace $w): bool
    {
        return $this->has($user, $w, 'crew.contracts.view');
    }

    public function manageContracts(User $user, Workspace $w): bool
    {
        return $this->has($user, $w, 'crew.contracts.manage');
    }
}
