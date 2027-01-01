<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BreakdownElement extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['category_id', 'department_id', 'name', 'description', 'default_unit', 'notes', 'status'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(BreakdownCategory::class, 'category_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function sceneAssociations(): HasMany
    {
        return $this->hasMany(SceneBreakdownElement::class, 'element_id');
    }
}
