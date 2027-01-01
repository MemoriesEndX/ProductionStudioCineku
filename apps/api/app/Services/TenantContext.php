<?php

namespace App\Services;

use App\Models\Role;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TenantContext
{
    public Workspace $workspace;

    public WorkspaceMember $member;

    public static function cacheKey(string $workspaceId, int $userId): string
    {
        return "studio:perms:{$workspaceId}:{$userId}";
    }

    public static function forget(string $workspaceId, int $userId): void
    {
        $key = self::cacheKey($workspaceId, $userId);
        Cache::forget($key);
        DB::afterCommit(fn () => Cache::forget($key));
    }

    public function bind(Workspace $w, int $user): void
    {
        $this->workspace = $w;
        $this->member = $w->members()->where('user_id', $user)->where('status', 'active')->firstOrFail();
    }

    public function permissions(WorkspaceMember $member): array
    {
        return Cache::remember(
            self::cacheKey($this->workspace->id, $member->user_id),
            300,
            fn () => $member->roles()->where('roles.workspace_id', $this->workspace->id)->with('permissions')->get()
                ->reject(fn ($role) => $role->code === 'owner' && $member->user_id !== $this->workspace->owner_id)
                ->flatMap(fn ($role) => $role->permissions->pluck('code'))->unique()->values()->all()
        );
    }

    public function canDelegate(Role $role): bool
    {
        return $role->workspace_id === $this->workspace->id && $role->code !== 'owner' &&
        ($this->member->user_id === $this->workspace->owner_id || ($role->code !== 'administrator' && ! array_diff($role->permissions->pluck('code')->all(), $this->permissions($this->member))));
    }

    public function manageable(WorkspaceMember $target): bool
    {
        return $target->user_id !== $this->workspace->owner_id && ! $target->is($this->member) &&
        $target->roles->every(fn ($role) => $this->canDelegate($role));
    }
}
