<?php

declare(strict_types=1);

return [
    // Livewire needs a session for CSRF protection. The API does not have a sessions table.
    'driver' => env('SESSION_DRIVER', 'file'),
];
