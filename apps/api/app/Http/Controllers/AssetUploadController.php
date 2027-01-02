<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesProject;
use App\Models\AssetUploadSession;
use App\Services\Assets\AssetStorageService;
use App\Services\Assets\AssetUploadService;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AssetUploadController
{
    use ResolvesProject;

    public function __construct(
        private TenantContext $c,
        private AssetUploadService $uploads,
        private AssetStorageService $storage,
    ) {}

    public function index(string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'assets.view']);

        $sessions = AssetUploadSession::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        return response()->json(['data' => $sessions]);
    }

    public function initiate(Request $r, string $workspace, string $projectId)
    {
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'assets.upload']);

        $validated = $r->validate([
            'original_filename' => ['required', 'string', 'max:240'],
            'display_name' => ['nullable', 'string', 'max:200'],
            'category' => ['nullable', 'string', Rule::in(config('assets.categories', []))],
            'declared_mime_type' => ['nullable', 'string', 'max:160'],
            'expected_byte_size' => ['required', 'integer', 'min:0'],
            'expected_checksum' => ['nullable', 'string', 'size:64'],
            'upload_method' => ['nullable', 'string', Rule::in(['single_part', 'multipart'])],
            'part_size_bytes' => ['nullable', 'integer', 'min:5242880', 'max:67108864'],
            'folder_id' => ['nullable', 'uuid'],
            'asset_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'manual_metadata' => ['nullable', 'array'],
        ]);

        $idempotencyKey = $r->header('Idempotency-Key');
        $result = $this->uploads->initiate(
            $this->c->workspace,
            $project,
            (int) auth()->id(),
            $validated,
            $idempotencyKey ? trim($idempotencyKey) : null,
            $r->getSchemeAndHttpHost(),
        );

        return response()->json(['data' => $result], 201);
    }

    /**
     * Bounded streaming single-part upload through Laravel (for small files or fallback).
     */
    public function uploadDirect(Request $r, string $workspace, string $projectId, string $sessionId)
    {
        abort_unless(Str::isUuid($sessionId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'assets.upload']);

        $session = AssetUploadSession::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->with('object')
            ->findOrFail($sessionId);

        abort_if($session->actor_id !== (int) auth()->id(), 403, 'Upload session belongs to another user.');
        abort_if($session->upload_method !== 'single_part', 422, 'Use multipart part signing for multipart sessions.');
        abort_if(! in_array($session->status, ['initiated', 'uploading'], true), 409, 'Upload session is not open.');
        abort_if($session->expires_at->isPast(), 409, 'Upload session has expired.');

        $stream = $r->getContent(true);
        $meta = stream_get_meta_data($stream);
        unset($meta);
        $size = (int) $r->header('Content-Length', '0');
        abort_if($size > (int) config('assets.max_single_part_bytes', 25 * 1024 * 1024), 413, 'Payload exceeds direct single-part upload limit.');

        $this->storage->ensureBucketExists();
        $targetKey = $session->staging_object_key ?: $session->object->object_key;
        $etag = $this->storage->putObjectStream(
            $targetKey,
            $stream,
            $session->declared_mime_type,
            $size > 0 ? $size : (int) $session->expected_byte_size,
        );

        $session->status = 'uploaded';
        $session->save();
        $session->object->etag = $etag;
        $session->object->storage_state = 'stored';
        $session->object->save();

        return response()->json(['data' => ['session_id' => $session->id, 'status' => 'uploaded', 'etag' => $etag]]);
    }

    public function signParts(Request $r, string $workspace, string $projectId, string $sessionId)
    {
        abort_unless(Str::isUuid($sessionId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'assets.upload']);

        $session = AssetUploadSession::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->with('object')
            ->findOrFail($sessionId);

        abort_if($session->actor_id !== (int) auth()->id(), 403, 'Upload session belongs to another user.');

        $validated = $r->validate([
            'part_numbers' => ['required', 'array', 'min:1', 'max:20'],
            'part_numbers.*' => ['required', 'integer', 'min:1', 'max:10000'],
        ]);

        $parts = $this->uploads->signParts(
            $this->c->workspace,
            $session,
            $validated['part_numbers'],
            $r->getSchemeAndHttpHost(),
        );

        return response()->json(['data' => ['parts' => $parts]]);
    }

    public function multipartStatus(string $workspace, string $projectId, string $sessionId)
    {
        abort_unless(Str::isUuid($sessionId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'assets.upload']);

        $session = AssetUploadSession::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->with('object')
            ->findOrFail($sessionId);

        abort_if($session->actor_id !== (int) auth()->id(), 403, 'Upload session belongs to another user.');

        return response()->json(['data' => $this->uploads->multipartStatus($session)]);
    }

    public function finalize(Request $r, string $workspace, string $projectId, string $sessionId)
    {
        abort_unless(Str::isUuid($sessionId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'assets.upload']);

        $session = AssetUploadSession::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->with('object')
            ->findOrFail($sessionId);

        abort_if($session->actor_id !== (int) auth()->id(), 403, 'Upload session belongs to another user.');

        $validated = $r->validate([
            'parts' => ['nullable', 'array', 'max:1000'],
            'parts.*.part_number' => ['required', 'integer', 'min:1'],
            'parts.*.etag' => ['required', 'string', 'max:128'],
        ]);

        $version = $this->uploads->finalize($this->c->workspace, $project, $session, $validated['parts'] ?? null);

        return response()->json(['data' => $version]);
    }

    public function abort(Request $r, string $workspace, string $projectId, string $sessionId)
    {
        abort_unless(Str::isUuid($sessionId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'assets.upload']);

        $session = AssetUploadSession::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->findOrFail($sessionId);

        abort_if($session->actor_id !== (int) auth()->id() && ! Gate::allows('perform', [$this->c->workspace, 'assets.manage']), 403);

        $validated = $r->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $aborted = $this->uploads->abort($this->c->workspace, $session, $validated['reason'] ?? null);

        return response()->json(['data' => $aborted]);
    }
}
