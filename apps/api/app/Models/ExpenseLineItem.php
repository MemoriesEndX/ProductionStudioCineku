<?php

namespace App\Models;

class ExpenseLineItem extends WorkspaceModel
{
    public $timestamps = false;

    protected $table = 'expense_line_items';

    protected $fillable = ['description', 'quantity', 'unit_cost'];

    protected $casts = [
        'quantity' => 'decimal:4',
        'unit_cost' => 'decimal:2',
        'amount' => 'decimal:2',
        'created_at' => 'datetime',
    ];
}
