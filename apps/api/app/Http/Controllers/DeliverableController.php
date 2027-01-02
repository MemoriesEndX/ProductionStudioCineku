<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesProject;
use App\Models\Deliverable;
use App\Models\DeliverableDelivery;
use App\Models\DeliverableQualityCheck;
use App\Models\PostProductionPipeline;
use App\Models\PostProductionVersion;
use App\Services\PostProductionService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DeliverableController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c, private PostProductionService $pp) {}

    public function index(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'postproduction.view']);

        $rows = Deliverable::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->whereNull('archived_at')
            ->with(['checks', 'deliveries'])
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function store(Request $r, string $workspace, string $projectId)
    {
        $validated = $r->validate([
            'title' => ['required', 'string', 'max:200'],
            'deliverable_type' => ['nullable', 'string', 'max:32'],
            'source_version_id' => ['nullable', 'uuid'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'spec_json' => ['nullable', 'array'],
        ]);

        $deliv = DB::transaction(function () use ($projectId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'deliverables.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot create deliverables.');

            $pipe = $this->pp->ensurePipeline($this->c->workspace->id, $project);
            $pipe = PostProductionPipeline::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($pipe->id);

            if (! empty($validated['source_version_id'])) {
                PostProductionVersion::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($validated['source_version_id']);
            }

            $num = (int) $pipe->next_deliverable_number;
            $pipe->next_deliverable_number = $num + 1;
            $pipe->save();

            $deliv = new Deliverable;
            $deliv->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'pipeline_id' => $pipe->id,
                'deliverable_code' => sprintf('DLV-%04d', $num),
                'title' => trim($validated['title']),
                'deliverable_type' => $validated['deliverable_type'] ?? 'picture_master',
                'source_version_id' => $validated['source_version_id'] ?? null,
                'due_date' => $validated['due_date'] ?? null,
                'status' => 'ready_for_qc',
                'spec_json' => $validated['spec_json'] ?? [],
                'spec_verification_status' => 'required',
                'version' => 1,
                'created_by' => auth()->id(),
            ])->save();

            foreach (PostProductionService::DEFAULT_QC_CHECKS as $chk) {
                $qc = new DeliverableQualityCheck;
                $qc->forceFill([
                    'id' => Str::uuid7()->toString(),
                    'workspace_id' => $this->c->workspace->id,
                    'project_id' => $project->id,
                    'deliverable_id' => $deliv->id,
                    'check_code' => $chk['check_code'],
                    'label' => $chk['label'],
                    'is_required' => $chk['is_required'],
                    'status' => 'pending',
                ])->save();
            }

            SecurityAudit::record($this->c->workspace, 'deliverable.created', $deliv->id, [], ['title' => $deliv->title], ['entity_title' => $deliv->deliverable_code]);

            return $deliv->load('checks');
        });

        return response()->json(['data' => $deliv], 201);
    }

    public function updateQc(Request $r, string $workspace, string $projectId, string $deliverableId, string $checkId)
    {
        abort_unless(Str::isUuid($deliverableId) && Str::isUuid($checkId), 404);
        $validated = $r->validate([
            'status' => ['required', 'string', Rule::in(['pending', 'passed', 'failed', 'not_applicable'])],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $deliv = DB::transaction(function () use ($projectId, $deliverableId, $checkId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'deliverables.qc']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot update QC.');

            $deliv = Deliverable::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($deliverableId);
            $check = DeliverableQualityCheck::forWorkspace($this->c->workspace->id)->where('deliverable_id', $deliv->id)->lockForUpdate()->findOrFail($checkId);

            if (in_array($validated['status'], ['failed', 'not_applicable'], true)) {
                abort_if(empty(trim((string) ($validated['notes'] ?? ''))), 422, 'Failed or N/A QC check requires notes.');
            }

            $check->status = $validated['status'];
            $check->notes = $validated['notes'] ?? null;
            $check->checked_by = auth()->id();
            $check->checked_at = now();
            $check->save();

            $requiredChecks = DeliverableQualityCheck::forWorkspace($this->c->workspace->id)
                ->where('deliverable_id', $deliv->id)
                ->where('is_required', true)
                ->get();

            if ($requiredChecks->contains('status', 'failed')) {
                $deliv->status = 'qc_failed';
            } elseif ($requiredChecks->every(fn ($c) => in_array($c->status, ['passed', 'not_applicable'], true))) {
                $deliv->status = 'ready_for_delivery';
            } else {
                $deliv->status = 'ready_for_qc';
            }
            $deliv->version = (int) $deliv->version + 1;
            $deliv->save();

            SecurityAudit::record($this->c->workspace, 'deliverable.qc_updated', $deliv->id, [], [], ['entity_title' => "{$deliv->deliverable_code} {$check->check_code}"]);

            return $deliv->load('checks');
        });

        return response()->json(['data' => $deliv]);
    }

    public function deliver(Request $r, string $workspace, string $projectId, string $deliverableId)
    {
        abort_unless(Str::isUuid($deliverableId), 404);
        $validated = $r->validate([
            'recipient_label' => ['required', 'string', 'max:160'],
            'delivery_method' => ['nullable', 'string', 'max:80'],
            'reference_code' => ['nullable', 'string', 'max:120'],
        ]);

        $delivery = DB::transaction(function () use ($projectId, $deliverableId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'deliverables.deliver']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot deliver deliverables.');

            $deliv = Deliverable::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($deliverableId);
            abort_if($deliv->status !== 'ready_for_delivery', 409, 'Deliverable cannot be delivered until all mandatory QC checks pass.');

            $delivery = new DeliverableDelivery;
            $delivery->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'deliverable_id' => $deliv->id,
                'source_version_id' => $deliv->source_version_id,
                'recipient_label' => trim($validated['recipient_label']),
                'delivery_method' => $validated['delivery_method'] ?? null,
                'reference_code' => $validated['reference_code'] ?? null,
                'status' => 'delivered',
                'delivered_by' => auth()->id(),
                'delivered_at' => now(),
                'created_at' => now(),
            ])->save();

            $deliv->status = 'delivered';
            $deliv->version = (int) $deliv->version + 1;
            $deliv->save();

            SecurityAudit::record($this->c->workspace, 'deliverable.delivered', $deliv->id, [], [], ['entity_title' => $deliv->deliverable_code]);

            return $delivery;
        });

        return response()->json(['data' => $delivery], 201);
    }

    public function acceptDelivery(Request $r, string $workspace, string $projectId, string $deliverableId, string $deliveryId)
    {
        abort_unless(Str::isUuid($deliverableId) && Str::isUuid($deliveryId), 404);
        $delivery = DB::transaction(function () use ($projectId, $deliverableId, $deliveryId) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'deliverables.deliver']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot accept deliveries.');

            $deliv = Deliverable::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($deliverableId);
            $delivery = DeliverableDelivery::forWorkspace($this->c->workspace->id)->where('deliverable_id', $deliv->id)->lockForUpdate()->findOrFail($deliveryId);
            $delivery->status = 'accepted';
            $delivery->accepted_by = auth()->id();
            $delivery->accepted_at = now();
            $delivery->save();

            $deliv->status = 'accepted';
            $deliv->version = (int) $deliv->version + 1;
            $deliv->save();

            SecurityAudit::record($this->c->workspace, 'deliverable.accepted', $deliv->id, [], [], ['entity_title' => $deliv->deliverable_code]);

            return $delivery;
        });

        return response()->json(['data' => $delivery]);
    }
}
