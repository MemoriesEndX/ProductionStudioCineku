<?php

namespace App\Services\Assets;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Validates filenames, extensions, declared MIME types, and magic bytes.
 * Does NOT claim full codec inspection or malware safety.
 */
class AssetPolicyService
{
    public function sanitizeOriginalFilename(string $filename): string
    {
        $filename = str_replace(["\0", "\r", "\n"], '', $filename);
        $base = basename(str_replace('\\', '/', $filename));
        $base = trim($base);

        if ($base === '' || $base === '.' || $base === '..') {
            throw ValidationException::withMessages(['original_filename' => 'Invalid filename.']);
        }
        if (str_contains($filename, '..') || preg_match('/%2e%2e|%2f|%5c/i', $filename)) {
            throw ValidationException::withMessages(['original_filename' => 'Path traversal sequences are not allowed.']);
        }
        $max = (int) config('assets.max_filename_length', 240);
        if (mb_strlen($base) > $max) {
            throw ValidationException::withMessages(['original_filename' => "Filename exceeds maximum length of {$max}."]);
        }

        return $base;
    }

    public function normalizeName(string $name): string
    {
        return Str::lower(preg_replace('/\s+/', ' ', trim($name)) ?? '');
    }

    /**
     * @return array{extension: string, mime: string, preview: string, magic: ?string}
     */
    public function validateFilePolicy(string $originalFilename, string $declaredMime, int $byteSize): array
    {
        $maxBytes = (int) config('assets.max_file_bytes', 5 * 1024 * 1024 * 1024);
        if ($byteSize < 0) {
            throw ValidationException::withMessages(['expected_byte_size' => 'Byte size cannot be negative.']);
        }
        if ($byteSize > $maxBytes) {
            abort(413, 'File exceeds maximum allowed size.');
        }

        $ext = Str::lower(pathinfo($originalFilename, PATHINFO_EXTENSION));
        if ($ext === '') {
            abort(415, 'File extension is required.');
        }

        $blocked = config('assets.blocked_extensions', []);
        if (in_array($ext, $blocked, true)) {
            abort(415, "File extension .{$ext} is prohibited by security policy.");
        }

        $allowed = config('assets.allowed_extensions', []);
        if (! array_key_exists($ext, $allowed)) {
            abort(415, "File extension .{$ext} is not in the supported allowlist.");
        }

        $rule = $allowed[$ext];
        $mime = Str::lower(trim(explode(';', $declaredMime)[0]));
        if ($mime !== '' && ! in_array($mime, $rule['mimes'], true)) {
            abort(415, "Declared MIME type '{$mime}' is not allowed for .{$ext}.");
        }

        return [
            'extension' => $ext,
            'mime' => $mime !== '' ? $mime : $rule['mimes'][0],
            'preview' => $rule['preview'],
            'magic' => $rule['magic'],
        ];
    }

    public function previewModeForExtension(string $ext): string
    {
        $allowed = config('assets.allowed_extensions', []);

        return $allowed[Str::lower($ext)]['preview'] ?? 'download_only';
    }

    public function matchesMagicSignature(?string $magicType, string $headerBytes): bool
    {
        if ($magicType === null || $magicType === '') {
            return true;
        }
        if ($headerBytes === '') {
            return false;
        }

        return match ($magicType) {
            'jpeg' => str_starts_with($headerBytes, "\xFF\xD8\xFF"),
            'png' => str_starts_with($headerBytes, "\x89PNG\r\n\x1A\n"),
            'webp' => strlen($headerBytes) >= 12 && str_starts_with($headerBytes, 'RIFF') && substr($headerBytes, 8, 4) === 'WEBP',
            'pdf' => str_starts_with($headerBytes, '%PDF-'),
            'wav' => strlen($headerBytes) >= 12 && str_starts_with($headerBytes, 'RIFF') && substr($headerBytes, 8, 4) === 'WAVE',
            'flac' => str_starts_with($headerBytes, 'fLaC'),
            'mp3' => str_starts_with($headerBytes, 'ID3') || (strlen($headerBytes) >= 2 && ord($headerBytes[0]) === 0xFF && (ord($headerBytes[1]) & 0xE0) === 0xE0),
            'mp4', 'mov' => strlen($headerBytes) >= 12 && substr($headerBytes, 4, 4) === 'ftyp',
            'webm' => str_starts_with($headerBytes, "\x1A\x45\xDF\xA3"),
            'tiff' => str_starts_with($headerBytes, "II\x2A\x00") || str_starts_with($headerBytes, "MM\x00\x2A"),
            'exr' => str_starts_with($headerBytes, "\x76\x2F\x31\x01"),
            default => true,
        };
    }

    public function contentDisposition(string $originalFilename, bool $inline = false): string
    {
        $safe = preg_replace('/[^\x20-\x7E]|["\\\\;]/', '_', basename($originalFilename)) ?: 'download';
        $type = $inline ? 'inline' : 'attachment';

        return "{$type}; filename=\"{$safe}\"; filename*=UTF-8''".rawurlencode($originalFilename);
    }

    public function generateObjectKey(string $workspaceId, string $projectId, string $objectId): string
    {
        return "workspaces/{$workspaceId}/projects/{$projectId}/objects/{$objectId}";
    }

    public function generateStagingKey(string $workspaceId, string $projectId, string $sessionId): string
    {
        return "staging/{$workspaceId}/{$projectId}/{$sessionId}";
    }

    public function isSensitiveCategory(string $category): bool
    {
        return in_array($category, config('assets.sensitive_categories', []), true);
    }
}
