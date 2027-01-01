<?php

namespace App\Models;

use App\Enums\CrewClassification;
use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CrewProfile extends Model
{
    use HasUuids;
    use InWorkspace;
    use SoftDeletes;

    protected $fillable = [
        'display_name',
        'professional_name',
        'bio',
        'primary_department_id',
        'primary_position_id',
        'skills',
        'experience_summary',
        'professional_email',
        'phone',
        'location',
        'portfolio_url',
        'website_url',
        'internal_notes',
    ];

    protected $casts = [
        'classification' => CrewClassification::class,
        'skills' => 'array',
        'metadata' => 'array',
        'archived_at' => 'datetime',
    ];

    public function workspaceMember(): BelongsTo
    {
        return $this->belongsTo(WorkspaceMember::class);
    }

    public function primaryDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'primary_department_id');
    }

    public function primaryPosition(): BelongsTo
    {
        return $this->belongsTo(CrewPosition::class, 'primary_position_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(CrewAssignment::class);
    }

    public function availability(): HasMany
    {
        return $this->hasMany(CrewAvailability::class);
    }

    public function rates(): HasMany
    {
        return $this->hasMany(CrewRate::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
