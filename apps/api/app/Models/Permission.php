<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Permission extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['code', 'name'];

    public function grants(): HasMany
    {
        return $this->hasMany(RolePermission::class);
    }
}
