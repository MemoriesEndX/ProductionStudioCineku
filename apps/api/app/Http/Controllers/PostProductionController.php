<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesProject;
use App\Models\PostProductionHandoff;
use App\Models\PostProductionPipeline;
use App\Models\PostProductionStage;
use App\Models\PostProductionVersion;
use App\Models\PostProductionWorkItem;
use App\Models\ShootingDay;
use App\Services\OutboxService;
use App\Services\PostProductionService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use App\Services\TimecodeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PostProductionController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c, private PostProductionService $pp) {}

    public function overview(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'postproduction.view']);

        if (! PostProductionPipeline::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->exists()) {
            return response()->json(['data' => [
                'provisioned' => false,
                'handoff_count' => 0,
                'work_item_count' => 0,
                'completed_work_items' => 0,
                'work_item_progress_pct' => '0.00',
                'deliverable_count' => 0,
                'accepted_deliverables' => 0,
                'deliverable_progress_pct' => '0.00',
                'overall_progress_pct' => '0.00',
                'formula' => '0.4 * work_item_pct + 0.6 * deliverable_pct',
            ]]);
        }

        return response()->json(['data' => $this->pp->progress($this->c->workspace->id, $project)]);
    }

    public function stages(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'postproduction.view']);

        $pipe = $this->pp->ensurePipeline($this->c->workspace->id, $project);
        $stages = PostProductionStage::forWorkspace($this->c->workspace->id)
            ->where('pipeline_id', $pipe->id)
            ->whereNull('archived_at')
            ->orderBy('sort_order')
            ->get();

        return response()->json(['data' => $stages]);
    }

    public function handoffs(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'postproduction.view']);

        $rows = PostProductionHandoff::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function storeHandoff(Request $r, string $workspace, string $projectId)
    {
        $validated = $r->validate([
            'shooting_day_id' => ['nullable', 'uuid'],
            'title' => ['required', 'string', 'max:180'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $handoff = DB::transaction(function () use ($projectId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'postproduction.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot create handoffs.');

            $pipe = $this->pp->ensurePipeline($this->c->workspace->id, $project);
            $pipe = PostProductionPipeline::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($pipe->id);

            $snapshot = ['media_verified' => false, 'source' => 'production_metadata'];
            if (! empty($validated['shooting_day_id'])) {
                $day = ShootingDay::forWorkspace($this->c->workspace->id)
                    ->where('project_id', $project->id)
                    ->with(['executions.takes'])
                    ->findOrFail($validated['shooting_day_id']);
                $snapshot['day_number'] = (int) $day->day_number;
                $snapshot['shooting_date'] = $day->shooting_date?->toDateString();
                $snapshot['completed_executions'] = $day->executions->where('status', 'completed')->count();
                $snapshot['preferred_takes'] = $day->executions->flatMap->takes->where('is_preferred', true)->count();
            }

            $num = (int) $pipe->next_handoff_number;
            $pipe->next_handoff_number = $num + 1;
            $pipe->save();

            $handoff = new PostProductionHandoff;
            $handoff->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'pipeline_id' => $pipe->id,
                'handoff_number' => sprintf('HO-%04d', $num),
                'shooting_day_id' => $validated['shooting_day_id'] ?? null,
                'title' => trim($validated['title']),
                'status' => 'draft',
                'snapshot_json' => $snapshot,
                'notes' => $validated['notes'] ?? null,
                'version' => 1,
                'created_by' => auth()->id(),
            ])->save();

            SecurityAudit::record($this->c->workspace, 'postproduction.handoff_created', $handoff->id, [], [], ['entity_title' => $handoff->handoff_number]);

            return $handoff;
        });

        return response()->json(['data' => $handoff], 201);
    }

    public function transitionHandoff(Request $r, string $workspace, string $projectId, string $handoffId)
    {
        abort_unless(Str::isUuid($handoffId), 404);
        $validated = $r->validate([
            'status' => ['required', 'string', Rule::in(['submitted', 'accepted', 'returned'])],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $handoff = DB::transaction(function () use ($projectId, $handoffId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'postproduction.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot transition handoffs.');

            $handoff = PostProductionHandoff::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($handoffId);
            if ($validated['status'] === 'returned') {
                abort_if(empty(trim((string) ($validated['reason'] ?? ''))), 422, 'Returning a handoff requires a reason.');
                $handoff->return_reason = trim((string) $validated['reason']);
            }
            $prev = $handoff->status;
            $handoff->status = $validated['status'];
            if ($validated['status'] === 'submitted') {
                $handoff->submitted_at = now();
            }
            if ($validated['status'] === 'accepted') {
                $handoff->accepted_at = now();
                $handoff->accepted_by = auth()->id();
            }
            $handoff->version = (int) $handoff->version + 1;
            $handoff->save();

            $this->pp->recordStatus($this->c->workspace->id, $project->id, 'handoff', $handoff->id, $prev, $handoff->status, $validated['reason'] ?? null);
            SecurityAudit::record($this->c->workspace, "postproduction.handoff_{$handoff->status}", $handoff->id, [], [], ['entity_title' => $handoff->handoff_number]);

            return $handoff;
        });

        return response()->json(['data' => $handoff]);
    }

    public function workItems(Request $r, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'postproduction.view']);

        $query = PostProductionWorkItem::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->whereNull('archived_at')
            ->with(['stage:id,code,name'])
            ->withCount('versions')
            ->orderByDesc('created_at');

        if ($r->filled('status')) {
            $query->where('status', (string) $r->query('status'));
        }
        if ($r->filled('stage_id') && Str::isUuid((string) $r->query('stage_id'))) {
            $query->where('stage_id', $r->query('stage_id'));
        }

        return response()->json(['data' => $query->paginate(min(max((int) $r->query('per_page', 50), 1), 100))]);
    }

    public function showWorkItem(string $workspace, string $projectId, string $itemId)
    {
        abort_unless(Str::isUuid($itemId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'postproduction.view']);

        $item = PostProductionWorkItem::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->with(['stage:id,code,name', 'versions', 'reviewRounds.reviewers', 'reviewRounds.comments'])
            ->findOrFail($itemId);

        return response()->json(['data' => $item]);
    }

    public function storeWorkItem(Request $r, string $workspace, string $projectId)
    {
        $validated = $r->validate([
            'stage_id' => ['required', 'uuid'],
            'item_type' => ['nullable', 'string', 'max:32'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'priority' => ['nullable', 'string', Rule::in(['low', 'medium', 'high', 'urgent'])],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'assignee_id' => ['nullable', 'integer'],
        ]);

        $item = DB::transaction(function () use ($projectId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'postproduction.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot create work items.');

            $pipe = $this->pp->ensurePipeline($this->c->workspace->id, $project);
            $pipe = PostProductionPipeline::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($pipe->id);
            PostProductionStage::forWorkspace($this->c->workspace->id)->where('pipeline_id', $pipe->id)->findOrFail($validated['stage_id']);

            $num = (int) $pipe->next_item_number;
            $pipe->next_item_number = $num + 1;
            $pipe->save();

            $item = new PostProductionWorkItem;
            $item->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'pipeline_id' => $pipe->id,
                'stage_id' => $validated['stage_id'],
                'item_code' => sprintf('PP-%04d', $num),
                'item_type' => $validated['item_type'] ?? 'sequence_edit',
                'title' => trim($validated['title']),
                'description' => $validated['description'] ?? null,
                'assignee_id' => $validated['assignee_id'] ?? null,
                'priority' => $validated['priority'] ?? 'medium',
                'status' => 'planned',
                'due_date' => $validated['due_date'] ?? null,
                'next_version_number' => 1,
                'version' => 1,
                'created_by' => auth()->id(),
            ])->save();

            $this->pp->recordStatus($this->c->workspace->id, $project->id, 'work_item', $item->id, null, 'planned');
            SecurityAudit::record($this->c->workspace, 'postproduction.work_item_created', $item->id, [], ['title' => $item->title], ['entity_title' => $item->item_code]);

            return $item->load('stage:id,code,name');
        });

        return response()->json(['data' => $item], 201);
    }

    public function transitionWorkItem(Request $r, string $workspace, string $projectId, string $itemId)
    {
        abort_unless(Str::isUuid($itemId), 404);
        $validated = $r->validate([
            'status' => ['required', 'string', Rule::in(['planned', 'ready', 'in_progress', 'submitted_for_review', 'changes_requested', 'approved', 'completed', 'on_hold', 'cancelled'])],
            'reason' => ['nullable', 'string', 'max:500'],
            'picture_lock' => ['nullable', 'boolean'],
        ]);

        $item = DB::transaction(function () use ($projectId, $itemId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'postproduction.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify work items.');

            $item = PostProductionWorkItem::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($itemId);
            abort_if($item->archived_at !== null, 409, 'Archived work items cannot be transitioned.');

            if ($item->is_picture_lock && $validated['status'] !== $item->status) {
                Gate::authorize('perform', [$this->c->workspace, 'postproduction.approve']);
                abort_if(empty(trim((string) ($validated['reason'] ?? ''))), 422, 'Changing a picture-locked work item requires a reason.');
                $item->is_picture_lock = false;
                SecurityAudit::record($this->c->workspace, 'postproduction.picture_lock_reopened', $item->id, [], [], ['entity_title' => $item->item_code, 'reason' => $validated['reason']]);
            }

            if ($validated['status'] === 'cancelled') {
                abort_if(empty(trim((string) ($validated['reason'] ?? ''))), 422, 'Cancelling a work item requires a reason.');
            }

            $prev = $item->status;
            $item->status = $validated['status'];
            if (! empty($validated['picture_lock'])) {
                Gate::authorize('perform', [$this->c->workspace, 'postproduction.approve']);
                $item->is_picture_lock = true;
                $item->picture_locked_at = now();
            }
            $item->version = (int) $item->version + 1;
            $item->save();

            $this->pp->recordStatus($this->c->workspace->id, $project->id, 'work_item', $item->id, $prev, $item->status, $validated['reason'] ?? null);
            SecurityAudit::record($this->c->workspace, 'postproduction.work_item_transitioned', $item->id, [], [], ['entity_title' => $item->item_code, 'reason' => $validated['reason'] ?? '']);

            return $item;
        });

        return response()->json(['data' => $item]);
    }

    public function submitVersion(Request $r, string $workspace, string $projectId, string $itemId)
    {
        abort_unless(Str::isUuid($itemId), 404);
        $validated = $r->validate([
            'title' => ['required', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'fps_rate' => ['nullable', 'string', Rule::in(array_keys(TimecodeService::SUPPORTED_RATES))],
            'duration_frames' => ['nullable', 'integer', 'min:0'],
            'media_reference_url' => ['nullable', 'string', 'max:500'],
        ]);

        if (! TimecodeService::isSafeReferenceUrl($validated['media_reference_url'] ?? null)) {
            abort(422, 'Media reference URL must use http or https scheme.');
        }

        $ver = DB::transaction(function () use ($projectId, $itemId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'postproduction.submit']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot submit versions.');

            $item = PostProductionWorkItem::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($itemId);
            abort_if($item->archived_at !== null, 409, 'Archived work items cannot receive new versions.');

            $rate = TimecodeService::SUPPORTED_RATES[$validated['fps_rate'] ?? '24'];
            $vNum = (int) $item->next_version_number;
            $item->next_version_number = $vNum + 1;

            $ver = new PostProductionVersion;
            $ver->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'work_item_id' => $item->id,
                'version_number' => $vNum,
                'label' => "V{$vNum}",
                'title' => trim($validated['title']),
                'notes' => $validated['notes'] ?? null,
                'fps_num' => $rate['num'],
                'fps_den' => $rate['den'],
                'duration_frames' => $validated['duration_frames'] ?? null,
                'media_reference_url' => $validated['media_reference_url'] ?? null,
                'status' => 'submitted',
                'submitted_by' => auth()->id(),
                'submitted_at' => now(),
                'created_at' => now(),
            ])->save();

            $item->current_version_id = $ver->id;
            $item->status = 'submitted_for_review';
            $item->version = (int) $item->version + 1;
            $item->save();

            SecurityAudit::record($this->c->workspace, 'postproduction.version_submitted', $ver->id, [], [], ['entity_title' => "{$item->item_code} V{$vNum}", 'count' => $vNum]);
            OutboxService::record($this->c->workspace, 'postproduction.version_submitted', $ver->id, ['project_id' => $project->id, 'work_item_id' => $item->id, 'version_id' => $ver->id], $project->id);

            return $ver;
        });

        return response()->json(['data' => $ver], 201);
    }

    public function archiveWorkItem(string $workspace, string $projectId, string $itemId)
    {
        abort_unless(Str::isUuid($itemId), 404);
        $item = DB::transaction(function () use ($projectId, $itemId) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'postproduction.manage']);
            $item = PostProductionWorkItem::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($itemId);
            $item->archived_at = now();
            $item->version = (int) $item->version + 1;
            $item->save();
            SecurityAudit::record($this->c->workspace, 'postproduction.work_item_archived', $item->id, [], [], ['entity_title' => $item->item_code]);

            return $item;
        });

        return response()->json(['data' => $item]);
    }
}
