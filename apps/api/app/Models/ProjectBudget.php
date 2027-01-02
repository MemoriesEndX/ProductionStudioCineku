<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectBudget extends WorkspaceModel
{
    protected $table = 'project_budgets';

    protected $fillable = ['currency'];

    public function versions(): HasMany
    {
        return $this->hasMany(BudgetVersion::class, 'project_budget_id')->orderByDesc('version_number');
    }

    public function categories(): HasMany
    {
        return $this->hasMany(BudgetCategory::class, 'project_id', 'project_id')->orderBy('sort_order')->orderBy('code');
    }
}
