<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class BudgetVersion extends WorkspaceModel
{
    protected $table = 'budget_versions';

    protected $fillable = ['title', 'amendment_reason'];

    protected $casts = [
        'total_amount' => 'decimal:2',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(BudgetLineItem::class, 'budget_version_id')->orderBy('sort_order')->orderBy('cost_code');
    }
}
