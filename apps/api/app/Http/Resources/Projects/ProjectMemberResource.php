<?php

namespace App\Http\Resources\Projects;

use Illuminate\Http\Resources\Json\JsonResource;

class ProjectMemberResource extends JsonResource
{
    public function toArray($request): array
    {
        $workspaceMember = $this->member;
        $user = $workspaceMember?->user;

        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'workspace_member_id' => $this->workspace_member_id,
            'responsibility' => $this->responsibility?->value ?? $this->responsibility,
            'joined_at' => $this->joined_at?->toIso8601String(),
            'member_status' => $workspaceMember?->status?->value ?? $workspaceMember?->status,
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ] : null,
            'roles' => $workspaceMember?->relationLoaded('roles')
                ? $workspaceMember->roles->map(fn ($role) => ['id' => $role->id, 'code' => $role->code, 'name' => $role->name])->values()
                : [],
        ];
    }
}
