<?php

namespace App\Http\Resources\Projects;

use App\Enums\MilestoneStatus;
use App\Services\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectMilestoneResource extends JsonResource
{
    public function toArray($request): array
    {
        $timezone = app(TenantContext::class)->workspace->timezone ?? 'Asia/Jakarta';
        $todayInWorkspace = CarbonImmutable::now($timezone)->startOfDay();
        $dueDate = $this->due_date ? CarbonImmutable::parse($this->due_date->toDateString(), $timezone)->startOfDay() : null;
        $statusValue = $this->status?->value ?? $this->status;
        $isOverdue = $dueDate !== null
            && ! in_array($statusValue, [MilestoneStatus::COMPLETED->value, MilestoneStatus::CANCELLED->value], true)
            && $dueDate->lt($todayInWorkspace);

        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'production_phase_id' => $this->production_phase_id,
            'assigned_project_member_id' => $this->assigned_project_member_id,
            'title' => $this->title,
            'description' => $this->description,
            'due_date' => $this->due_date?->toDateString(),
            'status' => $statusValue,
            'is_overdue' => $isOverdue,
            'sort_order' => $this->sort_order,
            'completed_at' => $this->completed_at?->toIso8601String(),
            'completed_by' => $this->whenLoaded('completedBy', fn () => $this->completedBy ? [
                'id' => $this->completedBy->id,
                'name' => $this->completedBy->name,
            ] : null),
            'phase' => $this->whenLoaded('phase', fn () => $this->phase ? [
                'id' => $this->phase->id,
                'code' => $this->phase->code,
                'name' => $this->phase->name,
            ] : null),
            'assignee' => $this->whenLoaded('assignee', fn () => $this->assignee ? [
                'id' => $this->assignee->id,
                'workspace_member_id' => $this->assignee->workspace_member_id,
                'responsibility' => $this->assignee->responsibility?->value ?? $this->assignee->responsibility,
                'name' => $this->assignee->member?->user?->name,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
