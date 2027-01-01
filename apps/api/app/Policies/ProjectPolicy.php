<?php

namespace App\Policies;

use App\Enums\ProjectResponsibility;
use App\Enums\ProjectVisibility;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Services\TenantContext;

class ProjectPolicy
{
    public function __construct(private TenantContext $context) {}

    private function hasPermission(User $user, Workspace $w, string $permission): bool
    {
        $c = $this->context;

        return $c->workspace->is($w)
            && $c->member->user_id === $user->id
            && in_array($permission, $c->permissions($c->member), true);
    }

    public function viewAny(User $user, Workspace $w): bool
    {
        return $this->hasPermission($user, $w, 'projects.view');
    }

    public function create(User $user, Workspace $w): bool
    {
        return $this->hasPermission($user, $w, 'projects.create');
    }

    public function view(User $user, Project $project): bool
    {
        $c = $this->context;
        if ($project->workspace_id !== $c->workspace->id) {
            return false;
        }
        if (! $this->hasPermission($user, $c->workspace, 'projects.view')) {
            return false;
        }
        if ($project->visibility !== ProjectVisibility::RESTRICTED) {
            return true;
        }
        if ($c->workspace->owner_id === $user->id) {
            return true;
        }

        return $project->members()
            ->where('workspace_member_id', $c->member->id)
            ->exists();
    }

    public function update(User $user, Project $project): bool
    {
        return $this->view($user, $project)
            && $this->hasPermission($user, $this->context->workspace, 'projects.update')
            && $project->archived_at === null;
    }

    public function archive(User $user, Project $project): bool
    {
        return $this->view($user, $project)
            && $this->hasPermission($user, $this->context->workspace, 'projects.delete');
    }

    public function restore(User $user, Project $project): bool
    {
        return $this->view($user, $project)
            && $this->hasPermission($user, $this->context->workspace, 'projects.delete');
    }

    public function viewActivity(User $user, Project $project): bool
    {
        if (! $this->view($user, $project)) {
            return false;
        }
        if (
            $this->hasPermission($user, $this->context->workspace, 'audit.view')
            || $this->hasPermission($user, $this->context->workspace, 'projects.update')
        ) {
            return true;
        }

        return $project->members()
            ->where('workspace_member_id', $this->context->member->id)
            ->whereIn('responsibility', [ProjectResponsibility::LEAD->value, ProjectResponsibility::MANAGER->value])
            ->exists();
    }
}
