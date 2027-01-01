<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProjectMilestoneFactory extends Factory
{
    protected $model = ProjectMilestone::class;

    public function definition(): array
    {
        return ['workspace_id' => Workspace::factory(), 'project_id' => fn (array $a) => Project::factory()->create(['workspace_id' => $a['workspace_id']])->id, 'title' => fake()->sentence(), 'due_date' => now()->addWeek()];
    }

    public function inWorkspace(Workspace $workspace): static
    {
        return $this->state(['workspace_id' => $workspace->id]);
    }
}
