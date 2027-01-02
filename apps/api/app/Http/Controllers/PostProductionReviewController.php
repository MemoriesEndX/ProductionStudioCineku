<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesProject;
use App\Models\PostProductionReviewComment;
use App\Models\PostProductionReviewer;
use App\Models\PostProductionReviewRound;
use App\Models\PostProductionVersion;
use App\Models\PostProductionWorkItem;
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

class PostProductionReviewController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c, private PostProductionService $pp) {}

    public function openRound(Request $r, string $workspace, string $projectId, string $itemId)
    {
        abort_unless(Str::isUuid($itemId), 404);
        $validated = $r->validate([
            'version_id' => ['required', 'uuid'],
            'title' => ['required', 'string', 'max:180'],
            'instructions' => ['nullable', 'string', 'max:2000'],
            'reviewer_ids' => ['nullable', 'array', 'max:20'],
            'reviewer_ids.*' => ['integer'],
        ]);

        $round = DB::transaction(function () use ($projectId, $itemId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'postproduction.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot open review rounds.');

            $item = PostProductionWorkItem::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($itemId);
            $ver = PostProductionVersion::forWorkspace($this->c->workspace->id)->where('work_item_id', $item->id)->findOrFail($validated['version_id']);

            $round = new PostProductionReviewRound;
            $round->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'work_item_id' => $item->id,
                'version_id' => $ver->id,
                'title' => trim($validated['title']),
                'instructions' => $validated['instructions'] ?? null,
                'status' => 'open',
                'opened_by' => auth()->id(),
                'opened_at' => now(),
                'version' => 1,
            ])->save();

            foreach (array_unique($validated['reviewer_ids'] ?? []) as $uid) {
                $rev = new PostProductionReviewer;
                $rev->forceFill([
                    'id' => Str::uuid7()->toString(),
                    'workspace_id' => $this->c->workspace->id,
                    'project_id' => $project->id,
                    'review_round_id' => $round->id,
                    'user_id' => (int) $uid,
                    'is_required' => true,
                    'decision' => 'pending',
                ])->save();
            }

            SecurityAudit::record($this->c->workspace, 'postproduction.review_opened', $round->id, [], [], ['entity_title' => $round->title]);

            return $round->load('reviewers');
        });

        return response()->json(['data' => $round], 201);
    }

    public function recordDecision(Request $r, string $workspace, string $projectId, string $roundId)
    {
        abort_unless(Str::isUuid($roundId), 404);
        $validated = $r->validate([
            'decision' => ['required', 'string', Rule::in(['approved', 'changes_requested'])],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $reviewer = DB::transaction(function () use ($projectId, $roundId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'postproduction.review']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot record review decisions.');

            $round = PostProductionReviewRound::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($roundId);
            abort_if($round->status !== 'open', 409, 'Review round is not open.');

            if ($validated['decision'] === 'changes_requested') {
                abort_if(empty(trim((string) ($validated['reason'] ?? ''))), 422, 'Requesting changes requires a reason.');
            }

            $reviewer = PostProductionReviewer::forWorkspace($this->c->workspace->id)
                ->where('review_round_id', $round->id)
                ->where('user_id', auth()->id())
                ->lockForUpdate()
                ->first();
            if (! $reviewer) {
                $reviewer = new PostProductionReviewer;
                $reviewer->forceFill([
                    'id' => Str::uuid7()->toString(),
                    'workspace_id' => $this->c->workspace->id,
                    'project_id' => $project->id,
                    'review_round_id' => $round->id,
                    'user_id' => auth()->id(),
                    'is_required' => false,
                ]);
            }
            $reviewer->decision = $validated['decision'];
            $reviewer->decision_reason = $validated['reason'] ?? null;
            $reviewer->decided_at = now();
            $reviewer->save();

            if ($validated['decision'] === 'changes_requested' && $reviewer->is_required) {
                $round->status = 'changes_requested';
                $round->version = (int) $round->version + 1;
                $round->save();
                $item = PostProductionWorkItem::forWorkspace($this->c->workspace->id)->lockForUpdate()->findOrFail($round->work_item_id);
                $item->status = 'changes_requested';
                $item->version = (int) $item->version + 1;
                $item->save();
            }

            SecurityAudit::record($this->c->workspace, 'postproduction.review_decision_recorded', $round->id, [], [], ['entity_title' => $validated['decision']]);

            return $reviewer;
        });

        return response()->json(['data' => $reviewer]);
    }

    public function addComment(Request $r, string $workspace, string $projectId, string $roundId)
    {
        abort_unless(Str::isUuid($roundId), 404);
        $validated = $r->validate([
            'body' => ['required', 'string', 'max:2000'],
            'category' => ['nullable', 'string', 'max:24'],
            'priority' => ['nullable', 'string', Rule::in(['low', 'medium', 'high', 'urgent'])],
            'timecode' => ['nullable', 'string', 'max:20'],
            'frame_position' => ['nullable', 'integer', 'min:0'],
            'frame_end' => ['nullable', 'integer', 'min:0'],
        ]);

        $comment = DB::transaction(function () use ($projectId, $roundId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'postproduction.review']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot add review comments.');

            $round = PostProductionReviewRound::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($roundId);
            $ver = PostProductionVersion::forWorkspace($this->c->workspace->id)->findOrFail($round->version_id);

            $framePos = $validated['frame_position'] ?? null;
            if ($framePos === null && ! empty($validated['timecode'])) {
                try {
                    $framePos = TimecodeService::parseTimecodeToFrames($validated['timecode'], $ver->fps_num, $ver->fps_den);
                } catch (\InvalidArgumentException $e) {
                    abort(422, $e->getMessage());
                }
            }
            $frameEnd = $validated['frame_end'] ?? null;
            abort_if($framePos !== null && $frameEnd !== null && $frameEnd < $framePos, 422, 'End frame must be >= start frame.');

            $comment = new PostProductionReviewComment;
            $comment->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'review_round_id' => $round->id,
                'version_id' => $ver->id,
                'author_id' => auth()->id(),
                'category' => $validated['category'] ?? 'general',
                'priority' => $validated['priority'] ?? 'medium',
                'body' => trim($validated['body']),
                'frame_position' => $framePos,
                'frame_end' => $frameEnd,
                'status' => 'open',
            ])->save();

            // Confidentiality: comment body text excluded from audit logs
            SecurityAudit::record($this->c->workspace, 'postproduction.comment_added', $comment->id, [], [], ['entity_title' => $comment->category]);

            return $comment;
        });

        return response()->json(['data' => $comment], 201);
    }

    public function updateCommentStatus(Request $r, string $workspace, string $projectId, string $commentId)
    {
        abort_unless(Str::isUuid($commentId), 404);
        $validated = $r->validate(['status' => ['required', 'string', Rule::in(['open', 'addressed', 'resolved', 'reopened'])]]);

        $comment = DB::transaction(function () use ($projectId, $commentId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'postproduction.review']);
            $comment = PostProductionReviewComment::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($commentId);
            $comment->status = $validated['status'];
            $comment->save();
            SecurityAudit::record($this->c->workspace, 'postproduction.comment_status_changed', $comment->id, [], [], ['entity_title' => $comment->status]);

            return $comment;
        });

        return response()->json(['data' => $comment]);
    }

    public function approveVersion(Request $r, string $workspace, string $projectId, string $itemId, string $versionId)
    {
        abort_unless(Str::isUuid($itemId) && Str::isUuid($versionId), 404);
        $validated = $r->validate([
            'expected_item_version' => ['required', 'integer', 'min:1'],
            'picture_lock' => ['nullable', 'boolean'],
        ]);

        $item = DB::transaction(function () use ($projectId, $itemId, $versionId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'postproduction.approve']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot approve versions.');

            $item = PostProductionWorkItem::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($itemId);
            abort_if((int) $item->version !== (int) $validated['expected_item_version'], 409, 'Work item version conflict.');

            $ver = PostProductionVersion::forWorkspace($this->c->workspace->id)->where('work_item_id', $item->id)->lockForUpdate()->findOrFail($versionId);

            // Enforce blocking change requests from required reviewers
            $hasBlocking = PostProductionReviewRound::forWorkspace($this->c->workspace->id)
                ->where('version_id', $ver->id)
                ->where('status', 'changes_requested')
                ->exists();
            abort_if($hasBlocking, 409, 'Cannot approve version while a blocking change request is active.');

            // Supersede previous approved version without altering its snapshot
            PostProductionVersion::forWorkspace($this->c->workspace->id)
                ->where('work_item_id', $item->id)
                ->where('status', 'approved')
                ->where('id', '!=', $ver->id)
                ->update(['status' => 'superseded']);

            $ver->status = 'approved';
            $ver->approved_by = auth()->id();
            $ver->approved_at = now();
            $ver->save();

            $item->approved_version_id = $ver->id;
            $item->status = 'approved';
            if (! empty($validated['picture_lock'])) {
                $item->is_picture_lock = true;
                $item->picture_locked_at = now();
            }
            $item->version = (int) $item->version + 1;
            $item->save();

            $this->pp->recordStatus($this->c->workspace->id, $project->id, 'version', $ver->id, 'submitted', 'approved');
            SecurityAudit::record($this->c->workspace, 'postproduction.version_approved', $ver->id, [], [], ['entity_title' => "{$item->item_code} {$ver->label}"]);
            OutboxService::record($this->c->workspace, 'postproduction.version_approved', $ver->id, ['project_id' => $project->id, 'work_item_id' => $item->id, 'version_id' => $ver->id], $project->id);

            return $item->load('versions');
        });

        return response()->json(['data' => $item]);
    }
}
