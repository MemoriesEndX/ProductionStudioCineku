<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class PostProductionReviewRound extends WorkspaceModel
{
    protected $table = 'postproduction_review_rounds';

    protected $casts = ['opened_at' => 'datetime', 'closed_at' => 'datetime'];

    public function reviewers(): HasMany
    {
        return $this->hasMany(PostProductionReviewer::class, 'review_round_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(PostProductionReviewComment::class, 'review_round_id')->orderBy('frame_position')->orderBy('created_at');
    }
}
