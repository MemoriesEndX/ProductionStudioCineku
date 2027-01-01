<?php

namespace App\Http\Controllers;

use App\Http\Requests\WorkspaceRequest;
use App\Models\Workspace;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use App\Services\WorkspaceProvisioning;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;

class WorkspaceController
{
    public function __construct(private TenantContext $context) {}

    public function index()
    {
        return ['data' => Workspace::where('status', 'active')->whereHas('members', fn ($q) => $q->where('user_id', auth()->id())->where('status', 'active'))->orderBy('name')->get(['id', 'name', 'slug'])];
    }

    public function create(WorkspaceRequest $r, WorkspaceProvisioning $service)
    {
        try {
            $w = $service->create($r->user(), $r->validated());
        } catch (UniqueConstraintViolationException) {
            abort(409);
        }
        $this->context->bind($w, $r->user()->id);
        session(['workspace' => $w->id]);

        return response()->json($this->show(), 201);
    }

    public function show()
    {
        $c = $this->context;
        $w = $c->workspace;

        return ['data' => $w->only(['id', 'name', 'description', 'slug', 'locale', 'timezone', 'default_currency']) +
        ['owner' => $w->owner_id === auth()->id(), 'membership_id' => $c->member->id, 'permissions' => $c->permissions($c->member), 'settings' => $w->settings?->only(['week_start', 'allow_invitations'])]];
    }

    public function select()
    {
        session(['workspace' => $this->context->workspace->id]);

        return $this->show();
    }

    public function update(WorkspaceRequest $r)
    {
        $w = $this->context->workspace;
        Gate::authorize('perform', [$w, 'workspace.update']);
        try {
            $w->update($r->safe()->except(['week_start', 'allow_invitations']));
        } catch (UniqueConstraintViolationException) {
            abort(409);
        }
        $w->settings()->updateOrCreate([], $r->safe()->only(['week_start', 'allow_invitations']));
        SecurityAudit::record($w, 'workspace.updated', $w->id);

        return $this->show();
    }
}
