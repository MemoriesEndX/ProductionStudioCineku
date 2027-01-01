<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProjectMemberFactory extends Factory
{
    protected $model = ProjectMember::class;

    public function definition(): array
    {
        return ['workspace_id' => Workspace::factory(), 'project_id' => fn (array $a) => Project::factory()->create(['workspace_id' => $a['workspace_id']])->id, 'workspace_member_id' => fn (array $a) => WorkspaceMember::factory()->create(['workspace_id' => $a['workspace_id']])->id];
    }

    public function inWorkspace(Workspace $workspace): static
    {
        return $this->state(['workspace_id' => $workspace->id]);
    }
}
