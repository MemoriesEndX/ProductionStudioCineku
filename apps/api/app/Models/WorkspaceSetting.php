<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class WorkspaceSetting extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['week_start', 'allow_invitations'];

    protected function casts(): array
    {
        return ['allow_invitations' => 'boolean'];
    }
}
