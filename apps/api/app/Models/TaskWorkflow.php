<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaskWorkflow extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['name'];

    protected $casts = ['next_task_number' => 'integer'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function statuses(): HasMany
    {
        return $this->hasMany(TaskStatus::class, 'workflow_id')->orderBy('sort_order')->orderBy('id');
    }
}
