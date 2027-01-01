<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shot extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = [
        'shot_code', 'description', 'shot_size', 'camera_angle', 'camera_movement',
        'camera_support', 'focal_length_mm', 'frame_rate_fps', 'estimated_duration_seconds',
        'aspect_ratio', 'camera_identifier', 'lens_notes', 'lighting_notes',
        'audio_notes', 'production_notes', 'priority',
    ];

    protected function casts(): array
    {
        return [
            'focal_length_mm' => 'decimal:1',
            'frame_rate_fps' => 'decimal:3',
            'estimated_duration_seconds' => 'integer',
            'sort_order' => 'integer',
            'version' => 'integer',
            'approved_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function scene(): BelongsTo
    {
        return $this->belongsTo(Scene::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(ShotStatusHistory::class)->orderByDesc('changed_at');
    }

    public function linkedTasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'shot_task_links', 'shot_id', 'task_id');
    }
}
