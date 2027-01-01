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

    protected $fillable = ['name'];

    public function positions(): HasMany
    {
        return $this->hasMany(CrewPosition::class);
    }
}
