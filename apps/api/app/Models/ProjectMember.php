<?php

namespace App\Models;

use App\Enums\ProjectResponsibility;
use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectMember extends Model
{
    use HasFactory;
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['joined_at', 'responsibility'];

    protected function casts(): array
    {
        return [
            'joined_at' => 'datetime',
            'responsibility' => ProjectResponsibility::class,
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(WorkspaceMember::class, 'workspace_member_id');
    }
}
