<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MediaProcessingRequest extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $guarded = ['id', 'workspace_id', 'project_id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'progress_percent' => 'integer',
            'attempt_count' => 'integer',
            'max_attempts' => 'integer',
            'reserved_bytes' => 'integer',
            'is_reprocess' => 'boolean',
            'cancel_requested_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function assetVersion(): BelongsTo
    {
        return $this->belongsTo(AssetVersion::class, 'asset_version_id');
    }
}
