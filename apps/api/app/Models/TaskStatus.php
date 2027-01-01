<?php

namespace App\Models;

use App\Enums\TaskStatusCategory;
use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaskStatus extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['name', 'code', 'description', 'color', 'category', 'sort_order', 'is_default'];

    protected $casts = [
        'category' => TaskStatusCategory::class,
        'sort_order' => 'integer',
        'is_default' => 'boolean',
        'archived_at' => 'datetime',
    ];

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(TaskWorkflow::class, 'workflow_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'status_id');
    }
}
