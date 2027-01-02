<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Asset extends WorkspaceModel
{
    protected $table = 'assets';

    protected function casts(): array
    {
        return [
            'is_sensitive' => 'boolean',
            'manual_metadata' => 'array',
            'next_version_number' => 'integer',
            'version' => 'integer',
            'archived_at' => 'datetime',
            'trashed_at' => 'datetime',
            'purged_at' => 'datetime',
        ];
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(AssetVersion::class, 'current_version_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(AssetVersion::class, 'asset_id')->orderByDesc('version_number');
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(AssetFolder::class, 'folder_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(AssetTag::class, 'asset_tag_assignments', 'asset_id', 'tag_id');
    }

    public function links(): HasMany
    {
        return $this->hasMany(AssetLink::class, 'asset_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(AssetLifecycleHistory::class, 'asset_id')->orderByDesc('created_at');
    }
}
