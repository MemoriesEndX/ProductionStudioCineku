<?php

namespace App\Models;

class PettyCashTransaction extends WorkspaceModel
{
    public $timestamps = false;

    protected $table = 'petty_cash_transactions';

    protected $casts = [
        'amount' => 'decimal:2',
        'balance_after' => 'decimal:2',
        'occurred_at' => 'datetime',
        'created_at' => 'datetime',
    ];
}
