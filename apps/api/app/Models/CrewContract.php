<?php

namespace App\Models;

use App\Enums\ContractStatus;
use App\Enums\RateUnit;
use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrewContract extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = [
        'reference_number',
        'title',
        'status',
        'effective_date',
        'expiration_date',
        'signed_date',
        'agreed_amount',
        'currency',
        'rate_unit',
        'notes',
    ];

    protected $casts = [
        'status' => ContractStatus::class,
        'effective_date' => 'date',
        'expiration_date' => 'date',
        'signed_date' => 'date',
        'agreed_amount' => 'decimal:2',
        'rate_unit' => RateUnit::class,
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(CrewAssignment::class, 'crew_assignment_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
