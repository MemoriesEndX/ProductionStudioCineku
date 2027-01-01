<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductionLocation extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['name', 'description', 'address_text', 'int_ext', 'status', 'notes'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    public function scenes(): HasMany
    {
        return $this->hasMany(Scene::class, 'production_location_id');
    }
}
