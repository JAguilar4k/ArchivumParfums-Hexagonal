<?php

declare(strict_types=1);

namespace Src\Shared\Infrastructure;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Pulse\Facades\Pulse;
use Livewire\Livewire;
use Src\Accounts\Sessions\Application\UseCases\FindAccountRole;
use Src\Shared\Infrastructure\Http\Middleware\RequireOperationsCredentials;

final class MonitoringServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $canView = fn (?Authenticatable $user = null): bool => ! app()->isProduction()
            || request()->attributes->get(RequireOperationsCredentials::class) === true;

        Gate::define('viewPulse', $canView);
        Gate::define('viewApiDocs', $canView);

        Pulse::user(function (Authenticatable $user): array {
            $id = (string) $user->getAuthIdentifier();

            return ['name' => $id, 'extra' => app(FindAccountRole::class)->execute($id)->value];
        });

        // Pulse is the only Livewire UI. Protect its polling endpoint before starting the web session.
        if (! $this->app->routesAreCached()) {
            Livewire::setUpdateRoute(fn (array $handler, string $path): RegisteredRoute => Route::post($path, $handler)
                ->middleware(RequireOperationsCredentials::class)
                ->name('ops.'));
        }
    }
}
