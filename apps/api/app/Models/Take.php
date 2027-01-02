<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Take extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['camera_identifier', 'slate_identifier', 'roll_reference', 'recorded_at', 'duration_seconds', 'result', 'notes'];

    protected function casts(): array
    {
        return [
            'take_number' => 'integer',
            'recorded_at' => 'datetime',
            'duration_seconds' => 'integer',
            'is_preferred' => 'boolean',
            'version' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    public function execution(): BelongsTo
    {
        return $this->belongsTo(ShotExecution::class, 'shot_execution_id');
    }
}
