<?php

return [
    // local (your own server + ffmpeg) | cloudflare | mux | fake (development/tests only)
    'provider' => env('VIDEO_PROVIDER', 'fake'),

    'webhook_tolerance_seconds' => 300,

    'providers' => [
        'cloudflare' => [
            'account_id' => env('CLOUDFLARE_ACCOUNT_ID'),
            'api_token' => env('CLOUDFLARE_STREAM_API_TOKEN'),
            'webhook_secret' => env('CLOUDFLARE_STREAM_WEBHOOK_SECRET'),
            'customer_subdomain' => env('CLOUDFLARE_STREAM_CUSTOMER_SUBDOMAIN'), // e.g. customer-xxxx.cloudflarestream.com
        ],
        'mux' => [
            'token_id' => env('MUX_TOKEN_ID'),
            'token_secret' => env('MUX_TOKEN_SECRET'),
            'webhook_secret' => env('MUX_WEBHOOK_SECRET'),
            'cors_origin' => env('MUX_CORS_ORIGIN', '*'),
        ],
        // Videos stored and converted on our own server. Uploads (tus, resumable) land in a private folder, ffmpeg
        // converts them to HLS (360p + 720p) and a thumbnail on the public disk, and Nginx serves the files.
        'local' => [
            'incoming_path' => storage_path('app/uploads'),
            'media_disk' => 'public',
            'media_dir' => 'videos',
            'media_url' => rtrim((string) env('MEDIA_URL', rtrim((string) env('APP_URL', 'http://localhost'), '/').'/storage'), '/'),
            'ffmpeg' => env('FFMPEG_PATH', 'ffmpeg'),
            'ffprobe' => env('FFPROBE_PATH', 'ffprobe'),
            'upload_ttl_minutes' => 24 * 60, // slow connections may take hours; resumable for a day
            'min_free_disk_gb' => (float) env('VIDEO_MIN_FREE_DISK_GB', 3),
            'transcode_timeout' => 900,
            'renditions' => [
                ['name' => 'low', 'short_side' => 360, 'bitrate' => '500k', 'maxrate' => '650k'],
                ['name' => 'high', 'short_side' => 720, 'bitrate' => '1500k', 'maxrate' => '1800k'],
            ],
        ],
        'fake' => [
            'webhook_secret' => env('FAKE_VIDEO_WEBHOOK_SECRET', 'local-fake-secret'),
        ],
    ],
];
