<?php

namespace App\Models;

class PostProductionHandoff extends WorkspaceModel
{
    protected $table = 'postproduction_handoffs';

    protected $casts = [
        'snapshot_json' => 'array',
        'submitted_at' => 'datetime',
        'accepted_at' => 'datetime',
    ];
}
