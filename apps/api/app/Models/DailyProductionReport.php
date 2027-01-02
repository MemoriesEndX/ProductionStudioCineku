<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class DailyProductionReport extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['notes'];

    protected function casts(): array
    {
        return [
            'revision_number' => 'integer',
            'snapshot_json' => 'array',
            'finalized_at' => 'datetime',
            'version' => 'integer',
        ];
    }
}
