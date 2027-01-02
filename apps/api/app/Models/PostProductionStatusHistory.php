<?php

namespace App\Models;

class PostProductionStatusHistory extends WorkspaceModel
{
    public $timestamps = false;

    protected $table = 'postproduction_status_histories';

    protected $casts = ['created_at' => 'datetime'];
}
