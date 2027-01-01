<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkingCalendar extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = [
        'name',
        'timezone',
        'working_days',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'working_days' => 'array',
            'is_default' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    public function exceptions(): HasMany
    {
        return $this->hasMany(WorkingCalendarException::class)->orderBy('exception_date')->orderBy('id');
    }
}
