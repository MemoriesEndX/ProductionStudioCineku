<?php

namespace App\Http\Resources\Projects;

use Illuminate\Http\Resources\Json\JsonResource;

class ProjectStatusHistoryResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'from_status' => $this->from_status?->value ?? $this->from_status,
            'to_status' => $this->to_status?->value ?? $this->to_status,
            'from_lifecycle_stage' => $this->from_lifecycle_stage?->value ?? $this->from_lifecycle_stage,
            'to_lifecycle_stage' => $this->to_lifecycle_stage?->value ?? $this->to_lifecycle_stage,
            'reason' => $this->reason,
            'changed_at' => $this->changed_at?->toIso8601String(),
            'actor' => $this->whenLoaded('actor', fn () => $this->actor ? [
                'id' => $this->actor->id,
                'name' => $this->actor->name,
            ] : null),
        ];
    }
}
