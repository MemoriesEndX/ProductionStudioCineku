<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class TaskLabel extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['name', 'color', 'description'];

    protected $casts = ['archived_at' => 'datetime'];
}
