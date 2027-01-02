<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExpenseRequest extends WorkspaceModel
{
    protected $table = 'expense_requests';

    protected $fillable = ['expense_date', 'description', 'notes', 'settlement_reference', 'settlement_date'];

    protected $casts = [
        'expense_date' => 'date:Y-m-d',
        'settlement_date' => 'date:Y-m-d',
        'amount' => 'decimal:2',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
        'recognized_at' => 'datetime',
        'archived_at' => 'datetime',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(BudgetCategory::class, 'budget_category_id');
    }

    public function commitment(): BelongsTo
    {
        return $this->belongsTo(CostCommitment::class, 'commitment_id');
    }

    public function lineItems(): HasMany
    {
        return $this->hasMany(ExpenseLineItem::class, 'expense_request_id');
    }

    public function reversals(): HasMany
    {
        return $this->hasMany(ExpenseReversal::class, 'expense_request_id')->orderBy('reversed_at');
    }
}
