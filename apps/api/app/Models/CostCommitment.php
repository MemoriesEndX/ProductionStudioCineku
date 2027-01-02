<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CostCommitment extends WorkspaceModel
{
    protected $table = 'cost_commitments';

    protected $fillable = ['description', 'vendor_name'];

    protected $casts = [
        'original_amount' => 'decimal:2',
        'consumed_amount' => 'decimal:2',
        'released_amount' => 'decimal:2',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(BudgetCategory::class, 'budget_category_id');
    }
}
