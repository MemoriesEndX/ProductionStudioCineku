<?php

namespace App\Http\Controllers;

use App\Enums\TagColor;
use App\Http\Resources\Crew\DepartmentResource;
use App\Models\Department;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DepartmentController
{
    public function __construct(private TenantContext $c) {}

    public function index(Request $r)
    {
        $w = $this->c->workspace;
        Gate::authorize('perform', [$w, 'crew.view']);

        $includeArchived = filter_var($r->query('archived', false), FILTER_VALIDATE_BOOLEAN);

        $query = Department::forWorkspace($w->id)
            ->withCount('positions')
            ->orderBy('sort_order')
            ->orderBy('name');

        if (! $includeArchived) {
            $query->whereNull('archived_at');
        }

        return DepartmentResource::collection($query->get());
    }

    public function store(Request $r)
    {
        $data = $r->validate([
            'name' => ['required', 'string', 'min:1', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'color' => ['nullable', 'string', Rule::enum(TagColor::class)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        try {
            $department = DB::transaction(function () use ($data) {
                Gate::authorize('perform', [$this->c->workspace, 'crew.manage']);
                $name = trim($data['name']);
                $code = Str::slug($name) ?: 'dept-'.Str::uuid7()->toString();

                $department = new Department;
                $department->forceFill([
                    'workspace_id' => $this->c->workspace->id,
                    'name' => $name,
                    'code' => $code,
                    'description' => $data['description'] ?? null,
                    'color' => $data['color'] ?? TagColor::SLATE->value,
                    'sort_order' => $data['sort_order'] ?? 0,
                    'is_template' => false,
                ])->save();

                SecurityAudit::record(
                    $this->c->workspace,
                    'department.created',
                    $department->id,
                    [],
                    ['title' => $department->name],
                    ['entity_title' => $department->name],
                );

                return $department;
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'A department with this name or code already exists.');
        }

        return (new DepartmentResource($department->loadCount('positions')))
            ->response()
            ->setStatusCode(201);
    }

    public function update(Request $r, string $workspace, string $departmentId)
    {
        abort_unless(Str::isUuid($departmentId), 404);
        $data = $r->validate([
            'name' => ['sometimes', 'required', 'string', 'min:1', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'color' => ['sometimes', 'required', 'string', Rule::enum(TagColor::class)],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:1000'],
        ]);

        try {
            $department = DB::transaction(function () use ($departmentId, $data) {
                Gate::authorize('perform', [$this->c->workspace, 'crew.manage']);
                $department = Department::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($departmentId);
                abort_if($department->archived_at !== null, 409, 'Archived departments cannot be modified.');

                if (isset($data['name'])) {
                    $data['name'] = trim($data['name']);
                    $data['code'] = Str::slug($data['name']) ?: $department->code;
                }
                $department->fill($data)->save();

                SecurityAudit::record(
                    $this->c->workspace,
                    'department.updated',
                    $department->id,
                    [],
                    ['title' => $department->name],
                    ['entity_title' => $department->name],
                );

                return $department->fresh();
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'A department with this name or code already exists.');
        }

        return new DepartmentResource($department->loadCount('positions'));
    }

    public function archive(string $workspace, string $departmentId)
    {
        abort_unless(Str::isUuid($departmentId), 404);
        $department = DB::transaction(function () use ($departmentId) {
            Gate::authorize('perform', [$this->c->workspace, 'crew.manage']);
            $department = Department::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($departmentId);
            abort_if($department->archived_at !== null, 409, 'Department is already archived.');

            $department->forceFill(['archived_at' => now(), 'archived_by' => auth()->id()])->save();

            SecurityAudit::record(
                $this->c->workspace,
                'department.archived',
                $department->id,
                [],
                ['status' => 'archived'],
                ['entity_title' => $department->name],
            );

            return $department->fresh();
        });

        return new DepartmentResource($department->loadCount('positions'));
    }

    public function restore(string $workspace, string $departmentId)
    {
        abort_unless(Str::isUuid($departmentId), 404);
        $department = DB::transaction(function () use ($departmentId) {
            Gate::authorize('perform', [$this->c->workspace, 'crew.manage']);
            $department = Department::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($departmentId);
            abort_if($department->archived_at === null, 409, 'Department is not archived.');

            $department->forceFill(['archived_at' => null, 'archived_by' => null])->save();

            SecurityAudit::record(
                $this->c->workspace,
                'department.restored',
                $department->id,
                ['status' => 'archived'],
                ['status' => 'active'],
                ['entity_title' => $department->name],
            );

            return $department->fresh();
        });

        return new DepartmentResource($department->loadCount('positions'));
    }
}
