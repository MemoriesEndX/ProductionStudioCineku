<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetLink extends WorkspaceModel
{
    protected $table = 'asset_links';

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'is_protected_reference' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    public function assetVersion(): BelongsTo
    {
        return $this->belongsTo(AssetVersion::class, 'asset_version_id');
    }
}
