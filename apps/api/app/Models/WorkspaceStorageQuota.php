<?php

namespace App\Models;

class WorkspaceStorageQuota extends WorkspaceModel
{
    protected $table = 'workspace_storage_quotas';

    protected function casts(): array
    {
        return [
            'quota_bytes' => 'integer',
            'committed_bytes' => 'integer',
            'reserved_bytes' => 'integer',
            'is_unlimited' => 'boolean',
            'version' => 'integer',
        ];
    }
}
