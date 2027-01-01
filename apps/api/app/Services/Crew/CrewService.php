<?php

namespace App\Services\Crew;

use App\Enums\AssignmentStatus;
use App\Enums\AvailabilityStatus;
use App\Enums\CrewClassification;
use App\Models\CrewAssignment;
use App\Models\CrewAvailability;
use App\Models\CrewPosition;
use App\Models\CrewProfile;
use App\Models\Department;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\OutboxService;
use App\Services\SecurityAudit;
use Illuminate\Support\Facades\DB;

class CrewService
{
    /**
     * @return array{crew: CrewProfile, created: bool}
     */
    public function createProfile(Workspace $workspace, User $actor, array $data, ?string $idempotencyKey = null): array
    {
        return DB::transaction(function () use ($workspace, $actor, $data, $idempotencyKey) {
            Workspace::where('id', $workspace->id)->lockForUpdate()->firstOrFail();

            $payloadHash = null;
            if ($idempotencyKey !== null && $idempotencyKey !== '') {
                $canonical = $data;
                ksort($canonical);
                $payloadHash = hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));

                $existing = CrewProfile::forWorkspace($workspace->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();
                if ($existing !== null) {
                    if ($existing->created_by !== $actor->id) {
                        abort(409, 'Idempotency key is already used by another request.');
                    }
                    $storedHash = $existing->metadata['idempotency_payload_hash'] ?? null;
                    if ($storedHash !== null && ! hash_equals($storedHash, $payloadHash)) {
                        abort(409, 'Idempotency key was already used with a different payload.');
                    }

                    return ['crew' => $existing->load(['primaryDepartment', 'primaryPosition', 'workspaceMember.user:id,name']), 'created' => false];
                }
            }

            $classification = CrewClassification::from($data['classification'] ?? CrewClassification::EXTERNAL->value);
            $memberId = $data['workspace_member_id'] ?? null;

            if ($classification === CrewClassification::INTERNAL) {
                abort_if(! $memberId, 422, 'Internal crew requires a workspace_member_id.');
                $member = WorkspaceMember::forWorkspace($workspace->id)
                    ->where('id', $memberId)
                    ->where('status', 'active')
                    ->first();
                abort_if($member === null, 422, 'Selected workspace member is not active in this workspace.');

                $duplicate = CrewProfile::forWorkspace($workspace->id)
                    ->where('workspace_member_id', $member->id)
                    ->whereNull('archived_at')
                    ->exists();
                abort_if($duplicate, 409, 'An active crew profile is already linked to this workspace member.');
            } else {
                abort_if($memberId !== null, 422, 'External crew cannot be linked to a workspace member.');
            }

            $this->validateDepartmentAndPosition(
                $workspace,
                $data['primary_department_id'] ?? null,
                $data['primary_position_id'] ?? null,
            );

            $crew = new CrewProfile;
            $crew->forceFill([
                'workspace_id' => $workspace->id,
                'classification' => $classification,
                'workspace_member_id' => $memberId,
                'display_name' => trim($data['display_name']),
                'professional_name' => isset($data['professional_name']) ? trim($data['professional_name']) : null,
                'bio' => $data['bio'] ?? null,
                'primary_department_id' => $data['primary_department_id'] ?? null,
                'primary_position_id' => $data['primary_position_id'] ?? null,
                'skills' => array_values(array_unique(array_filter(array_map('trim', $data['skills'] ?? [])))),
                'experience_summary' => $data['experience_summary'] ?? null,
                'professional_email' => $data['professional_email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'location' => $data['location'] ?? null,
                'portfolio_url' => $data['portfolio_url'] ?? null,
                'website_url' => $data['website_url'] ?? null,
                'internal_notes' => $data['internal_notes'] ?? null,
                'idempotency_key' => $idempotencyKey,
                'metadata' => $payloadHash !== null
                    ? ['idempotency_payload_hash' => $payloadHash]
                    : new \stdClass,
                'created_by' => $actor->id,
            ])->save();

            $eventName = $classification === CrewClassification::INTERNAL ? 'crew.linked' : 'crew.created';
            SecurityAudit::record(
                $workspace,
                $eventName,
                $crew->id,
                [],
                ['title' => $crew->display_name],
                ['entity_title' => $crew->display_name],
            );

            OutboxService::record(
                $workspace,
                'crew.created',
                $crew->id,
                [
                    'crew_profile_id' => $crew->id,
                    'classification' => $crew->classification->value,
                    'created_by' => $actor->id,
                ],
            );

            return ['crew' => $crew->load(['primaryDepartment', 'primaryPosition', 'workspaceMember.user:id,name']), 'created' => true];
        });
    }

