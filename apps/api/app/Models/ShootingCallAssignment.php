<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShootingCallAssignment extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = [
        'call_type', 'crew_profile_id', 'character_id', 'display_name', 'role_label',
        'call_time_at', 'hmu_call_at', 'wardrobe_call_at', 'on_set_at',
        'estimated_release_at', 'reporting_location', 'instructions', 'status',
    ];

    protected function casts(): array
    {
        return [
            'call_time_at' => 'datetime',
            'hmu_call_at' => 'datetime',
            'wardrobe_call_at' => 'datetime',
            'on_set_at' => 'datetime',
            'estimated_release_at' => 'datetime',
        ];
    }

    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }

    public function crewProfile(): BelongsTo
    {
        return $this->belongsTo(CrewProfile::class, 'crew_profile_id');
    }
}
