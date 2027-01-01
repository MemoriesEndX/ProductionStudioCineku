<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShootingUnit extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['name', 'code', 'unit_type', 'description', 'sort_order'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'archived_at' => 'datetime'];
    }

    public function days(): HasMany
    {
        return $this->hasMany(ShootingDay::class, 'shooting_unit_id');
    }
}
