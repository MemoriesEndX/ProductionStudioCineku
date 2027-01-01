<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CallSheet extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['title', 'parking_instructions', 'emergency_info', 'general_notes', 'operational_contacts'];

    protected function casts(): array
    {
        return [
            'operational_contacts' => 'array',
            'next_revision_number' => 'integer',
            'version' => 'integer',
        ];
    }

    public function shootingDay(): BelongsTo
    {
        return $this->belongsTo(ShootingDay::class, 'shooting_day_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(CallSheetRevision::class, 'call_sheet_id')->orderByDesc('revision_number');
    }
}
