<?php

namespace App\Http\Resources\Crew;

use App\Services\TenantContext;
use Illuminate\Http\Resources\Json\JsonResource;

class CrewProfileResource extends JsonResource
{
    public function toArray($request): array
    {
        $context = app(TenantContext::class);
        $perms = $context->permissions($context->member);
        $canViewContacts = in_array('crew.contacts.view', $perms, true);

        return [
            'id' => $this->id,
            'classification' => $this->classification?->value ?? $this->classification,
            'workspace_member_id' => $this->workspace_member_id,
            'display_name' => $this->display_name,
            'professional_name' => $this->professional_name,
            'bio' => $this->bio,
            'primary_department_id' => $this->primary_department_id,
            'primary_position_id' => $this->primary_position_id,
            'skills' => $this->skills ?? [],
            'experience_summary' => $this->experience_summary,
            'location' => $this->location,
            'portfolio_url' => $this->portfolio_url,
            'website_url' => $this->website_url,
            'can_view_contacts' => $canViewContacts,
            'professional_email' => $this->when($canViewContacts, $this->professional_email),
            'phone' => $this->when($canViewContacts, $this->phone),
            'internal_notes' => $this->when($canViewContacts, $this->internal_notes),
            'primary_department' => $this->whenLoaded('primaryDepartment', fn () => $this->primaryDepartment ? new DepartmentResource($this->primaryDepartment) : null),
            'primary_position' => $this->whenLoaded('primaryPosition', fn () => $this->primaryPosition ? new CrewPositionResource($this->primaryPosition) : null),
            'workspace_member' => $this->whenLoaded('workspaceMember', fn () => $this->workspaceMember ? [
                'id' => $this->workspaceMember->id,
                'user_id' => $this->workspaceMember->user_id,
                'status' => $this->workspaceMember->status?->value ?? $this->workspaceMember->status,
                'name' => $this->workspaceMember->user?->name,
            ] : null),
            'assignments_count' => $this->whenCounted('assignments'),
            'archived_at' => $this->archived_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
