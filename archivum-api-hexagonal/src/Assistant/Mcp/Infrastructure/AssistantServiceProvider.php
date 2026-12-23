<?php

declare(strict_types=1);

namespace Src\Assistant\Mcp\Infrastructure;

use Illuminate\Support\ServiceProvider;
use Src\Assistant\Mcp\Infrastructure\Console\IssueMcpTokenConsoleCommand;
use Src\Assistant\Mcp\Infrastructure\Tenancy\TokenBusinessContext;
use Src\Shared\Infrastructure\Tenancy\ScopeRequestToBusiness;

final class AssistantServiceProvider extends ServiceProvider
{
    /** Offer the store of the token to the route of the MCP server. */
    public function register(): void
    {
        $this->app->bind(ScopeRequestToBusiness::contextFor(ScopeRequestToBusiness::ASSISTANT), TokenBusinessContext::class);
    }

    /** Register the console command of the module. */
    public function boot(): void
    {
        $this->commands([IssueMcpTokenConsoleCommand::class]);
    }
}
