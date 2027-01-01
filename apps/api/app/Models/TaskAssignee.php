<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskAssignee extends Model
{
    use HasUuids;
    use InWorkspace;

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function projectMember(): BelongsTo
    {
        return $this->belongsTo(ProjectMember::class);
    }

    public function crewAssignment(): BelongsTo
    {
        return $this->belongsTo(CrewAssignment::class);
    }
}
