<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectSetting extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['frame_rate', 'aspect_ratio'];

    protected function casts(): array
    {
        return ['frame_rate' => 'decimal:3'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
