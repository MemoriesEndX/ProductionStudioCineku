<?php

namespace App\Http\Controllers;

use App\Http\Resources\Crew\CrewPositionResource;
use App\Models\CrewPosition;
use App\Models\Department;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class CrewPositionController
{
    public function __construct(private TenantContext $c) {}

    public function index(Request $r)
    {
        $w = $this->c->workspace;
        Gate::authorize('perform', [$w, 'crew.view']);

        $departmentId = $r->query('department_id');
        $includeArchived = filter_var($r->query('archived', false), FILTER_VALIDATE_BOOLEAN);

        $query = CrewPosition::forWorkspace($w->id)
            ->with('department:id,name,color')
            ->orderBy('name');

        if (! $includeArchived) {
            $query->whereNull('archived_at');
        }
        if (is_string($departmentId) && Str::isUuid($departmentId)) {
            $query->where('department_id', $departmentId);
        }

        return CrewPositionResource::collection($query->get());
    }

    public function store(Request $r)
    {
        $data = $r->validate([
            'department_id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'min:1', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $position = DB::transaction(function () use ($data) {
                Gate::authorize('perform', [$this->c->workspace, 'crew.manage']);
                $department = Department::forWorkspace($this->c->workspace->id)
                    ->whereNull('archived_at')
                    ->find($data['department_id']);
                abort_if($department === null, 422, 'Selected department does not exist or is archived.');

                $name = trim($data['name']);
                $code = Str::slug($name) ?: 'pos-'.Str::uuid7()->toString();

                $position = new CrewPosition;
                $position->forceFill([
                    'workspace_id' => $this->c->workspace->id,
                    'department_id' => $department->id,
                    'name' => $name,
                    'code' => $code,
                    'description' => $data['description'] ?? null,
                    'is_template' => false,
                ])->save();

                SecurityAudit::record(
                    $this->c->workspace,
                    'position.created',
                    $position->id,
                    [],
                    ['title' => $position->name],
                    ['entity_title' => $position->name],
                );

                return $position->load('department:id,name,color');
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'A position with this name or code already exists in this department.');
        }

        return (new CrewPositionResource($position))->response()->setStatusCode(201);
    }

    public function update(Request $r, string $workspace, string $positionId)
    {
        abort_unless(Str::isUuid($positionId), 404);
        $data = $r->validate([
            'name' => ['sometimes', 'required', 'string', 'min:1', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $position = DB::transaction(function () use ($positionId, $data) {
                Gate::authorize('perform', [$this->c->workspace, 'crew.manage']);
                $position = CrewPosition::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($positionId);
                abort_if($position->archived_at !== null, 409, 'Archived positions cannot be modified.');

                if (isset($data['name'])) {
                    $data['name'] = trim($data['name']);
                    $data['code'] = Str::slug($data['name']) ?: $position->code;
                }
                $position->fill($data)->save();

                SecurityAudit::record(
                    $this->c->workspace,
                    'position.updated',
                    $position->id,
                    [],
                    ['title' => $position->name],
                    ['entity_title' => $position->name],
                );

                return $position->fresh(['department:id,name,color']);
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'A position with this name or code already exists in this department.');
        }

        return new CrewPositionResource($position);
    }

    public function archive(string $workspace, string $positionId)
    {
        abort_unless(Str::isUuid($positionId), 404);
        $position = DB::transaction(function () use ($positionId) {
            Gate::authorize('perform', [$this->c->workspace, 'crew.manage']);
            $position = CrewPosition::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($positionId);
            abort_if($position->archived_at !== null, 409, 'Position is already archived.');

            $position->forceFill(['archived_at' => now(), 'archived_by' => auth()->id()])->save();

            SecurityAudit::record(
                $this->c->workspace,
                'position.archived',
                $position->id,
                [],
                ['status' => 'archived'],
                ['entity_title' => $position->name],
            );

            return $position->fresh(['department:id,name,color']);
        });

        return new CrewPositionResource($position);
    }

    public function restore(string $workspace, string $positionId)
    {
        abort_unless(Str::isUuid($positionId), 404);
        $position = DB::transaction(function () use ($positionId) {
            Gate::authorize('perform', [$this->c->workspace, 'crew.manage']);
            $position = CrewPosition::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($positionId);
            abort_if($position->archived_at === null, 409, 'Position is not archived.');

            $position->forceFill(['archived_at' => null, 'archived_by' => null])->save();

            SecurityAudit::record(
                $this->c->workspace,
                'position.restored',
                $position->id,
                ['status' => 'archived'],
                ['status' => 'active'],
                ['entity_title' => $position->name],
            );

            return $position->fresh(['department:id,name,color']);
        });

        return new CrewPositionResource($position);
    }
}
