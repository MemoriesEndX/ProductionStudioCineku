<?php

namespace App\Http\Resources\Crew;

use Illuminate\Http\Resources\Json\JsonResource;

class CrewAvailabilityResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'crew_profile_id' => $this->crew_profile_id,
            'project_id' => $this->project_id,
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'status' => $this->status?->value ?? $this->status,
            'reason' => $this->reason,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
