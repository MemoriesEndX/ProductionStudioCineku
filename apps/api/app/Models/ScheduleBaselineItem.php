<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScheduleBaselineItem extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'planned_start' => 'date',
            'planned_finish' => 'date',
            'duration_days' => 'integer',
        ];
    }

    public function baseline(): BelongsTo
    {
        return $this->belongsTo(ScheduleBaseline::class, 'baseline_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
