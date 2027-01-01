<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

class RoleFactory extends Factory
{
    protected $model = Role::class;

    public function definition(): array
    {
        return ['workspace_id' => Workspace::factory(), 'code' => fake()->uuid(), 'name' => fake()->word()];
    }

    public function inWorkspace(Workspace $workspace): static
    {
        return $this->state(['workspace_id' => $workspace->id]);
    }
}
