<?php

namespace App\Models;

class AssetPurgeRequest extends WorkspaceModel
{
    protected $table = 'asset_purge_requests';

    protected function casts(): array
    {
        return [
            'freed_bytes' => 'integer',
            'executed_at' => 'datetime',
        ];
    }
}
