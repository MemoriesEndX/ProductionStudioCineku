<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CallSheetRevision extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'revision_number' => 'integer',
            'snapshot_json' => 'array',
            'published_at' => 'datetime',
        ];
    }

    public function callSheet(): BelongsTo
    {
        return $this->belongsTo(CallSheet::class, 'call_sheet_id');
    }
}
