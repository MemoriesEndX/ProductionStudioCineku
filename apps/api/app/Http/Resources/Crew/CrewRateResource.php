<?php

namespace App\Http\Resources\Crew;

use Illuminate\Http\Resources\Json\JsonResource;

class CrewRateResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'crew_profile_id' => $this->crew_profile_id,
            'crew_position_id' => $this->crew_position_id,
            'amount' => (string) $this->amount,
            'currency' => $this->currency,
            'rate_unit' => $this->rate_unit?->value ?? $this->rate_unit,
            'effective_from' => $this->effective_from?->toDateString(),
            'effective_until' => $this->effective_until?->toDateString(),
            'notes' => $this->notes,
            'position' => $this->whenLoaded('position', fn () => $this->position ? [
                'id' => $this->position->id,
                'name' => $this->position->name,
            ] : null),
            'archived_at' => $this->archived_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
