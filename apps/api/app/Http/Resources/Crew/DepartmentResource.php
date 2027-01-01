<?php

namespace App\Http\Resources\Crew;

use Illuminate\Http\Resources\Json\JsonResource;

class DepartmentResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'description' => $this->description,
            'color' => $this->color ?? 'slate',
            'sort_order' => (int) ($this->sort_order ?? 0),
            'is_template' => (bool) ($this->is_template ?? false),
            'positions_count' => $this->whenCounted('positions'),
            'archived_at' => $this->archived_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
