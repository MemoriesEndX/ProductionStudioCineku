<?php

namespace App\Http\Resources\Projects;

use Illuminate\Http\Resources\Json\JsonResource;

class ProjectTagResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'normalized_name' => $this->normalized_name,
            'color' => $this->color?->value ?? $this->color,
            'projects_count' => $this->when(isset($this->assignments_count), $this->assignments_count),
        ];
    }
}
