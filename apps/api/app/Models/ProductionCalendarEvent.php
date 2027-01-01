<?php

namespace App\Models;

use App\Enums\CalendarEventCategory;
use App\Enums\CalendarEventStatus;
use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductionCalendarEvent extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = [
        'project_id',
        'production_phase_id',
        'title',
        'description',
        'category',
        'starts_at',
        'ends_at',
        'is_all_day',
        'timezone',
        'location',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'category' => CalendarEventCategory::class,
            'status' => CalendarEventStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_all_day' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function phase(): BelongsTo
    {
        return $this->belongsTo(ProductionPhase::class, 'production_phase_id');
    }
}
