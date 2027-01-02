<?php

return [
    /*
     | Server-side upload policy for CineKU Digital Asset Management.
     | Extensions and MIME types are validated alongside magic-byte checks
     | where signatures exist. Active web formats (HTML, SVG, JS, executables)
     | are strictly rejected.
     */
    'default_quota_bytes' => (int) env('ASSET_DEFAULT_QUOTA_BYTES', 10_737_418_240), // 10 GiB (binary)
    'max_single_part_bytes' => (int) env('ASSET_MAX_SINGLE_PART_BYTES', 25 * 1024 * 1024), // 25 MiB
    'max_file_bytes' => (int) env('ASSET_MAX_FILE_BYTES', 5 * 1024 * 1024 * 1024), // 5 GiB
    'multipart_part_size_bytes' => (int) env('ASSET_MULTIPART_PART_SIZE_BYTES', 5 * 1024 * 1024), // 5 MiB (S3 minimum)
    'max_multipart_parts' => (int) env('ASSET_MAX_MULTIPART_PARTS', 1000),
    'session_ttl_seconds' => (int) env('ASSET_SESSION_TTL_SECONDS', 3600),
    'presigned_upload_ttl_seconds' => (int) env('ASSET_PRESIGNED_UPLOAD_TTL_SECONDS', 900),
    'presigned_download_ttl_seconds' => (int) env('ASSET_PRESIGNED_DOWNLOAD_TTL_SECONDS', 300),
    'max_folder_depth' => 12,
    'max_filename_length' => 240,
    'max_active_sessions_per_project' => 50,
    'retention_days_before_purge' => (int) env('ASSET_RETENTION_DAYS', 0),
    'malware_scanner' => env('ASSET_MALWARE_SCANNER', 'none'), // 'none' => honestly reported as 'not_scanned'
    'require_malware_scan' => (bool) env('ASSET_REQUIRE_MALWARE_SCAN', false),
    'public_endpoint' => env('AWS_PUBLIC_ENDPOINT'),

    'allowed_extensions' => [
        // Video
        'mp4' => ['mimes' => ['video/mp4'], 'preview' => 'video', 'magic' => 'mp4'],
        'mov' => ['mimes' => ['video/quicktime'], 'preview' => 'download_only', 'magic' => 'mov'],
        'webm' => ['mimes' => ['video/webm'], 'preview' => 'video', 'magic' => 'webm'],
        'mkv' => ['mimes' => ['video/x-matroska'], 'preview' => 'download_only', 'magic' => 'webm'],
        'mxf' => ['mimes' => ['application/mxf', 'application/octet-stream'], 'preview' => 'download_only', 'magic' => null],
        // Audio
        'wav' => ['mimes' => ['audio/wav', 'audio/x-wav', 'audio/wave'], 'preview' => 'audio', 'magic' => 'wav'],
        'mp3' => ['mimes' => ['audio/mpeg', 'audio/mp3'], 'preview' => 'audio', 'magic' => 'mp3'],
        'aac' => ['mimes' => ['audio/aac', 'audio/x-aac'], 'preview' => 'audio', 'magic' => null],
        'flac' => ['mimes' => ['audio/flac'], 'preview' => 'audio', 'magic' => 'flac'],
        'm4a' => ['mimes' => ['audio/mp4', 'audio/x-m4a'], 'preview' => 'audio', 'magic' => 'mp4'],
        // Images
        'jpg' => ['mimes' => ['image/jpeg'], 'preview' => 'image', 'magic' => 'jpeg'],
        'jpeg' => ['mimes' => ['image/jpeg'], 'preview' => 'image', 'magic' => 'jpeg'],
        'png' => ['mimes' => ['image/png'], 'preview' => 'image', 'magic' => 'png'],
        'webp' => ['mimes' => ['image/webp'], 'preview' => 'image', 'magic' => 'webp'],
        'tif' => ['mimes' => ['image/tiff'], 'preview' => 'download_only', 'magic' => 'tiff'],
        'tiff' => ['mimes' => ['image/tiff'], 'preview' => 'download_only', 'magic' => 'tiff'],
        'exr' => ['mimes' => ['image/x-exr', 'application/octet-stream'], 'preview' => 'download_only', 'magic' => 'exr'],
        // Documents & Scripts
        'pdf' => ['mimes' => ['application/pdf'], 'preview' => 'pdf', 'magic' => 'pdf'],
        'txt' => ['mimes' => ['text/plain'], 'preview' => 'text', 'magic' => null],
        'fountain' => ['mimes' => ['text/plain', 'text/x-fountain', 'application/octet-stream'], 'preview' => 'text', 'magic' => null],
        'fdx' => ['mimes' => ['application/xml', 'text/xml', 'application/octet-stream'], 'preview' => 'download_only', 'magic' => null],
        'csv' => ['mimes' => ['text/csv', 'text/plain'], 'preview' => 'download_only', 'magic' => null],
        // Subtitles
        'srt' => ['mimes' => ['text/plain', 'application/x-subrip', 'text/srt'], 'preview' => 'text', 'magic' => null],
        'vtt' => ['mimes' => ['text/vtt', 'text/plain'], 'preview' => 'text', 'magic' => null],
    ],

    'blocked_extensions' => [
        'html', 'htm', 'xhtml', 'svg', 'svgz', 'js', 'mjs', 'cjs', 'php', 'phtml',
        'exe', 'dll', 'bat', 'cmd', 'sh', 'bash', 'ps1', 'vbs', 'jar', 'py', 'rb',
        'pl', 'go', 'bin', 'msi', 'app', 'dmg', 'iso', 'zip', 'rar', '7z', 'tar', 'gz',
    ],

    'categories' => [
        'camera_footage',
        'audio_recording',
        'production_still',
        'reference_image',
        'storyboard',
        'screenplay',
        'production_document',
        'call_sheet',
        'contract_document',
        'editing_output',
        'vfx_output',
        'sound_output',
        'color_grading_output',
        'subtitle',
        'master',
        'promotional_material',
        'other',
    ],

    'sensitive_categories' => [
        'contract_document',
    ],
];
