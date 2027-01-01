<?php

namespace Database\Factories;

use App\Models\OutboxEvent;
use App\Models\Project;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class OutboxEventFactory extends Factory
{
    protected $model = OutboxEvent::class;

    public function definition(): array
    {
        return ['workspace_id' => Workspace::factory(), 'event_id' => (string) Str::uuid7(), 'event_type' => 'project.created', 'project_id' => fn (array $a) => Project::factory()->create(['workspace_id' => $a['workspace_id']])->id, 'aggregate_id' => fn (array $a) => $a['project_id'], 'payload' => ['version' => 1]];
    }

    public function inWorkspace(Workspace $workspace): static
    {
        return $this->state(['workspace_id' => $workspace->id]);
    }
}
