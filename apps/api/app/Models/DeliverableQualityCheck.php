<?php

namespace App\Models;

class DeliverableQualityCheck extends WorkspaceModel
{
    protected $table = 'deliverable_quality_checks';

    protected $casts = ['is_required' => 'boolean', 'checked_at' => 'datetime'];
}