    public function validateDepartmentAndPosition(Workspace $workspace, ?string $departmentId, ?string $positionId, bool $requireActive = false): void
    {
        if ($departmentId !== null) {
            $deptQuery = Department::forWorkspace($workspace->id)->where('id', $departmentId);
            if ($requireActive) {
                $deptQuery->whereNull('archived_at');
            }
            abort_unless($deptQuery->exists(), 422, 'Selected department is invalid or archived for this workspace.');
        }

        if ($positionId !== null) {
            $posQuery = CrewPosition::forWorkspace($workspace->id)->where('id', $positionId);
            if ($departmentId !== null) {
                $posQuery->where('department_id', $departmentId);
            }
            if ($requireActive) {
                $posQuery->whereNull('archived_at');
            }
            abort_unless($posQuery->exists(), 422, 'Selected production position does not belong to the chosen department or is archived.');
        }
    }

    /**
     * @return array{conflicts: array<int, array<string, mixed>>, has_blocking: bool}
     */
    public function detectConflicts(
        Workspace $workspace,
        CrewProfile $crew,
        ?string $startDate,
        ?string $endDate,
        ?string $ignoreAssignmentId = null,
        ?User $actor = null,
    ): array {
        if ($startDate === null || $endDate === null) {
            return ['conflicts' => [], 'has_blocking' => false];
        }

        $conflicts = [];
        $hasBlocking = false;

        $unavailableRows = CrewAvailability::forWorkspace($workspace->id)
            ->where('crew_profile_id', $crew->id)
            ->where('status', AvailabilityStatus::UNAVAILABLE->value)
            ->whereDate('start_date', '<=', $endDate)
            ->whereDate('end_date', '>=', $startDate)
            ->get();

        foreach ($unavailableRows as $row) {
            $hasBlocking = true;
            $conflicts[] = [
                'type' => 'unavailable',
                'blocking' => true,
                'start_date' => $row->start_date->toDateString(),
                'end_date' => $row->end_date->toDateString(),
                'reason' => $row->reason,
            ];
        }

        $overlappingAssignments = CrewAssignment::forWorkspace($workspace->id)
            ->where('crew_profile_id', $crew->id)
            ->whereIn('status', [
                AssignmentStatus::CONFIRMED->value,
                AssignmentStatus::IN_PROGRESS->value,
                AssignmentStatus::PENDING_CONFIRMATION->value,
            ])
            ->whereNotNull('start_date')
            ->whereNotNull('end_date')
            ->whereDate('start_date', '<=', $endDate)
            ->whereDate('end_date', '>=', $startDate)
            ->when($ignoreAssignmentId !== null, fn ($q) => $q->where('id', '!=', $ignoreAssignmentId))
            ->with(['project:id,title,visibility', 'position:id,name'])
            ->get();

        foreach ($overlappingAssignments as $ov) {
            $isConfirmed = in_array($ov->status, [AssignmentStatus::CONFIRMED, AssignmentStatus::IN_PROGRESS], true);
            $conflicts[] = [
                'type' => $isConfirmed ? 'confirmed_assignment' : 'tentative_assignment',
                'blocking' => $isConfirmed,
                'start_date' => $ov->start_date->toDateString(),
                'end_date' => $ov->end_date->toDateString(),
                'status' => $ov->status->value,
                'project_title' => ($ov->project && $ov->project->visibility->value !== 'restricted') ? $ov->project->title : 'Restricted Project',
                'position_name' => $ov->position?->name,
            ];
            if ($isConfirmed) {
                $hasBlocking = true;
            }
        }

        return ['conflicts' => $conflicts, 'has_blocking' => $hasBlocking];
    }

