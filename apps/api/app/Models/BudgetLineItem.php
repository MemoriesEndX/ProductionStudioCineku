<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BudgetLineItem extends WorkspaceModel
{
    protected $table = 'budget_line_items';

    protected $fillable = [
        'cost_code', 'description', 'unit', 'custom_unit', 'quantity', 'unit_cost', 'notes', 'sort_order',
    ];

    protected $casts = [
        'quantity' => 'decimal:4',
        'unit_cost' => 'decimal:2',
        'estimated_amount' => 'decimal:2',
        'crew_rate_snapshot' => 'decimal:2',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(BudgetCategory::class, 'budget_category_id');
    }
}
