<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShotExecution extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['status', 'actual_started_at', 'actual_completed_at', 'notes'];

    protected function casts(): array
    {
        return [
            'actual_started_at' => 'datetime',
            'actual_completed_at' => 'datetime',
            'next_take_number' => 'integer',
            'version' => 'integer',
        ];
    }

    public function shot(): BelongsTo
    {
        return $this->belongsTo(Shot::class);
    }

    public function takes(): HasMany
    {
        return $this->hasMany(Take::class, 'shot_execution_id')->orderBy('take_number');
    }
}
