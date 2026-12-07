<?php

declare(strict_types=1);

return [

    // Only archivum-web may call the API from a browser (#109). As a pattern, because with a single allowed origin the
    // CORS service sends that origin to everybody; this way, another origin gets no Access-Control-Allow-Origin at all.
    'allowed_origins' => [],
    'allowed_origins_patterns' => ['#^'.preg_quote(config()->string('archivum.web_origin'), '#').'$#'],

    // The web client shows the request identifier when it reports an error and, on a 429, how long to wait (#127).
    // The allowed request headers keep the framework default ('*'), so the client can send its own X-Request-Id.
    // With the data of an account it also saves the file under the name that the API gives it (#111).
    'exposed_headers' => ['X-Request-Id', 'Retry-After', 'Content-Disposition'],

];
