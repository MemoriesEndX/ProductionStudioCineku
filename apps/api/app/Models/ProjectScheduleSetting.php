<?php

namespace App\Models;

use App\Enums\SchedulingMode;
use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectScheduleSetting extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = [
        'working_calendar_id',
        'default_mode',
        'enforce_project_bounds',
    ];

    protected function casts(): array
    {
        return [
            'default_mode' => SchedulingMode::class,
            'schedule_version' => 'integer',
            'enforce_project_bounds' => 'boolean',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function workingCalendar(): BelongsTo
    {
        return $this->belongsTo(WorkingCalendar::class, 'working_calendar_id');
    }
}
