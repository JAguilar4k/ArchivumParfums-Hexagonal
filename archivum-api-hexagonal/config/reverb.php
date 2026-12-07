<?php

declare(strict_types=1);

$appId = env('REVERB_APP_ID');
$appKey = env('REVERB_APP_KEY');
$appSecret = env('REVERB_APP_SECRET');
$webHost = parse_url((string) env('ARCHIVUM_WEB_ORIGIN', 'http://localhost:5173'), PHP_URL_HOST);

return [
    'default' => 'reverb',

    'servers' => [
        'reverb' => [
            'host' => env('REVERB_SERVER_HOST', '127.0.0.1'),
            'port' => env('REVERB_SERVER_PORT', 8080),
            // Caddy terminates TLS, so Reverb listens over HTTP on loopback.
            'hostname' => null,
            'scaling' => ['enabled' => false],
            'pulse_ingest_interval' => 15,
        ],
    ],

    'apps' => [
        'provider' => 'config',

        'apps' => filled($appId) && filled($appKey) && filled($appSecret) ? [
            [
                'app_id' => $appId,
                'key' => $appKey,
                'secret' => $appSecret,
                'allowed_origins' => is_string($webHost) ? [$webHost] : [],
                'ping_interval' => 60,
                'max_message_size' => 10_000,
                'accept_client_events_from' => 'none',
            ],
        ] : [],
    ],
];
