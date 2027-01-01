<?php

namespace App\Http\Middleware;

use App\Models\Workspace;
use App\Services\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ResolveWorkspace
{
    public function handle($r, $next)
    {
        $id = $r->route('workspace');
        abort_unless(Str::isUuid($id), 404);

        return DB::transaction(function () use ($id, $r, $next) {
            $query = Workspace::whereKey($id)->where('status', 'active');
            $w = ($r->isMethodSafe() ? $query->sharedLock() : $query->lockForUpdate())->firstOrFail();
            app(TenantContext::class)->bind($w, $r->user()->id);
            Gate::authorize('perform', [$w, 'workspace.view']);

            return $next($r);
        });
    }
}
