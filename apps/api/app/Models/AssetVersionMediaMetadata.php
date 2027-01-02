<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetVersionMediaMetadata extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $table = 'asset_version_media_metadata';

    protected $guarded = ['id', 'workspace_id', 'project_id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return [
            'duration_ms' => 'integer',
            'byte_size' => 'integer',
            'overall_bitrate' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'frame_rate_num' => 'integer',
            'frame_rate_den' => 'integer',
            'sample_rate' => 'integer',
            'channel_count' => 'integer',
            'stream_count' => 'integer',
            'rotation' => 'integer',
            'has_video' => 'boolean',
            'has_audio' => 'boolean',
            'is_vfr' => 'boolean',
            'extracted_at' => 'datetime',
        ];
    }

    public function assetVersion(): BelongsTo
    {
        return $this->belongsTo(AssetVersion::class, 'asset_version_id');
    }
}
