<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Database\Eloquent\Factories\Factory;

class WorkspaceMemberFactory extends Factory
{
    protected $model = WorkspaceMember::class;

    public function definition(): array
    {
        return ['workspace_id' => Workspace::factory(), 'user_id' => User::factory(), 'status' => 'active'];
    }

    public function inWorkspace(Workspace $workspace): static
    {
        return $this->state(['workspace_id' => $workspace->id]);
    }

    public function suspended(): static
    {
        return $this->state(['status' => 'suspended']);
    }

    public function active(): static
    {
        return $this->state(['status' => 'active']);
    }

    public function left(): static
    {
        return $this->state(['status' => 'left']);
    }
}
