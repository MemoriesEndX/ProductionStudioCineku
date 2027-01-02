<?php

namespace App\Models;

class AssetUploadPart extends WorkspaceModel
{
    protected $table = 'asset_upload_parts';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'part_number' => 'integer',
            'byte_size' => 'integer',
            'uploaded_at' => 'datetime',
        ];
    }
}
