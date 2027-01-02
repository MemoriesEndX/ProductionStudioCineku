<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class DerivedStorageReservation extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $guarded = ['id', 'workspace_id', 'project_id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return [
            'reserved_bytes' => 'integer',
            'committed_bytes' => 'integer',
            'expires_at' => 'datetime',
            'committed_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }
}
