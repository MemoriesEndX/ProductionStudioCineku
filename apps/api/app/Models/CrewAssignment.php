<?php

namespace App\Models;

use App\Enums\AssignmentStatus;
use App\Enums\RateUnit;
use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CrewAssignment extends Model
{
    use HasUuids;
    use InWorkspace;
    use SoftDeletes;

    protected $fillable = [
        'department_id',
        'crew_position_id',
        'is_department_head',
        'start_date',
        'end_date',
        'actual_start_date',
        'actual_end_date',
        'responsibilities',
        'notes',
        'negotiated_rate',
        'rate_currency',
        'rate_unit',
    ];

    protected $casts = [
        'status' => AssignmentStatus::class,
        'is_department_head' => 'boolean',
        'start_date' => 'date',
        'end_date' => 'date',
        'actual_start_date' => 'date',
        'actual_end_date' => 'date',
        'negotiated_rate' => 'decimal:2',
        'rate_unit' => RateUnit::class,
        'metadata' => 'array',
        'cancelled_at' => 'datetime',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function crewProfile(): BelongsTo
    {
        return $this->belongsTo(CrewProfile::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(CrewPosition::class, 'crew_position_id');
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(CrewContract::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
