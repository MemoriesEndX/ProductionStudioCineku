<?php

namespace App\Http\Resources\Projects;

use Illuminate\Http\Resources\Json\JsonResource;

class ProjectResource extends JsonResource
{
    public function toArray($request): array
    {
        $milestonesTotal = $this->milestones_count ?? null;
        $milestonesCompleted = $this->completed_milestones_count ?? null;

        return [
            'id' => $this->id,
            'workspace_id' => $this->workspace_id,
            'title' => $this->title,
            'slug' => $this->slug,
            'project_code' => $this->project_code,
            'logline' => $this->logline,
            'synopsis' => $this->synopsis,
            'project_type' => $this->project_type,
            'genre' => $this->genre,
            'status' => $this->status?->value ?? $this->status,
            'lifecycle_stage' => $this->lifecycle_stage?->value ?? $this->lifecycle_stage,
            'visibility' => $this->visibility?->value ?? $this->visibility,
            'priority' => $this->priority,
            'start_date' => $this->start_date?->toDateString(),
            'target_completion_date' => $this->target_completion_date?->toDateString(),
            'actual_start_date' => $this->actual_start_date?->toDateString(),
            'actual_completion_date' => $this->actual_completion_date?->toDateString(),
            'archived_at' => $this->archived_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'creator' => $this->whenLoaded('creator', fn () => $this->creator ? [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ] : null),
            'settings' => $this->whenLoaded('settings', fn () => $this->settings ? new ProjectSettingResource($this->settings) : null),
            'tags' => $this->whenLoaded('tags', fn () => ProjectTagResource::collection($this->tags)),
            'phases' => $this->whenLoaded('phases', fn () => ProductionPhaseResource::collection($this->phases)),
            'members_count' => $this->when(isset($this->members_count), $this->members_count),
            'milestones_summary' => $this->when($milestonesTotal !== null, fn () => [
                'total' => (int) $milestonesTotal,
                'completed' => (int) ($milestonesCompleted ?? 0),
            ]),
        ];
    }
}