    public function createAssignment(
        Workspace $workspace,
        Project $project,
        User $actor,
        array $data,
        bool $canManageRates,
        ?string $idempotencyKey = null,
    ): array {
        return DB::transaction(function () use ($workspace, $project, $actor, $data, $canManageRates, $idempotencyKey) {
            $lockedProject = Project::forWorkspace($workspace->id)->lockForUpdate()->findOrFail($project->id);
            abort_if($lockedProject->archived_at !== null, 409, 'Cannot assign crew to an archived project.');

            $crew = CrewProfile::forWorkspace($workspace->id)->lockForUpdate()->findOrFail($data['crew_profile_id']);
            abort_if($crew->archived_at !== null, 409, 'Cannot assign an archived crew profile.');

            $payloadHash = null;
            if ($idempotencyKey !== null && $idempotencyKey !== '') {
                $canonical = $data;
                ksort($canonical);
                $payloadHash = hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));

                $existing = CrewAssignment::forWorkspace($workspace->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();
                if ($existing !== null) {
                    if ($existing->created_by !== $actor->id || $existing->project_id !== $lockedProject->id) {
                        abort(409, 'Idempotency key is already used by another request.');
                    }
                    $storedHash = $existing->metadata['idempotency_payload_hash'] ?? null;
                    if ($storedHash !== null && ! hash_equals($storedHash, $payloadHash)) {
                        abort(409, 'Idempotency key was already used with a different payload.');
                    }

                    return ['assignment' => $existing->load(['crewProfile', 'department', 'position']), 'created' => false, 'conflicts' => []];
                }
            }

            $this->validateDepartmentAndPosition($workspace, $data['department_id'], $data['crew_position_id'], true);

            $status = AssignmentStatus::from($data['status'] ?? AssignmentStatus::PROPOSED->value);
            $startDate = $data['start_date'] ?? null;
            $endDate = $data['end_date'] ?? null;
            $overrideReason = isset($data['override_reason']) ? trim($data['override_reason']) : null;

            $conflictResult = $this->detectConflicts($workspace, $crew, $startDate, $endDate, null, $actor);
            if ($conflictResult['has_blocking'] && in_array($status, [AssignmentStatus::CONFIRMED, AssignmentStatus::IN_PROGRESS], true)) {
                if ($overrideReason === null || $overrideReason === '') {
                    abort(409, 'Scheduling or availability conflict detected. Provide override_reason to confirm anyway.');
                }
                SecurityAudit::record(
                    $workspace,
                    'availability.conflict_overridden',
                    $lockedProject->id,
                    [],
                    ['status' => $status->value],
                    ['reason' => $overrideReason, 'entity_title' => $crew->display_name],
                );
            }

            $isDeptHead = (bool) ($data['is_department_head'] ?? false);
            if ($isDeptHead && $status->isActive()) {
                $this->demoteExistingDepartmentHead($workspace, $lockedProject, $data['department_id']);
            }

            $assignment = new CrewAssignment;
            $assignment->forceFill([
                'workspace_id' => $workspace->id,
                'project_id' => $lockedProject->id,
                'crew_profile_id' => $crew->id,
                'department_id' => $data['department_id'],
                'crew_position_id' => $data['crew_position_id'],
                'status' => $status,
                'is_department_head' => $isDeptHead,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'responsibilities' => $data['responsibilities'] ?? null,
                'notes' => $data['notes'] ?? null,
                'negotiated_rate' => $canManageRates ? ($data['negotiated_rate'] ?? null) : null,
                'rate_currency' => $canManageRates ? ($data['rate_currency'] ?? ($issetRate = isset($data['negotiated_rate']) ? $workspace->default_currency : null)) : null,
                'rate_unit' => $canManageRates ? ($data['rate_unit'] ?? null) : null,
                'idempotency_key' => $idempotencyKey,
                'metadata' => $payloadHash !== null
                    ? ['idempotency_payload_hash' => $payloadHash]
                    : new \stdClass,
                'created_by' => $actor->id,
            ])->save();

            SecurityAudit::record(
                $workspace,
                'assignment.created',
                $lockedProject->id,
                [],
                ['status' => $status->value],
                ['entity_title' => $crew->display_name],
            );

            if ($isDeptHead && $status->isActive()) {
                SecurityAudit::record(
                    $workspace,
                    'department.leadership_changed',
                    $lockedProject->id,
                    [],
                    ['title' => $crew->display_name],
                    ['entity_title' => $crew->display_name],
                );
                OutboxService::record(
                    $workspace,
                    'department.leadership_changed',
                    $lockedProject->id,
                    [
                        'project_id' => $lockedProject->id,
                        'department_id' => $data['department_id'],
                        'assignment_id' => $assignment->id,
                    ],
                    $lockedProject->id,
                );
            }

            OutboxService::record(
                $workspace,
                'crew.assigned',
                $assignment->id,
                [
                    'project_id' => $lockedProject->id,
                    'crew_profile_id' => $crew->id,
                    'department_id' => $data['department_id'],
                    'crew_position_id' => $data['crew_position_id'],
                    'status' => $status->value,
                ],
                $lockedProject->id,
            );

            return [
                'assignment' => $assignment->load(['crewProfile', 'department', 'position']),
                'created' => true,
                'conflicts' => $conflictResult['conflicts'],
            ];
        });
    }

    public function demoteExistingDepartmentHead(Workspace $workspace, Project $project, string $departmentId, ?string $exceptId = null): void
    {
        CrewAssignment::forWorkspace($workspace->id)
            ->where('project_id', $project->id)
            ->where('department_id', $departmentId)
            ->where('is_department_head', true)
            ->when($exceptId !== null, fn ($q) => $q->where('id', '!=', $exceptId))
            ->lockForUpdate()
            ->update(['is_department_head' => false]);
    }
}
