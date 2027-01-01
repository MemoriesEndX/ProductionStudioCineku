<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ShootingDay extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = [
        'shooting_unit_id', 'production_location_id', 'day_number', 'shooting_date',
        'timezone', 'general_call_at', 'estimated_wrap_at', 'actual_first_shot_at',
        'actual_wrap_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'day_number' => 'integer',
            'shooting_date' => 'date',
            'general_call_at' => 'datetime',
            'estimated_wrap_at' => 'datetime',
            'actual_first_shot_at' => 'datetime',
            'actual_wrap_at' => 'datetime',
            'version' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ShootingUnit::class, 'shooting_unit_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(ProductionLocation::class, 'production_location_id');
    }

    public function strips(): HasMany
    {
        return $this->hasMany(ShootingStrip::class, 'shooting_day_id')->orderBy('sort_order')->orderBy('id');
    }

    public function callAssignments(): HasMany
    {
        return $this->hasMany(ShootingCallAssignment::class, 'shooting_day_id');
    }

    public function callSheet(): HasOne
    {
        return $this->hasOne(CallSheet::class, 'shooting_day_id');
    }

    public function executions(): HasMany
    {
        return $this->hasMany(ShotExecution::class, 'shooting_day_id');
    }

    public function issues(): HasMany
    {
        return $this->hasMany(ProductionIssue::class, 'shooting_day_id');
    }

    public function continuityNotes(): HasMany
    {
        return $this->hasMany(ContinuityNote::class, 'shooting_day_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(DailyProductionReport::class, 'shooting_day_id')->orderByDesc('revision_number');
    }
}
