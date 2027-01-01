<?php

namespace App\Models;

use App\Enums\MilestoneStatus;
use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectMilestone extends Model
{
    use HasFactory;
    use HasUuids;
    use InWorkspace;

    protected $fillable = [
        'production_phase_id',
        'assigned_project_member_id',
        'title',
        'description',
        'due_date',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'completed_at' => 'datetime',
            'status' => MilestoneStatus::class,
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function phase(): BelongsTo
    {
        return $this->belongsTo(ProductionPhase::class, 'production_phase_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(ProjectMember::class, 'assigned_project_member_id');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }
}
