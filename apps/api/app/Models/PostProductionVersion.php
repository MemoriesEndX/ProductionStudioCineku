<?php

namespace App\Models;

class PostProductionVersion extends WorkspaceModel
{
    public $timestamps = false;

    protected $table = 'postproduction_versions';

    protected $casts = [
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'created_at' => 'datetime',
    ];
}
