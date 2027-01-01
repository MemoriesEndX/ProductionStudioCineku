<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ProductionIssue extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['task_id', 'category', 'severity', 'description', 'status', 'resolution_notes'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }
}
