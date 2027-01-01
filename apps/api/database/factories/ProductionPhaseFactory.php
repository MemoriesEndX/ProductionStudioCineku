<?php

namespace Database\Factories;

use App\Models\ProductionPhase;
use App\Models\Project;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProductionPhaseFactory extends Factory
{
    protected $model = ProductionPhase::class;

    public function definition(): array
    {
        return ['workspace_id' => Workspace::factory(), 'project_id' => fn (array $a) => Project::factory()->create(['workspace_id' => $a['workspace_id']])->id, 'code' => 'development'];
    }

    public function inWorkspace(Workspace $workspace): static
    {
        return $this->state(['workspace_id' => $workspace->id]);
    }
}
