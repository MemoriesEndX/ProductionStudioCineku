<?php

namespace App\Http\Controllers;

use App\Enums\CrewClassification;
use App\Http\Resources\Crew\CrewAssignmentResource;
use App\Http\Resources\Crew\CrewProfileResource;
use App\Models\CrewProfile;
use App\Models\Department;
use App\Models\WorkspaceMember;
use App\Services\Crew\CrewService;
use App\Services\OutboxService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CrewController
{
    public function __construct(private TenantContext $c) {}

    private function resolveCrew(string $crewId, bool $lock = false): CrewProfile
    {
        abort_unless(Str::isUuid($crewId), 404);
        $query = CrewProfile::forWorkspace($this->c->workspace->id);
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->findOrFail($crewId);
    }

    public function index(Request $r)
    {
        $w = $this->c->workspace;
        Gate::authorize('perform', [$w, 'crew.view']);

        $validated = $r->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'department_id' => ['nullable', 'uuid'],
            'position_id' => ['nullable', 'uuid'],
            'classification' => ['nullable', 'string', Rule::enum(CrewClassification::class)],
            'archived' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'string', Rule::in(['display_name', 'created_at', 'updated_at'])],
            'direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $canViewContacts = in_array('crew.contacts.view', $this->c->permissions($this->c->member), true);

        $query = CrewProfile::forWorkspace($w->id);
        if (! empty($validated['archived'])) {
            $query->whereNotNull('archived_at');
        } else {
            $query->whereNull('archived_at');
        }

        if (! empty($validated['search'])) {
            $term = '%'.addcslashes(trim($validated['search']), '%_\\').'%';
            $query->where(function (Builder $q) use ($term, $canViewContacts) {
                $q->where('display_name', 'ilike', $term)
                    ->orWhere('professional_name', 'ilike', $term)
                    ->orWhere('location', 'ilike', $term);
                if ($canViewContacts) {
                    $q->orWhere('professional_email', 'ilike', $term);
                }
            });
        }

        if (! empty($validated['department_id'])) {
            $query->where('primary_department_id', $validated['department_id']);
        }
        if (! empty($validated['position_id'])) {
            $query->where('primary_position_id', $validated['position_id']);
        }
        if (! empty($validated['classification'])) {
            $query->where('classification', $validated['classification']);
        }

        $sort = $validated['sort'] ?? 'display_name';
        $direction = $validated['direction'] ?? ($sort === 'display_name' ? 'asc' : 'desc');

        $rows = $query
            ->with(['primaryDepartment', 'primaryPosition', 'workspaceMember.user:id,name'])
            ->withCount('assignments')
            ->orderBy($sort, $direction)
            ->orderBy('id', 'asc')
            ->paginate((int) ($validated['per_page'] ?? 15));

        return CrewProfileResource::collection($rows);
    }

    public function summary()
    {
        $w = $this->c->workspace;
        Gate::authorize('perform', [$w, 'crew.view']);

        $activeCrewCount = CrewProfile::forWorkspace($w->id)->whereNull('archived_at')->count();
        $internalCount = CrewProfile::forWorkspace($w->id)->whereNull('archived_at')->where('classification', CrewClassification::INTERNAL->value)->count();
        $externalCount = $activeCrewCount - $internalCount;
        $departmentCount = Department::forWorkspace($w->id)->whereNull('archived_at')->count();

        return [
            'data' => [
                'active_crew_count' => $activeCrewCount,
                'internal_count' => $internalCount,
                'external_count' => $externalCount,
                'department_count' => $departmentCount,
            ],
        ];
    }

    public function candidates()
    {
        $w = $this->c->workspace;
        Gate::authorize('perform', [$w, 'crew.manage']);

        $linkedMemberIds = CrewProfile::forWorkspace($w->id)
            ->whereNull('archived_at')
            ->whereNotNull('workspace_member_id')
            ->pluck('workspace_member_id')
            ->all();

        $members = WorkspaceMember::forWorkspace($w->id)
            ->where('status', 'active')
            ->whereNotIn('id', $linkedMemberIds)
            ->with('user:id,name,email')
            ->orderBy('id')
            ->limit(100)
            ->get();

        return [
            'data' => $members->map(fn (WorkspaceMember $m) => [
                'workspace_member_id' => $m->id,
                'user_id' => $m->user_id,
                'name' => $m->user?->name,
                'email' => $m->user?->email,
            ]),
        ];
    }

    public function store(Request $r, CrewService $service)
    {
        $w = $this->c->workspace;
        Gate::authorize('perform', [$w, 'crew.manage']);

        $data = $r->validate([
            'classification' => ['required', 'string', Rule::enum(CrewClassification::class)],
            'workspace_member_id' => ['nullable', 'uuid'],
            'display_name' => ['required', 'string', 'min:1', 'max:120'],
            'professional_name' => ['nullable', 'string', 'max:120'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'primary_department_id' => ['nullable', 'uuid'],
            'primary_position_id' => ['nullable', 'uuid'],
            'skills' => ['nullable', 'array', 'max:25'],
            'skills.*' => ['string', 'max:60'],
            'experience_summary' => ['nullable', 'string', 'max:1000'],
            'professional_email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'location' => ['nullable', 'string', 'max:120'],
            'portfolio_url' => ['nullable', 'url:http,https', 'max:500'],
            'website_url' => ['nullable', 'url:http,https', 'max:500'],
            'internal_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if (! in_array('crew.contacts.view', $this->c->permissions($this->c->member), true)) {
            unset($data['professional_email'], $data['phone'], $data['internal_notes']);
        }

        $idempotencyKey = $r->header('Idempotency-Key');
        if ($idempotencyKey !== null) {
            $idempotencyKey = trim($idempotencyKey);
            abort_if(strlen($idempotencyKey) > 128, 422, 'Idempotency-Key exceeds 128 characters.');
        }

        try {
            $result = $service->createProfile($w, $r->user(), $data, $idempotencyKey ?: null);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'A conflicting crew profile or idempotency key already exists.');
        }

        return (new CrewProfileResource($result['crew']->loadCount('assignments')))
            ->response()
            ->setStatusCode($result['created'] ? 201 : 200);
    }

    public function show(string $workspace, string $crewId)
    {
        Gate::authorize('perform', [$this->c->workspace, 'crew.view']);
        $crew = $this->resolveCrew($crewId)
            ->load(['primaryDepartment', 'primaryPosition', 'workspaceMember.user:id,name'])
            ->loadCount('assignments');

        $memberId = $this->c->member->id;
        $isOwner = $this->c->workspace->owner_id === auth()->id();

        $assignments = $crew->assignments()
            ->with(['project:id,title,project_code,visibility', 'project.members:id,project_id,workspace_member_id', 'department', 'position'])
            ->orderByDesc('created_at')
            ->limit(25)
            ->get()
            ->filter(fn ($a) => $a->project && (
                $isOwner
                || $a->project->visibility?->value !== 'restricted'
                || $a->project->members->contains('workspace_member_id', $memberId)
            ))
            ->values();

        return [
            'data' => array_merge(
                (new CrewProfileResource($crew))->resolve(),
                ['assignments' => CrewAssignmentResource::collection($assignments)->resolve()],
            ),
        ];
    }

    public function update(Request $r, CrewService $service, string $workspace, string $crewId)
    {
        $data = $r->validate([
            'display_name' => ['sometimes', 'required', 'string', 'min:1', 'max:120'],
            'professional_name' => ['nullable', 'string', 'max:120'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'primary_department_id' => ['nullable', 'uuid'],
            'primary_position_id' => ['nullable', 'uuid'],
            'skills' => ['nullable', 'array', 'max:25'],
            'skills.*' => ['string', 'max:60'],
            'experience_summary' => ['nullable', 'string', 'max:1000'],
            'professional_email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'location' => ['nullable', 'string', 'max:120'],
            'portfolio_url' => ['nullable', 'url:http,https', 'max:500'],
            'website_url' => ['nullable', 'url:http,https', 'max:500'],
            'internal_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $crew = DB::transaction(function () use ($service, $crewId, $data) {
            Gate::authorize('perform', [$this->c->workspace, 'crew.manage']);
            $crew = $this->resolveCrew($crewId, true);
            abort_if($crew->archived_at !== null, 409, 'Archived crew profiles cannot be modified.');

            $deptId = array_key_exists('primary_department_id', $data) ? $data['primary_department_id'] : $crew->primary_department_id;
            $posId = array_key_exists('primary_position_id', $data) ? $data['primary_position_id'] : $crew->primary_position_id;
            $service->validateDepartmentAndPosition($this->c->workspace, $deptId, $posId);

            if (array_key_exists('skills', $data)) {
                $data['skills'] = array_values(array_unique(array_filter(array_map('trim', $data['skills'] ?? []))));
            }
            if (! in_array('crew.contacts.view', $this->c->permissions($this->c->member), true)) {
                unset($data['professional_email'], $data['phone'], $data['internal_notes']);
            }

            $crew->fill($data);
            if ($crew->isDirty()) {
                $crew->save();
                SecurityAudit::record(
                    $this->c->workspace,
                    'crew.updated',
                    $crew->id,
                    [],
                    ['title' => $crew->display_name],
                    ['entity_title' => $crew->display_name],
                );
                OutboxService::record(
                    $this->c->workspace,
                    'crew.updated',
                    $crew->id,
                    ['crew_profile_id' => $crew->id],
                );
            }

            return $crew->fresh(['primaryDepartment', 'primaryPosition', 'workspaceMember.user:id,name']);
        });

        return new CrewProfileResource($crew->loadCount('assignments'));
    }

    public function archive(string $workspace, string $crewId)
    {
        $crew = DB::transaction(function () use ($crewId) {
            Gate::authorize('perform', [$this->c->workspace, 'crew.manage']);
            $crew = $this->resolveCrew($crewId, true);
            abort_if($crew->archived_at !== null, 409, 'Crew profile is already archived.');

            $crew->forceFill([
                'archived_at' => now(),
                'archived_by' => auth()->id(),
            ])->save();

            SecurityAudit::record(
                $this->c->workspace,
                'crew.archived',
                $crew->id,
                [],
                ['status' => 'archived'],
                ['entity_title' => $crew->display_name],
            );
            OutboxService::record(
                $this->c->workspace,
                'crew.archived',
                $crew->id,
                ['crew_profile_id' => $crew->id],
            );

            return $crew->fresh(['primaryDepartment', 'primaryPosition']);
        });

        return new CrewProfileResource($crew->loadCount('assignments'));
    }

    public function restore(string $workspace, string $crewId)
    {
        $crew = DB::transaction(function () use ($crewId) {
            Gate::authorize('perform', [$this->c->workspace, 'crew.manage']);
            $crew = $this->resolveCrew($crewId, true);
            abort_if($crew->archived_at === null, 409, 'Crew profile is not archived.');

            if ($crew->workspace_member_id !== null) {
                $conflict = CrewProfile::forWorkspace($this->c->workspace->id)
                    ->where('workspace_member_id', $crew->workspace_member_id)
                    ->where('id', '!=', $crew->id)
                    ->whereNull('archived_at')
                    ->exists();
                abort_if($conflict, 409, 'Another active crew profile is already linked to this workspace member.');
            }

            $crew->forceFill([
                'archived_at' => null,
                'archived_by' => null,
            ])->save();

            SecurityAudit::record(
                $this->c->workspace,
                'crew.restored',
                $crew->id,
                ['status' => 'archived'],
                ['status' => 'active'],
                ['entity_title' => $crew->display_name],
            );

            return $crew->fresh(['primaryDepartment', 'primaryPosition']);
        });

        return new CrewProfileResource($crew->loadCount('assignments'));
    }
}
