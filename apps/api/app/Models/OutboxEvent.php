<?php

namespace App\Models;

use App\Enums\EventStatus;
use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OutboxEvent extends Model
{
    use HasFactory;
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['event_type', 'schema_version', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'status' => EventStatus::class, 'available_at' => 'datetime', 'occurred_at' => 'datetime', 'published_at' => 'datetime', 'retry_count' => 'integer'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
