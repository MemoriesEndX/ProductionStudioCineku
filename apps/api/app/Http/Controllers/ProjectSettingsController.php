<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesProject;
use App\Http\Requests\Projects\UpdateProjectSettingsRequest;
use App\Http\Resources\Projects\ProjectSettingResource;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ProjectSettingsController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c) {}

    public function show(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);

        $settings = $project->settings()->firstOrCreate([], [
            'workspace_id' => $this->c->workspace->id,
            'frame_rate' => 24,
            'aspect_ratio' => '16:9',
        ]);

        return new ProjectSettingResource($settings);
    }

    public function update(UpdateProjectSettingsRequest $r, string $workspace, string $projectId)
    {
        $settings = DB::transaction(function () use ($r, $projectId) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('update', $project);

            $settings = $project->settings()->updateOrCreate(
                [],
                ['workspace_id' => $this->c->workspace->id] + $r->validated(),
            );

            SecurityAudit::record(
                $this->c->workspace,
                'project.settings_updated',
                $project->id,
                [],
                [],
                ['entity_title' => $project->title],
            );

            return $settings;
        });

        return new ProjectSettingResource($settings);
    }
}
