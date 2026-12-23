<?php

declare(strict_types=1);

return [

    'stateful' => [],

    'guard' => [],

    // Every token carries its own expires_at. A limit here would also cut the tokens of the assistants, which last longer (#187).
    'expiration' => null,

    // Minutes a session lasts, a week so it stays open; POST /sesiones/actual/renovacion swaps a valid token for a new one (#103).
    'session_minutes' => (int) env('SANCTUM_EXPIRATION', 10080),

    'routes' => false,

];
