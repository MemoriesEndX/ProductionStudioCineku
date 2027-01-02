<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Deliverable extends WorkspaceModel
{
    protected $table = 'deliverables';

    protected $casts = [
        'spec_json' => 'array',
        'due_date' => 'date:Y-m-d',
        'archived_at' => 'datetime',
    ];

    public function checks(): HasMany
    {
        return $this->hasMany(DeliverableQualityCheck::class, 'deliverable_id')->orderBy('check_code');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(DeliverableDelivery::class, 'deliverable_id')->orderByDesc('delivered_at');
    }
}
