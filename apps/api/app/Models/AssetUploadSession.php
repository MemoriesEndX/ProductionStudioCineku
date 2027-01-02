<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AssetUploadSession extends WorkspaceModel
{
    protected $table = 'asset_upload_sessions';

    protected function casts(): array
    {
        return [
            'expected_byte_size' => 'integer',
            'part_size_bytes' => 'integer',
            'expected_part_count' => 'integer',
            'manual_metadata' => 'array',
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
            'aborted_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function object(): BelongsTo
    {
        return $this->belongsTo(AssetObject::class, 'object_id');
    }

    public function parts(): HasMany
    {
        return $this->hasMany(AssetUploadPart::class, 'session_id')->orderBy('part_number');
    }

    public function reservation(): HasOne
    {
        return $this->hasOne(StorageReservation::class, 'session_id');
    }
}
