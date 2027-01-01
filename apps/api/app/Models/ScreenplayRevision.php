<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScreenplayRevision extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['label', 'notes'];

    protected function casts(): array
    {
        return [
            'revision_number' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    public function screenplay(): BelongsTo
    {
        return $this->belongsTo(Screenplay::class);
    }
}
