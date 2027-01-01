<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ContinuityNote extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['scene_id', 'shot_execution_id', 'category', 'body'];
}
