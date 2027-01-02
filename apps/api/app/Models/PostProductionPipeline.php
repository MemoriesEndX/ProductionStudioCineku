<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class PostProductionPipeline extends WorkspaceModel
{
    protected $table = 'postproduction_pipelines';

    public function stages(): HasMany
    {
        return $this->hasMany(PostProductionStage::class, 'pipeline_id')->orderBy('sort_order');
    }
}
