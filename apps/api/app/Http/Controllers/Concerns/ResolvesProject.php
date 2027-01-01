<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Project;
use App\Services\TenantContext;
use Illuminate\Support\Str;

trait ResolvesProject
{
    protected function resolveProject(TenantContext $context, string $projectId, bool $lock = false): Project
    {
        abort_unless(Str::isUuid($projectId), 404);

        $query = Project::forWorkspace($context->workspace->id);
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->findOrFail($projectId);
    }
}
