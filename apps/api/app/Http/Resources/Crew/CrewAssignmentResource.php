<?php

namespace App\Http\Resources\Crew;

use App\Services\TenantContext;
use Illuminate\Http\Resources\Json\JsonResource;

class CrewAssignmentResource extends JsonResource
{
    public function toArray($request): array
    {
        $context = app(TenantContext::class);
        $perms = $context->permissions($context->member);
        $canViewRates = in_array('crew.rates.view', $perms, true);

        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'crew_profile_id' => $this->crew_profile_id,
            'department_id' => $this->department_id,
            'crew_position_id' => $this->crew_position_id,
            'status' => $this->status?->value ?? $this->status,
            'is_department_head' => (bool) $this->is_department_head,
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'actual_start_date' => $this->actual_start_date?->toDateString(),
            'actual_end_date' => $this->actual_end_date?->toDateString(),
            'responsibilities' => $this->responsibilities,
            'notes' => $this->notes,
            'can_view_rates' => $canViewRates,
            'negotiated_rate' => $this->when($canViewRates, $this->negotiated_rate !== null ? (string) $this->negotiated_rate : null),
            'rate_currency' => $this->when($canViewRates, $this->rate_currency),
            'rate_unit' => $this->when($canViewRates, $this->rate_unit?->value ?? $this->rate_unit),
            'crew_profile' => $this->whenLoaded('crewProfile', fn () => $this->crewProfile ? new CrewProfileResource($this->crewProfile) : null),
            'department' => $this->whenLoaded('department', fn () => $this->department ? new DepartmentResource($this->department) : null),
            'position' => $this->whenLoaded('position', fn () => $this->position ? new CrewPositionResource($this->position) : null),
            'project' => $this->whenLoaded('project', fn () => $this->project ? [
                'id' => $this->project->id,
                'title' => $this->project->title,
                'project_code' => $this->project->project_code,
            ] : null),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $this->cancellation_reason,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
