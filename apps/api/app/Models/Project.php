<?php

namespace App\Models;

use App\Enums\ProjectStatus;
use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    use HasFactory;
    use HasUuids;
    use InWorkspace;
    use SoftDeletes;

    protected $fillable = ['title', 'slug', 'project_code', 'logline', 'synopsis', 'project_type', 'genre', 'priority', 'start_date', 'target_completion_date', 'estimated_budget', 'currency', 'metadata'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'target_completion_date' => 'date', 'estimated_budget' => 'decimal:2', 'archived_at' => 'datetime', 'metadata' => 'array', 'status' => ProjectStatus::class];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function settings(): HasOne
    {
        return $this->hasOne(ProjectSetting::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    public function phases(): HasMany
    {
        return $this->hasMany(ProductionPhase::class);
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(ProjectMilestone::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(ProjectStatusHistory::class);
    }

    public function tagAssignments(): HasMany
    {
        return $this->hasMany(ProjectTagAssignment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(OutboxEvent::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(ProjectTag::class, 'project_tag_assignments');
    }
}
