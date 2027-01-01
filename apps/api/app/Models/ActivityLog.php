<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use App\Models\Concerns\SafeChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    use HasUuids;
    use InWorkspace;
    use SafeChanges;

    protected $fillable = ['action', 'entity_type', 'entity_id', 'previous_values', 'new_values', 'metadata'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
