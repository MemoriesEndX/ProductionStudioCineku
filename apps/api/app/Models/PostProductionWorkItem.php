<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PostProductionWorkItem extends WorkspaceModel
{
    protected $table = 'postproduction_work_items';

    protected $casts = [
        'is_picture_lock' => 'boolean',
        'picture_locked_at' => 'datetime',
        'due_date' => 'date:Y-m-d',
        'archived_at' => 'datetime',
    ];

    public function stage(): BelongsTo
    {
        return $this->belongsTo(PostProductionStage::class, 'stage_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(PostProductionVersion::class, 'work_item_id')->orderByDesc('version_number');
    }

    public function reviewRounds(): HasMany
    {
        return $this->hasMany(PostProductionReviewRound::class, 'work_item_id')->orderByDesc('opened_at');
    }
}
