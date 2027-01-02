<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class PettyCashFund extends WorkspaceModel
{
    protected $table = 'petty_cash_funds';

    protected $fillable = ['name', 'code'];

    protected $casts = [
        'opening_balance' => 'decimal:2',
        'current_balance' => 'decimal:2',
        'reconciled_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function transactions(): HasMany
    {
        return $this->hasMany(PettyCashTransaction::class, 'petty_cash_fund_id')->orderByDesc('occurred_at');
    }
}
