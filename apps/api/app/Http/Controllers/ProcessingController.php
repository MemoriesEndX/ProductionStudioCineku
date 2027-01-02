<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesProject;
use App\Models\AssetVersion;
use App\Models\AssetVersionMediaMetadata;
use App\Models\DerivedAssetArtifact;
use App\Models\MediaProcessingRequest;
use App\Services\Assets\AssetStorageService;
use App\Services\Processing\ProcessingService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProcessingController
{
    use ResolvesProject;

    public function __construct(
        private TenantContext $c,
        private ProcessingService $processing,
        private AssetStorageService $storage,
    ) {}

    public function overview(Request $request): JsonResponse
    {
        $workspace = $this->c->workspace;
        Gate::authorize('perform', [$workspace, 'processing.view']);

        $counts = MediaProcessingRequest::forWorkspace($workspace->id)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $artifactsCount = DerivedAssetArtifact::forWorkspace($workspace->id)
            ->where('status', 'ready')
            ->count();

        $totalDerivedBytes = (int) DerivedAssetArtifact::forWorkspace($workspace->id)
            ->where('status', 'ready')
            ->sum('byte_size');

        return response()->json([
            'data' => [
                'jobs_by_status' => [
                    'queued' => (int) ($counts['queued'] ?? 0),
                    'running' => (int) ($counts['running'] ?? 0),
                    'retry_scheduled' => (int) ($counts['retry_scheduled'] ?? 0),
                    'succeeded' => (int) ($counts['succeeded'] ?? 0),
                    'failed' => (int) ($counts['failed'] ?? 0),
                    'cancellation_requested' => (int) ($counts['cancellation_requested'] ?? 0),
                    'cancelled' => (int) ($counts['cancelled'] ?? 0),
                ],
                'ready_artifacts_count' => $artifactsCount,
                'derived_bytes_total' => $totalDerivedBytes,
            ],
        ]);
    }

    public function index(Request $request, string $workspace, string $project): JsonResponse
    {
        $ws = $this->c->workspace;
        $proj = $this->resolveProject($this->c, $project);
        Gate::authorize('perform', [$ws, 'processing.view']);

        $query = MediaProcessingRequest::forWorkspace($ws->id)
            ->where('project_id', $proj->id)
            ->with(['asset:id,display_name,original_filename,category,lifecycle_state', 'assetVersion:id,version_number,mime_type,byte_size']);

        if ($status = $request->query('status')) {
            $allowed = ['queued', 'running', 'retry_scheduled', 'succeeded', 'failed', 'cancellation_requested', 'cancelled'];
            if (in_array($status, $allowed, true)) {
                $query->where('status', $status);
            }
        }
        if ($jobType = $request->query('job_type')) {
            $query->where('job_type', (string) $jobType);
        }
        if ($versionId = $request->query('asset_version_id')) {
            $query->where('asset_version_id', (string) $versionId);
        }

        $perPage = min(max((int) $request->query('per_page', 25), 1), 100);
        $paginated = $query->orderByDesc('created_at')->paginate($perPage);

        return response()->json([
            'data' => $paginated->items(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
            ],
        ]);
    }

    public function show(Request $request, string $workspace, string $project, string $processingRequest): JsonResponse
    {
        $ws = $this->c->workspace;
        $proj = $this->resolveProject($this->c, $project);
        Gate::authorize('perform', [$ws, 'processing.view']);

        $req = MediaProcessingRequest::forWorkspace($ws->id)
            ->where('project_id', $proj->id)
            ->with(['asset:id,display_name,original_filename,category,lifecycle_state', 'assetVersion:id,version_number,mime_type,byte_size,checksum_sha256'])
            ->findOrFail($processingRequest);

        $artifacts = DerivedAssetArtifact::forWorkspace($ws->id)
            ->where('processing_request_id', $req->id)
            ->where('status', 'ready')
            ->get(['id', 'artifact_type', 'processor_profile', 'processor_version', 'byte_size', 'mime_type', 'checksum_sha256', 'width', 'height', 'duration_ms', 'metadata', 'registered_at']);

        return response()->json([
            'data' => [
                'request' => $req,
                'artifacts' => $artifacts,
            ],
        ]);
    }

    public function store(Request $request, string $workspace, string $project, string $version): JsonResponse
    {
        $ws = $this->c->workspace;
        $proj = $this->resolveProject($this->c, $project);
        Gate::authorize('perform', [$ws, 'processing.request']);

        $validated = $request->validate([
            'job_type' => ['required', 'string', 'in:media_metadata,image_thumbnail,video_thumbnail,video_proxy,audio_waveform'],
            'processor_profile' => ['nullable', 'string', 'max:64'],
            'is_reprocess' => ['sometimes', 'boolean'],
        ]);

        $assetVersion = AssetVersion::forWorkspace($ws->id)
            ->where('project_id', $proj->id)
            ->findOrFail($version);

        $req = $this->processing->requestProcessing(
            $ws,
            $proj,
            $assetVersion,
            $validated['job_type'],
            (int) $request->user()->id,
            $validated['processor_profile'] ?? null,
            (bool) ($validated['is_reprocess'] ?? false),
            $request->header('Idempotency-Key'),
        );

        return response()->json(['data' => $req], 201);
    }

    public function cancel(Request $request, string $workspace, string $project, string $processingRequest): JsonResponse
    {
        $ws = $this->c->workspace;
        $proj = $this->resolveProject($this->c, $project);
        Gate::authorize('perform', [$ws, 'processing.cancel']);

        $req = MediaProcessingRequest::forWorkspace($ws->id)
            ->where('project_id', $proj->id)
            ->findOrFail($processingRequest);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:280'],
        ]);

        $updated = $this->processing->requestCancellation(
            $ws,
            $req,
            (int) $request->user()->id,
            $validated['reason'] ?? null,
        );

        return response()->json(['data' => $updated]);
    }

    public function retry(Request $request, string $workspace, string $project, string $processingRequest): JsonResponse
    {
        $ws = $this->c->workspace;
        $proj = $this->resolveProject($this->c, $project);
        Gate::authorize('perform', [$ws, 'processing.retry']);

        $req = MediaProcessingRequest::forWorkspace($ws->id)
            ->where('project_id', $proj->id)
            ->findOrFail($processingRequest);

        $updated = $this->processing->retryFailed($ws, $req, (int) $request->user()->id);

        return response()->json(['data' => $updated]);
    }

    public function mediaMetadata(Request $request, string $workspace, string $project, string $version): JsonResponse
    {
        $ws = $this->c->workspace;
        $proj = $this->resolveProject($this->c, $project);
        Gate::authorize('perform', [$ws, 'assets.view']);

        $meta = AssetVersionMediaMetadata::forWorkspace($ws->id)
            ->where('project_id', $proj->id)
            ->where('asset_version_id', $version)
            ->first();

        return response()->json(['data' => $meta]);
    }

    public function artifacts(Request $request, string $workspace, string $project, string $version): JsonResponse
    {
        $ws = $this->c->workspace;
        $proj = $this->resolveProject($this->c, $project);
        Gate::authorize('perform', [$ws, 'assets.view']);

        $items = DerivedAssetArtifact::forWorkspace($ws->id)
            ->where('project_id', $proj->id)
            ->where('asset_version_id', $version)
            ->where('status', 'ready')
            ->get(['id', 'asset_id', 'asset_version_id', 'artifact_type', 'processor_profile', 'processor_version', 'byte_size', 'mime_type', 'checksum_sha256', 'width', 'height', 'duration_ms', 'metadata', 'registered_at']);

        return response()->json(['data' => $items]);
    }

    public function streamArtifact(Request $request, string $workspace, string $project, string $artifact): StreamedResponse
    {
        $ws = $this->c->workspace;
        $proj = $this->resolveProject($this->c, $project);
        Gate::authorize('perform', [$ws, 'assets.view']);

        $rec = DerivedAssetArtifact::forWorkspace($ws->id)
            ->where('project_id', $proj->id)
            ->where('status', 'ready')
            ->findOrFail($artifact);

        $range = $request->header('Range');
        $obj = $this->storage->getObjectRange($rec->object_key, $range);

        $headers = [
            'Content-Type' => $rec->mime_type,
            'Content-Length' => (string) $obj['content_length'],
            'Accept-Ranges' => 'bytes',
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($obj['content_range']) {
            $headers['Content-Range'] = $obj['content_range'];
        }

        return response()->stream(function () use ($obj) {
            $body = $obj['body'];
            while (! $body->eof()) {
                echo $body->read(65536);
            }
        }, $obj['status'], $headers);
    }
}
