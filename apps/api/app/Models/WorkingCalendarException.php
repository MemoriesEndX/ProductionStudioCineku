<?php

namespace App\Models;

use App\Enums\CalendarExceptionType;
use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkingCalendarException extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = [
        'exception_date',
        'exception_type',
        'name',
    ];

    protected function casts(): array
    {
        return [
            'exception_date' => 'date',
            'exception_type' => CalendarExceptionType::class,
        ];
    }

    public function calendar(): BelongsTo
    {
        return $this->belongsTo(WorkingCalendar::class, 'working_calendar_id');
    }
}
