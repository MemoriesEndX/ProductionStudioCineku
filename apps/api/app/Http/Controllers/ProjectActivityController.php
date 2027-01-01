<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesProject;
use App\Http\Resources\Projects\ProjectActivityResource;
use App\Http\Resources\Projects\ProjectStatusHistoryResource;
use App\Models\ActivityLog;
use App\Services\TenantContext;
use Illuminate\Support\Facades\Gate;

class ProjectActivityController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c) {}

    public function history(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);

        return ProjectStatusHistoryResource::collection(
            $project->histories()->with('actor:id,name')->paginate(25)
        );
    }

    public function activity(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('viewActivity', $project);

        $logs = ActivityLog::forWorkspace($this->c->workspace->id)
            ->where('entity_id', $project->id)
            ->with('actor:id,name')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(25);

        return ProjectActivityResource::collection($logs);
    }
}
