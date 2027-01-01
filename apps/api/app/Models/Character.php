<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Character extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['name', 'alternate_names', 'description', 'character_type', 'crew_profile_id', 'casting_status', 'notes'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    public function crewProfile(): BelongsTo
    {
        return $this->belongsTo(CrewProfile::class, 'crew_profile_id');
    }

    public function scenes(): BelongsToMany
    {
        return $this->belongsToMany(Scene::class, 'scene_characters');
    }
}
