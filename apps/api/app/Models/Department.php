<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    use HasFactory;
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['name', 'code', 'description', 'color', 'sort_order'];

    protected $casts = [
        'sort_order' => 'integer',
        'is_template' => 'boolean',
        'archived_at' => 'datetime',
    ];

    public function positions(): HasMany
    {
        return $this->hasMany(CrewPosition::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(CrewAssignment::class);
    }
}
