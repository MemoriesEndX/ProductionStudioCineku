<?php

namespace App\Models;

use App\Enums\RateUnit;
use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrewRate extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = [
        'crew_position_id',
        'amount',
        'currency',
        'rate_unit',
        'effective_from',
        'effective_until',
        'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'rate_unit' => RateUnit::class,
        'effective_from' => 'date',
        'effective_until' => 'date',
        'archived_at' => 'datetime',
    ];

    public function crewProfile(): BelongsTo
    {
        return $this->belongsTo(CrewProfile::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(CrewPosition::class, 'crew_position_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
