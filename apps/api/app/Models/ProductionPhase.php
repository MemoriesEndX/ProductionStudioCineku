<?php

namespace App\Models;

use App\Enums\PhaseStatus;
use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductionPhase extends Model
{
    use HasFactory;
    use HasUuids;
    use InWorkspace;

    protected $fillable = [
        'code',
        'name',
        'phase_type',
        'status',
        'start_date',
        'end_date',
        'actual_start_date',
        'actual_end_date',
        'notes',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'status' => PhaseStatus::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'actual_start_date' => 'date',
            'actual_end_date' => 'date',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(ProjectMilestone::class);
    }
}
