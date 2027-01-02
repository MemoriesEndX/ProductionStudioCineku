<?php

namespace App\Models;

class AssetObject extends WorkspaceModel
{
    protected $table = 'asset_objects';

    protected function casts(): array
    {
        return [
            'expected_byte_size' => 'integer',
            'actual_byte_size' => 'integer',
            'verified_at' => 'datetime',
            'purged_at' => 'datetime',
        ];
    }
}
