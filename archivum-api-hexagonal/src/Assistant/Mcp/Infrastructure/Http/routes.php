<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Src\Assistant\Mcp\Infrastructure\ArchivumServer;
use Src\Shared\Infrastructure\RateLimitsServiceProvider;

// A group, so the token is checked before the middleware of the MCP package reads the message.
Route::middleware([
    'auth:asistente',
    'abilities:'.ArchivumServer::ABILITY,
    'throttle:'.RateLimitsServiceProvider::ASSISTANT,
    'business:assistant,read-only',
])->group(function (): void {
    Mcp::web('mcp', ArchivumServer::class)->name('mcp');
});
