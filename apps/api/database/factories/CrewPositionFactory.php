<?php

namespace Database\Factories;

use App\Models\CrewPosition;
use App\Models\Department;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

class CrewPositionFactory extends Factory
{
    protected $model = CrewPosition::class;

    public function definition(): array
    {
        return ['workspace_id' => Workspace::factory(), 'name' => fake()->uuid(), 'department_id' => fn (array $a) => Department::factory()->create(['workspace_id' => $a['workspace_id']])->id];
    }

    public function inWorkspace(Workspace $workspace): static
    {
        return $this->state(['workspace_id' => $workspace->id]);
    }
}
