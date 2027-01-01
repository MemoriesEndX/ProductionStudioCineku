<?php

namespace App\Services\Projects;

use App\Enums\PhaseCode;
use App\Enums\PhaseStatus;
use App\Enums\ProjectResponsibility;
use App\Enums\ProjectStatus;
use App\Enums\ProjectVisibility;
use App\Models\ProductionPhase;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\ProjectSetting;
use App\Models\ProjectStatusHistory;
use App\Models\ProjectTag;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\OutboxService;
use App\Services\SecurityAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ProjectService
{
    /**
     * @return array{project: Project, created: bool}
     */
    public function create(Workspace $workspace, User $actor, array $data, ?string $idempotencyKey = null): array
    {
        return DB::transaction(function () use ($workspace, $actor, $data, $idempotencyKey) {
            Workspace::where('id', $workspace->id)->lockForUpdate()->firstOrFail();

            $payloadHash = null;
            if ($idempotencyKey !== null && $idempotencyKey !== '') {
                $canonical = $data;
                ksort($canonical);
                $payloadHash = hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));

                $existing = Project::forWorkspace($workspace->id)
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
                    abort_unless(Gate::forUser($actor)->allows('view', $existing), 404);

                    return ['project' => $existing->load(['settings', 'tags', 'phases']), 'created' => false];
                }
            }

            $slug = $this->uniqueSlug($workspace, $data['title']);
            $code = $data['project_code'] ?? $this->generateProjectCode($workspace);
            $lifecycle = PhaseCode::from($data['lifecycle_stage'] ?? PhaseCode::DEVELOPMENT->value);
            $visibility = ProjectVisibility::from($data['visibility'] ?? ProjectVisibility::WORKSPACE->value);

            $project = new Project;
            $project->forceFill([
                'workspace_id' => $workspace->id,
                'created_by' => $actor->id,
                'title' => trim($data['title']),
                'slug' => $slug,
                'project_code' => $code,
                'logline' => $data['logline'] ?? null,
                'synopsis' => $data['synopsis'] ?? null,
                'project_type' => $data['project_type'],
                'genre' => $data['genre'] ?? null,
                'status' => ProjectStatus::DRAFT,
                'priority' => $data['priority'] ?? 'normal',
                'lifecycle_stage' => $lifecycle,
                'visibility' => $visibility,
                'start_date' => $data['start_date'] ?? null,
                'target_completion_date' => $data['target_completion_date'] ?? null,
                'currency' => $workspace->default_currency,
                'idempotency_key' => $idempotencyKey,
                'metadata' => $payloadHash !== null
                    ? ['idempotency_payload_hash' => $payloadHash]
                    : new \stdClass,
            ])->save();

            $settings = new ProjectSetting;
            $settings->forceFill([
                'workspace_id' => $workspace->id,
                'project_id' => $project->id,
                'frame_rate' => $data['frame_rate'] ?? 24,
                'aspect_ratio' => $data['aspect_ratio'] ?? '16:9',
            ])->save();

            $this->assignInitialMembers($workspace, $project, $actor, $data['lead_member_id'] ?? null);
            $this->initializeStandardPhases($workspace, $project, $lifecycle);

            if (! empty($data['tag_ids'])) {
                $this->syncTags($workspace, $project, $data['tag_ids']);
            }

            SecurityAudit::record(
                $workspace,
                'project.created',
                $project->id,
                [],
                ['status' => $project->status->value, 'lifecycle_stage' => $project->lifecycle_stage->value, 'title' => $project->title],
                ['entity_title' => $project->title],
            );

            OutboxService::record(
                $workspace,
                'project.created',
                $project->id,
                [
                    'project_id' => $project->id,
                    'project_code' => $project->project_code,
                    'project_type' => $project->project_type,
                    'status' => $project->status->value,
                    'lifecycle_stage' => $project->lifecycle_stage->value,
                    'created_by' => $actor->id,
                ],
                $project->id,
            );

            return ['project' => $project->load(['settings', 'tags', 'phases']), 'created' => true];
        });
    }

    public function update(Workspace $workspace, Project $project, array $data): Project
    {
        return DB::transaction(function () use ($workspace, $project, $data) {
            $locked = Project::forWorkspace($workspace->id)->lockForUpdate()->findOrFail($project->id);
            abort_if($locked->archived_at !== null, 409, 'Archived projects cannot be modified.');

            $prevTitle = $locked->title;
            $prevVisibility = $locked->visibility->value;

            $locked->fill($data);
            if ($locked->isDirty()) {
                $locked->save();
                SecurityAudit::record(
                    $workspace,
                    'project.updated',
                    $locked->id,
                    ['title' => $prevTitle, 'visibility' => $prevVisibility],
                    ['title' => $locked->title, 'visibility' => $locked->visibility->value],
                    ['entity_title' => $locked->title],
                );
                OutboxService::record(
                    $workspace,
                    'project.updated',
                    $locked->id,
                    ['project_id' => $locked->id, 'title' => $locked->title],
                    $locked->id,
                );
            }

            return $locked->fresh(['settings', 'tags', 'phases']);
        });
    }

    public function transition(
        Workspace $workspace,
        Project $project,
        User $actor,
        ?ProjectStatus $nextStatus,
        ?PhaseCode $nextLifecycle,
        ?string $reason = null,
    ): Project {
        return DB::transaction(function () use ($workspace, $project, $actor, $nextStatus, $nextLifecycle, $reason) {
            $locked = Project::forWorkspace($workspace->id)->lockForUpdate()->findOrFail($project->id);
            abort_if($locked->archived_at !== null || $locked->status === ProjectStatus::ARCHIVED, 409, 'Archived projects cannot transition status.');

            $fromStatus = $locked->status;
            $fromLifecycle = $locked->lifecycle_stage;
            $toStatus = $nextStatus ?? $fromStatus;
            $toLifecycle = $nextLifecycle ?? $fromLifecycle;

            if ($toStatus === $fromStatus && $toLifecycle === $fromLifecycle) {
                abort(422, 'No status or lifecycle change requested.');
            }

            if ($toStatus !== $fromStatus && ! $fromStatus->canTransitionTo($toStatus)) {
                abort(409, "Invalid status transition from {$fromStatus->value} to {$toStatus->value}.");
            }

            $history = new ProjectStatusHistory;
            $history->forceFill([
                'workspace_id' => $workspace->id,
                'project_id' => $locked->id,
                'changed_by' => $actor->id,
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'from_lifecycle_stage' => $fromLifecycle,
                'to_lifecycle_stage' => $toLifecycle,
                'reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
                'changed_at' => now(),
            ])->save();

            $locked->forceFill([
                'status' => $toStatus,
                'lifecycle_stage' => $toLifecycle,
            ])->save();

            if ($toStatus !== $fromStatus) {
                SecurityAudit::record(
                    $workspace,
                    'project.status_changed',
                    $locked->id,
                    ['status' => $fromStatus->value],
                    ['status' => $toStatus->value],
                    array_filter(['reason' => $history->reason, 'entity_title' => $locked->title]),
                );
                OutboxService::record(
                    $workspace,
                    'project.status_changed',
                    $locked->id,
                    [
                        'project_id' => $locked->id,
                        'from_status' => $fromStatus->value,
                        'to_status' => $toStatus->value,
                        'changed_by' => $actor->id,
                    ],
                    $locked->id,
                );
            }

            if ($toLifecycle !== $fromLifecycle) {
                SecurityAudit::record(
                    $workspace,
                    'project.lifecycle_changed',
                    $locked->id,
                    ['lifecycle_stage' => $fromLifecycle->value],
                    ['lifecycle_stage' => $toLifecycle->value],
                    array_filter(['reason' => $history->reason, 'entity_title' => $locked->title]),
                );
            }

            return $locked->fresh(['settings', 'tags', 'phases']);
        });
    }

    public function archive(Workspace $workspace, Project $project, User $actor): Project
    {
        return DB::transaction(function () use ($workspace, $project, $actor) {
            $locked = Project::forWorkspace($workspace->id)->lockForUpdate()->findOrFail($project->id);
            abort_if($locked->archived_at !== null, 409, 'Project is already archived.');

            $prevStatus = $locked->status;
            $metadata = $locked->metadata ?? [];
            $metadata['pre_archive_status'] = $prevStatus->value;

            if ($prevStatus !== ProjectStatus::ARCHIVED) {
                $history = new ProjectStatusHistory;
                $history->forceFill([
                    'workspace_id' => $workspace->id,
                    'project_id' => $locked->id,
                    'changed_by' => $actor->id,
                    'from_status' => $prevStatus,
                    'to_status' => ProjectStatus::ARCHIVED,
                    'from_lifecycle_stage' => $locked->lifecycle_stage,
                    'to_lifecycle_stage' => $locked->lifecycle_stage,
                    'changed_at' => now(),
                ])->save();
            }

            $locked->forceFill([
                'status' => ProjectStatus::ARCHIVED,
                'archived_at' => now(),
                'archived_by' => $actor->id,
                'metadata' => $metadata,
            ])->save();

            SecurityAudit::record(
                $workspace,
                'project.archived',
                $locked->id,
                ['status' => $prevStatus->value],
                ['status' => ProjectStatus::ARCHIVED->value],
                ['entity_title' => $locked->title],
            );

            OutboxService::record(
                $workspace,
                'project.archived',
                $locked->id,
                ['project_id' => $locked->id, 'archived_by' => $actor->id],
                $locked->id,
            );

            return $locked->fresh(['settings', 'tags', 'phases']);
        });
    }

    public function restore(Workspace $workspace, Project $project, User $actor): Project
    {
        return DB::transaction(function () use ($workspace, $project, $actor) {
            $locked = Project::forWorkspace($workspace->id)->lockForUpdate()->findOrFail($project->id);
            abort_if($locked->archived_at === null, 409, 'Project is not archived.');

            $metadata = $locked->metadata ?? [];
            $targetStatusValue = $metadata['pre_archive_status'] ?? ProjectStatus::DRAFT->value;
            $targetStatus = ProjectStatus::tryFrom($targetStatusValue) ?? ProjectStatus::DRAFT;
            if ($targetStatus === ProjectStatus::ARCHIVED) {
                $targetStatus = ProjectStatus::DRAFT;
            }
            unset($metadata['pre_archive_status']);

            $history = new ProjectStatusHistory;
            $history->forceFill([
                'workspace_id' => $workspace->id,
                'project_id' => $locked->id,
                'changed_by' => $actor->id,
                'from_status' => ProjectStatus::ARCHIVED,
                'to_status' => $targetStatus,
                'from_lifecycle_stage' => $locked->lifecycle_stage,
                'to_lifecycle_stage' => $locked->lifecycle_stage,
                'changed_at' => now(),
            ])->save();

            $locked->forceFill([
                'status' => $targetStatus,
                'archived_at' => null,
                'archived_by' => null,
                'metadata' => $metadata === [] ? new \stdClass : $metadata,
            ])->save();

            SecurityAudit::record(
                $workspace,
                'project.restored',
                $locked->id,
                ['status' => ProjectStatus::ARCHIVED->value],
                ['status' => $targetStatus->value],
                ['entity_title' => $locked->title],
            );

            OutboxService::record(
                $workspace,
                'project.restored',
                $locked->id,
                ['project_id' => $locked->id, 'restored_by' => $actor->id, 'status' => $targetStatus->value],
                $locked->id,
            );

            return $locked->fresh(['settings', 'tags', 'phases']);
        });
    }

    public function syncTags(Workspace $workspace, Project $project, array $tagIds): void
    {
        $validIds = $workspace->hasMany(ProjectTag::class, 'workspace_id')
            ->whereIn('id', $tagIds)
            ->pluck('id')
            ->all();

        abort_unless(count($validIds) === count(array_unique($tagIds)), 422, 'One or more tags do not belong to this workspace.');

        $existing = $project->tagAssignments()->pluck('project_tag_id')->all();
        $toAdd = array_diff($validIds, $existing);
        $toRemove = array_diff($existing, $validIds);

        if ($toRemove !== []) {
            $project->tagAssignments()->whereIn('project_tag_id', $toRemove)->delete();
        }
        foreach ($toAdd as $tagId) {
            DB::table('project_tag_assignments')->insert([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $workspace->id,
                'project_id' => $project->id,
                'project_tag_id' => $tagId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function assignInitialMembers(Workspace $workspace, Project $project, User $actor, ?string $leadMemberId): void
    {
        $actorMember = WorkspaceMember::forWorkspace($workspace->id)
            ->where('user_id', $actor->id)
            ->where('status', 'active')
            ->sole();

        if ($leadMemberId !== null) {
            $leadMember = WorkspaceMember::forWorkspace($workspace->id)
                ->where('id', $leadMemberId)
                ->where('status', 'active')
                ->first();
            abort_if($leadMember === null, 422, 'Selected project lead is not an active member of this workspace.');

            $pm = new ProjectMember;
            $pm->forceFill([
                'workspace_id' => $workspace->id,
                'project_id' => $project->id,
                'workspace_member_id' => $leadMember->id,
                'responsibility' => ProjectResponsibility::LEAD,
                'joined_at' => now(),
            ])->save();

            if (! $leadMember->is($actorMember)) {
                $creatorPm = new ProjectMember;
                $creatorPm->forceFill([
                    'workspace_id' => $workspace->id,
                    'project_id' => $project->id,
                    'workspace_member_id' => $actorMember->id,
                    'responsibility' => ProjectResponsibility::MEMBER,
                    'joined_at' => now(),
                ])->save();
            }

            return;
        }

        $pm = new ProjectMember;
        $pm->forceFill([
            'workspace_id' => $workspace->id,
            'project_id' => $project->id,
            'workspace_member_id' => $actorMember->id,
            'responsibility' => ProjectResponsibility::LEAD,
            'joined_at' => now(),
        ])->save();
    }

    private function initializeStandardPhases(Workspace $workspace, Project $project, PhaseCode $currentStage): void
    {
        foreach (PhaseCode::cases() as $order => $phaseCode) {
            $phase = new ProductionPhase;
            $phase->forceFill([
                'workspace_id' => $workspace->id,
                'project_id' => $project->id,
                'code' => $phaseCode->value,
                'name' => $phaseCode->defaultLabel(),
                'phase_type' => 'standard',
                'status' => $phaseCode === $currentStage ? PhaseStatus::IN_PROGRESS : PhaseStatus::PENDING,
                'sort_order' => $order,
            ])->save();
        }
    }

    private function uniqueSlug(Workspace $workspace, string $title): string
    {
        $base = Str::slug($title);
        if ($base === '') {
            $base = 'project';
        }
        $candidate = $base;
        $suffix = 2;
        while (Project::withTrashed()->forWorkspace($workspace->id)->where('slug', $candidate)->exists()) {
            $candidate = "{$base}-{$suffix}";
            $suffix++;
        }

        return $candidate;
    }

    private function generateProjectCode(Workspace $workspace): string
    {
        $count = Project::withTrashed()->forWorkspace($workspace->id)->count() + 1;
        do {
            $code = sprintf('CKU-%03d', $count);
            $count++;
        } while (Project::withTrashed()->forWorkspace($workspace->id)->where('project_code', $code)->exists());

        return $code;
    }
}
