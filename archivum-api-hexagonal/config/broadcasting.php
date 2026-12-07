<?php

declare(strict_types=1);

return [
    // Without the credentials of Reverb, the agenda does not update live but the appointments still work.
    'default' => filled(env('REVERB_APP_KEY')) ? env('BROADCAST_CONNECTION', 'null') : 'null',

    'connections' => [
        'reverb' => [
            'driver' => 'reverb',
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'app_id' => env('REVERB_APP_ID'),
            'options' => [
                'host' => env('REVERB_HOST', '127.0.0.1'),
                'port' => env('REVERB_PORT', 8080),
                'scheme' => env('REVERB_SCHEME', 'http'),
                'useTLS' => env('REVERB_SCHEME', 'http') === 'https',
            ],
        ],

        'null' => [
            'driver' => 'null',
        ],
    ],
];
