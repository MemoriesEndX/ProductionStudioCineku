<?php

namespace Database\Factories;

use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use Illuminate\Database\Eloquent\Factories\Factory;

class WorkspaceInvitationFactory extends Factory
{
    protected $model = WorkspaceInvitation::class;

    public function definition(): array
    {
        return ['workspace_id' => Workspace::factory(), 'email' => fake()->safeEmail(), 'token_hash' => hash('sha256', random_bytes(32)), 'invited_by' => fn (array $a) => Workspace::findOrFail($a['workspace_id'])->owner_id, 'expires_at' => now()->addDay()];
    }

    public function inWorkspace(Workspace $workspace): static
    {
        return $this->state(['workspace_id' => $workspace->id]);
    }
}
