<?php

namespace App\Http\Resources\Projects;

use Illuminate\Http\Resources\Json\JsonResource;

class ProjectSettingResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'frame_rate' => (float) $this->frame_rate,
            'aspect_ratio' => $this->aspect_ratio,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
