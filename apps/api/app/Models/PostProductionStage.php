<?php

namespace App\Models;

class PostProductionStage extends WorkspaceModel
{
    protected $table = 'postproduction_stages';

    protected $fillable = ['code', 'name', 'description', 'sort_order', 'is_required'];

    protected $casts = ['is_required' => 'boolean', 'archived_at' => 'datetime'];
}
