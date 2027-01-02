<?php

namespace App\Models;

class ExpenseReversal extends WorkspaceModel
{
    public $timestamps = false;

    protected $table = 'expense_reversals';

    protected $fillable = ['amount', 'reason'];

    protected $casts = [
        'amount' => 'decimal:2',
        'commitment_restored' => 'boolean',
        'reversed_at' => 'datetime',
        'created_at' => 'datetime',
    ];
}
