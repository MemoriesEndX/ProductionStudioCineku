<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SceneBreakdownElement extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['quantity', 'unit', 'is_required', 'notes'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'is_required' => 'boolean'];
    }

    public function scene(): BelongsTo
    {
        return $this->belongsTo(Scene::class);
    }

    public function element(): BelongsTo
    {
        return $this->belongsTo(BreakdownElement::class, 'element_id');
    }
}
