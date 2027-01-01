<?php

namespace App\Http\Controllers;

use App\Enums\ProjectResponsibility;
use App\Http\Controllers\Concerns\ResolvesProject;
use App\Http\Resources\Projects\ProjectMemberResource;
use App\Models\ProjectMember;
use App\Models\WorkspaceMember;
use App\Services\OutboxService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProjectMemberController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c) {}

    public function index(Request $r, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);

        $search = $r->query('search');
        $query = $project->members()
            ->with(['member.user:id,name,email', 'member.roles:id,code,name'])
            ->orderBy('joined_at');

        if (is_string($search) && trim($search) !== '') {
            $term = '%'.addcslashes(trim($search), '%_\\').'%';
            $query->whereHas('member.user', fn ($q) => $q->where('name', 'ilike', $term)->orWhere('email', 'ilike', $term));
        }

        return ProjectMemberResource::collection($query->paginate(25));
    }

    public function candidates(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('update', $project);

        $assignedIds = $project->members()->pluck('workspace_member_id')->all();
        $candidates = WorkspaceMember::forWorkspace($this->c->workspace->id)
            ->where('status', 'active')
            ->whereNotIn('id', $assignedIds)
            ->with(['user:id,name,email', 'roles:id,code,name'])
            ->orderBy('id')
            ->limit(100)
            ->get();

        return [
            'data' => $candidates->map(fn (WorkspaceMember $m) => [
                'workspace_member_id' => $m->id,
                'user_id' => $m->user_id,
                'name' => $m->user?->name,
                'email' => $m->user?->email,
                'roles' => $m->roles->map(fn ($r) => ['code' => $r->code, 'name' => $r->name])->values(),
            ]),
        ];
    }

    public function store(Request $r, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('update', $project);

        $data = $r->validate([
            'workspace_member_id' => ['required', 'uuid'],
            'responsibility' => ['required', 'string', Rule::enum(ProjectResponsibility::class)],
        ]);

        $workspaceMember = WorkspaceMember::forWorkspace($this->c->workspace->id)
            ->where('id', $data['workspace_member_id'])
            ->where('status', 'active')
            ->first();

        abort_if($workspaceMember === null, 422, 'Selected member is not an active member of this workspace.');

        try {
            $pm = DB::transaction(function () use ($projectId, $workspaceMember, $data) {
                $project = $this->resolveProject($this->c, $projectId, true);
                Gate::authorize('update', $project);

                $pm = new ProjectMember;
                $pm->forceFill([
                    'workspace_id' => $this->c->workspace->id,
                    'project_id' => $project->id,
                    'workspace_member_id' => $workspaceMember->id,
                    'responsibility' => $data['responsibility'],
                    'joined_at' => now(),
                ])->save();

                SecurityAudit::record(
                    $this->c->workspace,
                    'project.member_assigned',
                    $project->id,
                    [],
                    ['responsibility' => $data['responsibility']],
                    ['entity_title' => $workspaceMember->user?->name ?? $project->title],
                );

                OutboxService::record(
                    $this->c->workspace,
                    'project.member_assigned',
                    $project->id,
                    [
                        'project_id' => $project->id,
                        'project_member_id' => $pm->id,
                        'workspace_member_id' => $workspaceMember->id,
                        'responsibility' => $data['responsibility'],
                    ],
                    $project->id,
                );

                return $pm;
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Member is already assigned to this project.');
        }

        return (new ProjectMemberResource($pm->load(['member.user:id,name,email', 'member.roles:id,code,name'])))
            ->response()
            ->setStatusCode(201);
    }

    public function update(Request $r, string $workspace, string $projectId, string $memberId)
    {
        abort_unless(Str::isUuid($memberId), 404);
        $data = $r->validate([
            'responsibility' => ['required', 'string', Rule::enum(ProjectResponsibility::class)],
        ]);

        $pm = DB::transaction(function () use ($projectId, $memberId, $data) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('update', $project);

            $pm = $project->members()->lockForUpdate()->findOrFail($memberId);
            $prev = $pm->responsibility?->value ?? $pm->responsibility;
            $pm->forceFill(['responsibility' => $data['responsibility']])->save();

            SecurityAudit::record(
                $this->c->workspace,
                'project.member_updated',
                $project->id,
                ['responsibility' => $prev],
                ['responsibility' => $data['responsibility']],
                ['entity_title' => $pm->member?->user?->name ?? $project->title],
            );

            return $pm;
        });

        return new ProjectMemberResource($pm->load(['member.user:id,name,email', 'member.roles:id,code,name']));
    }

    public function destroy(string $workspace, string $projectId, string $memberId)
    {
        abort_unless(Str::isUuid($memberId), 404);

        DB::transaction(function () use ($projectId, $memberId) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('update', $project);

            $pm = $project->members()->with('member.user')->lockForUpdate()->findOrFail($memberId);
            $userName = $pm->member?->user?->name ?? $project->title;
            $workspaceMemberId = $pm->workspace_member_id;

            $pm->delete();

            SecurityAudit::record(
                $this->c->workspace,
                'project.member_removed',
                $project->id,
                ['responsibility' => $pm->responsibility?->value ?? $pm->responsibility],
                [],
                ['entity_title' => $userName],
            );

            OutboxService::record(
                $this->c->workspace,
                'project.member_removed',
                $project->id,
                [
                    'project_id' => $project->id,
                    'workspace_member_id' => $workspaceMemberId,
                ],
                $project->id,
            );
        });

        return response()->noContent();
    }
}
