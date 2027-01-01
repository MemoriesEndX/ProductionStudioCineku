<?php

namespace App\Models;

use App\Enums\TagColor;
use App\Models\Concerns\InWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectTag extends Model
{
    use HasFactory;
    use HasUuids;
    use InWorkspace;

    protected $fillable = ['name', 'normalized_name', 'color'];

    protected function casts(): array
    {
        return [
            'color' => TagColor::class,
        ];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ProjectTagAssignment::class);
    }
}
