<?php

return [
    // fake | cloudflare | mux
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
        'fake' => [
            'webhook_secret' => env('FAKE_VIDEO_WEBHOOK_SECRET', 'local-fake-secret'),
        ],
    ],
];
