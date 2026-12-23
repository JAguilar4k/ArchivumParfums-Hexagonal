<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Src\Shared\Infrastructure\Console\PruneCacheCommand;
use Src\Shared\Infrastructure\Console\SweepExpirationsCommand;
use Src\Shared\Infrastructure\Console\SyncCalendarsCommand;
use Src\Shared\Infrastructure\Http\Controllers\HealthController;
use Src\Shared\Infrastructure\Http\Middleware\AssignRequestId;
use Src\Shared\Infrastructure\Http\Middleware\RedirectToHttps;
use Src\Shared\Infrastructure\Http\Middleware\SetSecurityHeaders;
use Src\Shared\Infrastructure\Http\Problem\ProblemDetailsRenderer;
use Src\Shared\Infrastructure\Tenancy\ScopeRequestToBusiness;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        apiPrefix: 'api/v1',
        then: function (): void {
            Route::redirect('/', '/api/v1', 302);
            Route::get('/up', HealthController::class)->name('health');
        },
    )
    ->withCommands([PruneCacheCommand::class, SweepExpirationsCommand::class, SyncCalendarsCommand::class])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AssignRequestId::class);
        // After the trusted proxies and CORS of the global stack, so the request already knows it came through HTTPS.
        $middleware->append([SetSecurityHeaders::class, RedirectToHttps::class]);
        $middleware->redirectGuestsTo(null);
        $middleware->preventRequestsDuringMaintenance(except: ['/up']);
        $middleware->trimStrings(except: ['contrasena']);

        $middleware->alias([
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
            'business' => ScopeRequestToBusiness::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(new ProblemDetailsRenderer);
    })->create();
