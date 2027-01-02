<?php

namespace App\Services;

use App\Models\Deliverable;
use App\Models\PostProductionPipeline;
use App\Models\PostProductionStage;
use App\Models\PostProductionStatusHistory;
use App\Models\PostProductionWorkItem;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Authoritative post-production domain provisioning and progress calculations.
 */
class PostProductionService
{
    public const DEFAULT_STAGES = [
        ['code' => 'HANDOFF', 'name' => 'Production Handoff', 'sort_order' => 10, 'is_required' => true],
        ['code' => 'INGEST', 'name' => 'Ingest and Organization', 'sort_order' => 20, 'is_required' => true],
        ['code' => 'ASSEMBLY', 'name' => 'Assembly Edit', 'sort_order' => 30, 'is_required' => false],
        ['code' => 'ROUGH', 'name' => 'Rough Cut', 'sort_order' => 40, 'is_required' => true],
        ['code' => 'FINE', 'name' => 'Fine Cut', 'sort_order' => 50, 'is_required' => true],
        ['code' => 'LOCK', 'name' => 'Picture Lock', 'sort_order' => 60, 'is_required' => true],
        ['code' => 'VFX', 'name' => 'Visual Effects', 'sort_order' => 70, 'is_required' => false],
        ['code' => 'SFX', 'name' => 'Sound Editing', 'sort_order' => 80, 'is_required' => false],
        ['code' => 'ADR', 'name' => 'ADR and Foley', 'sort_order' => 90, 'is_required' => false],
        ['code' => 'MUSIC', 'name' => 'Music and Scoring', 'sort_order' => 100, 'is_required' => false],
        ['code' => 'MIX', 'name' => 'Sound Mixing', 'sort_order' => 110, 'is_required' => true],
        ['code' => 'COLOR', 'name' => 'Color Grading', 'sort_order' => 120, 'is_required' => true],
        ['code' => 'TITLES', 'name' => 'Titles and Credits', 'sort_order' => 130, 'is_required' => false],
        ['code' => 'SUBS', 'name' => 'Subtitles and Captions', 'sort_order' => 140, 'is_required' => false],
        ['code' => 'QC', 'name' => 'Quality Control', 'sort_order' => 150, 'is_required' => true],
        ['code' => 'MASTER', 'name' => 'Mastering', 'sort_order' => 160, 'is_required' => true],
        ['code' => 'DELIVERY', 'name' => 'Final Delivery', 'sort_order' => 170, 'is_required' => true],
    ];

    public const DEFAULT_QC_CHECKS = [
        ['check_code' => 'RES', 'label' => 'Correct resolution', 'is_required' => true],
        ['check_code' => 'FPS', 'label' => 'Correct frame rate', 'is_required' => true],
        ['check_code' => 'DUR', 'label' => 'Correct duration', 'is_required' => true],
        ['check_code' => 'SYNC', 'label' => 'Audio synchronization', 'is_required' => true],
        ['check_code' => 'BLACK', 'label' => 'No unintended black frames', 'is_required' => true],
        ['check_code' => 'TITLES', 'label' => 'Titles and credits checked', 'is_required' => false],
    ];

    public function ensurePipeline(string $workspaceId, Project $project): PostProductionPipeline
    {
        $pipeline = PostProductionPipeline::forWorkspace($workspaceId)->where('project_id', $project->id)->first();
        if (! $pipeline) {
            $now = now();
            DB::table('postproduction_pipelines')->insertOrIgnore([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $workspaceId,
                'project_id' => $project->id,
                'next_item_number' => 1,
                'next_handoff_number' => 1,
                'next_deliverable_number' => 1,
                'version' => 1,
                'created_by' => auth()->id(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $pipeline = PostProductionPipeline::forWorkspace($workspaceId)->where('project_id', $project->id)->firstOrFail();
        }

        $count = PostProductionStage::forWorkspace($workspaceId)->where('pipeline_id', $pipeline->id)->count();
        if ($count < count(self::DEFAULT_STAGES)) {
            $now = now();
            $rows = [];
            foreach (self::DEFAULT_STAGES as $st) {
                $rows[] = [
                    'id' => Str::uuid7()->toString(),
                    'workspace_id' => $workspaceId,
                    'project_id' => $project->id,
                    'pipeline_id' => $pipeline->id,
                    'code' => $st['code'],
                    'name' => $st['name'],
                    'sort_order' => $st['sort_order'],
                    'is_required' => $st['is_required'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            DB::table('postproduction_stages')->insertOrIgnore($rows);
        }

        return $pipeline;
    }

    /**
     * Authoritative progress calculations (excludes archived & cancelled).
     * Never combines unrelated metrics into a fabricated score.
     *
     * @return array<string, mixed>
     */
    public function progress(string $workspaceId, Project $project): array
    {
        $items = PostProductionWorkItem::forWorkspace($workspaceId)
            ->where('project_id', $project->id)
            ->whereNull('archived_at')
            ->where('status', '!=', 'cancelled')
            ->get(['status']);

        $totalItems = $items->count();
        $completed = $items->where('status', 'completed')->count();
        $approvedOnly = $items->where('status', 'approved')->count();
        $inReview = $items->where('status', 'submitted_for_review')->count();
        $changesReq = $items->where('status', 'changes_requested')->count();

        $completionPct = $totalItems > 0 ? round(($completed / $totalItems) * 100, 1) : null;
        $approvedOrCompletedPct = $totalItems > 0 ? round((($completed + $approvedOnly) / $totalItems) * 100, 1) : null;

        $deliverables = Deliverable::forWorkspace($workspaceId)
            ->where('project_id', $project->id)
            ->whereNull('archived_at')
            ->where('status', '!=', 'cancelled')
            ->get(['status']);

        $totalDeliv = $deliverables->count();
        $deliveredOrAccepted = $deliverables->whereIn('status', ['delivered', 'accepted'])->count();
        $accepted = $deliverables->where('status', 'accepted')->count();
        $qcFailed = $deliverables->where('status', 'qc_failed')->count();

        return [
            'work_items_total' => $totalItems,
            'work_items_completed' => $completed,
            'work_items_approved' => $approvedOnly,
            'work_items_in_review' => $inReview,
            'work_items_changes_requested' => $changesReq,
            'completion_percent' => $completionPct,
            'approved_or_completed_percent' => $approvedOrCompletedPct,
            'deliverables_total' => $totalDeliv,
            'deliverables_delivered' => $deliveredOrAccepted,
            'deliverables_accepted' => $accepted,
            'deliverables_qc_failed' => $qcFailed,
            'delivery_percent' => $totalDeliv > 0 ? round(($deliveredOrAccepted / $totalDeliv) * 100, 1) : null,
            'acceptance_percent' => $totalDeliv > 0 ? round(($accepted / $totalDeliv) * 100, 1) : null,
        ];
    }

    public function recordStatus(string $workspaceId, string $projectId, string $entityType, string $entityId, ?string $from, string $to, ?string $reason = null): void
    {
        $h = new PostProductionStatusHistory;
        $h->forceFill([
            'id' => Str::uuid7()->toString(),
            'workspace_id' => $workspaceId,
            'project_id' => $projectId,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'from_status' => $from,
            'to_status' => $to,
            'reason' => $reason,
            'actor_id' => auth()->id(),
            'created_at' => now(),
        ])->save();
    }
}
