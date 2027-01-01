<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Screenplay extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['title', 'subtitle', 'author_name', 'description', 'language', 'screenplay_type', 'status'];

    protected function casts(): array
    {
        return [
            'next_revision_number' => 'integer',
            'version' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(ScreenplayRevision::class)->orderByDesc('revision_number');
    }

    public function scenes(): HasMany
    {
        return $this->hasMany(Scene::class)->orderBy('sort_order')->orderBy('id');
    }
}
