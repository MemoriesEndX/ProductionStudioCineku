<?php

namespace App\Models;

class DeliverableDelivery extends WorkspaceModel
{
    public $timestamps = false;

    protected $table = 'deliverable_deliveries';

    protected $casts = ['delivered_at' => 'datetime', 'accepted_at' => 'datetime', 'created_at' => 'datetime'];
}
