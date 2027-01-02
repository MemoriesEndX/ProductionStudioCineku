<?php

namespace App\Models;

class BudgetCategory extends WorkspaceModel
{
    protected $table = 'budget_categories';

    protected $fillable = ['code', 'name', 'sort_order'];

    protected $casts = ['archived_at' => 'datetime'];
}
