<?php

namespace App\Models;

class PostProductionReviewer extends WorkspaceModel
{
    protected $table = 'postproduction_reviewers';

    protected $casts = ['is_required' => 'boolean', 'decided_at' => 'datetime'];
}
