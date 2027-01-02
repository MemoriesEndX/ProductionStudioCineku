<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ShootingStrip extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['scene_id', 'strip_type', 'label', 'starts_at', 'ends_at', 'estimated_duration_seconds', 'notes'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'estimated_duration_seconds' => 'integer',
            'sort_order' => 'integer',
            'version' => 'integer',
        ];
    }

    public function scene(): BelongsTo
    {
        return $this->belongsTo(Scene::class);
    }

    public function shots(): BelongsToMany
    {
        return $this->belongsToMany(Shot::class, 'shooting_strip_shots', 'strip_id', 'shot_id');
    }
}
