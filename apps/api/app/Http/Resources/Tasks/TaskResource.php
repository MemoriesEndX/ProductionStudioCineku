<?php

namespace App\Http\Resources\Tasks;

use App\Enums\TaskStatusCategory;
use App\Services\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Resources\Json\JsonResource;

class TaskResource extends JsonResource
{
    public function toArray($request): array
    {
        $timezone = app(TenantContext::class)->workspace->timezone ?? 'Asia/Jakarta';
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $due = $this->due_date ? CarbonImmutable::parse($this->due_date->toDateString(), $timezone)->startOfDay() : null;
        $statusCategory = $this->whenLoaded('status', fn () => $this->status?->category?->value ?? $this->status?->category);
        $isCompleted = $statusCategory === TaskStatusCategory::COMPLETED->value || $this->completed_at !== null;
        $isOverdue = $due !== null && ! $isCompleted && $due->lt($today);

        $subtasksTotal = $this->subtasks_count ?? null;
        $subtasksDone = $this->completed_subtasks_count ?? null;
        $checkTotal = $this->checklist_items_count ?? null;
        $checkDone = $this->completed_checklist_items_count ?? null;

        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'workflow_id' => $this->workflow_id,
            'status_id' => $this->status_id,
            'task_number' => (int) $this->task_number,
            'task_code' => $this->task_code,
            'title' => $this->title,
            'description' => $this->description,
            'priority' => $this->priority?->value ?? $this->priority,
            'production_phase_id' => $this->production_phase_id,
            'department_id' => $this->department_id,
            'milestone_id' => $this->milestone_id,
            'parent_task_id' => $this->parent_task_id,
            'start_date' => $this->start_date?->toDateString(),
            'due_date' => $this->due_date?->toDateString(),
            'scheduling_mode' => $this->scheduling_mode?->value ?? $this->scheduling_mode ?? 'manual',
            'duration_days' => $this->duration_days !== null ? (int) $this->duration_days : null,
            'is_milestone' => (bool) ($this->is_milestone ?? false),
            'is_overdue' => $isOverdue,
            'is_blocked' => (bool) ($this->incomplete_dependencies_count ?? 0) > 0,
            'position' => (int) $this->position,
            'version' => (int) $this->version,
            'completed_at' => $this->completed_at?->toIso8601String(),
            'archived_at' => $this->archived_at?->toIso8601String(),
            'subtasks_count' => $subtasksTotal,
            'completed_subtasks_count' => $subtasksDone,
            'checklist_count' => $checkTotal,
            'completed_checklist_count' => $checkDone,
            'comments_count' => $this->whenCounted('comments'),
            'status' => $this->whenLoaded('status', fn () => $this->status ? [
                'id' => $this->status->id,
                'name' => $this->status->name,
                'code' => $this->status->code,
                'color' => $this->status->color,
                'category' => $this->status->category?->value ?? $this->status->category,
                'sort_order' => (int) $this->status->sort_order,
            ] : null),
            'phase' => $this->whenLoaded('phase', fn () => $this->phase ? [
                'id' => $this->phase->id,
                'code' => $this->phase->code,
                'name' => $this->phase->name,
            ] : null),
            'department' => $this->whenLoaded('department', fn () => $this->department ? [
                'id' => $this->department->id,
                'name' => $this->department->name,
                'color' => $this->department->color,
            ] : null),
            'project' => $this->whenLoaded('project', fn () => $this->project ? [
                'id' => $this->project->id,
                'title' => $this->project->title,
                'project_code' => $this->project->project_code,
            ] : null),
            'labels' => $this->whenLoaded('labels', fn () => $this->labels->map(fn ($l) => [
                'id' => $l->id,
                'name' => $l->name,
                'color' => $l->color,
            ])->values()),
            'assignees' => $this->whenLoaded('assignees', fn () => $this->assignees->map(function ($a) {
                if ($a->project_member_id !== null) {
                    return [
                        'id' => $a->id,
                        'type' => 'member',
                        'project_member_id' => $a->project_member_id,
                        'name' => $a->projectMember?->member?->user?->name ?? 'Member',
                    ];
                }

                return [
                    'id' => $a->id,
                    'type' => 'crew',
                    'crew_assignment_id' => $a->crew_assignment_id,
                    'name' => $a->crewAssignment?->crewProfile?->display_name ?? 'Crew',
                    'classification' => $a->crewAssignment?->crewProfile?->classification?->value,
                ];
            })->values()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
