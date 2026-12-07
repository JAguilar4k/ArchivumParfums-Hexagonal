<?php

declare(strict_types=1);

namespace App\Providers;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // A listing that loads a relation row by row fails here instead of getting slow in production (#141).
        Model::preventLazyLoading(! $this->app->isProduction());

        Date::serializeUsing(fn (CarbonInterface $date): string => $date->toIso8601String());
    }
}
