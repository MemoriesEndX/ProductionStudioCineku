<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetVersion extends WorkspaceModel
{
    protected $table = 'asset_versions';

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'byte_size' => 'integer',
            'manual_metadata' => 'array',
            'finalized_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    public function object(): BelongsTo
    {
        return $this->belongsTo(AssetObject::class, 'object_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
