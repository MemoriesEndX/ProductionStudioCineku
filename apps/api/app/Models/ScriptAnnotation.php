<?php

namespace App\Models;

use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScriptAnnotation extends Model
{
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['selected_text', 'start_offset', 'end_offset', 'is_stale'];

    protected function casts(): array
    {
        return ['start_offset' => 'integer', 'end_offset' => 'integer', 'is_stale' => 'boolean'];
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
