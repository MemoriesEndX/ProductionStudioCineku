<?php

namespace Database\Factories;

use App\Models\ProjectTag;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProjectTagFactory extends Factory
{
    protected $model = ProjectTag::class;

    public function definition(): array
    {
        return ['workspace_id' => Workspace::factory(), 'name' => fake()->uuid()];
    }

    public function inWorkspace(Workspace $workspace): static
    {
        return $this->state(['workspace_id' => $workspace->id]);
    }
}
