<?php

namespace App\Models;

class AssetLifecycleHistory extends WorkspaceModel
{
    protected $table = 'asset_lifecycle_histories';

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }
}
