<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Scene extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = [
        'scene_number', 'heading', 'int_ext', 'story_location', 'time_of_day',
        'synopsis', 'script_text', 'production_location_id', 'production_phase_id',
        'estimated_duration_seconds', 'page_estimate', 'status',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'estimated_duration_seconds' => 'integer',
            'page_estimate' => 'decimal:2',
            'version' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    public function screenplay(): BelongsTo
    {
        return $this->belongsTo(Screenplay::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(ProductionLocation::class, 'production_location_id');
    }

    public function phase(): BelongsTo
    {
        return $this->belongsTo(ProductionPhase::class, 'production_phase_id');
    }

    public function characters(): BelongsToMany
    {
        return $this->belongsToMany(Character::class, 'scene_characters');
    }

    public function breakdownAssociations(): HasMany
    {
        return $this->hasMany(SceneBreakdownElement::class, 'scene_id');
    }

    public function annotations(): HasMany
    {
        return $this->hasMany(ScriptAnnotation::class, 'scene_id');
    }

    public function shots(): HasMany
    {
        return $this->hasMany(Shot::class, 'scene_id')->orderBy('sort_order')->orderBy('id');
    }

    public function linkedTasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'scene_task_links', 'scene_id', 'task_id');
    }
}
