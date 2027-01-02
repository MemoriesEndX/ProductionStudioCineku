<?php

return [
    'rabbitmq' => [
        'host' => env('RABBITMQ_HOST', 'rabbitmq'),
        'port' => (int) env('RABBITMQ_PORT', 5672),
        'user' => env('RABBITMQ_USER', ''),
        'password' => env('RABBITMQ_PASSWORD', ''),
        'vhost' => env('RABBITMQ_VHOST', '/'),
    ],
    'engine_url' => env('ENGINE_INTERNAL_URL', 'http://production-engine:8081'),
    'internal_auth_token' => env('INTERNAL_AUTH_TOKEN', ''),
    'processor_version' => '1.0.0',
    'default_max_attempts' => 3,
    'derived_reservation_ttl_seconds' => 3600,
    'estimated_bytes' => [
        'media_metadata' => 0,
        'image_thumbnail' => 262_144,      // 256 KiB
        'video_thumbnail' => 524_288,      // 512 KiB
        'video_proxy' => 50_000_000,       // 50 MB default bounded reservation
        'audio_waveform' => 131_072,       // 128 KiB
        'analytics_projection' => 0,
    ],
    'profiles' => [
        'media_metadata' => 'ffprobe_v1',
        'image_thumbnail' => 'thumb_640x360_jpg',
        'video_thumbnail' => 'thumb_640x360_jpg',
        'video_proxy' => 'proxy_720p_h264',
        'audio_waveform' => 'waveform_120_v1',
        'analytics_projection' => 'metrics_v1',
    ],
];
