<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProjectFactory extends Factory
{
    protected $model = Project::class;

    public function definition(): array
    {
        return ['workspace_id' => Workspace::factory(), 'created_by' => fn (array $a) => Workspace::findOrFail($a['workspace_id'])->owner_id, 'slug' => fake()->uuid(), 'project_code' => fake()->uuid(), 'title' => fake()->sentence(), 'status' => 'draft'];
    }

    public function inWorkspace(Workspace $workspace): static
    {
        return $this->state(['workspace_id' => $workspace->id]);
    }

    public function active(): static
    {
        return $this->state(['status' => 'active']);
    }

    public function completed(): static
    {
        return $this->state(['status' => 'completed']);
    }

    public function archived(): static
    {
        return $this->state(['status' => 'archived', 'archived_at' => now()]);
    }
}
