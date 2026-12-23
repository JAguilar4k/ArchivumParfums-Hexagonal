<?php

declare(strict_types=1);

arch('only the AI adapter of the recommender uses laravel/ai, so changing the SDK touches a single adapter', function () {
    expect('Laravel\Ai')->toOnlyBeUsedIn('Src\Recommendations\Recommender\Infrastructure\Ai');
});

arch('no use case knows who issues the receipts, so the adapter of Hacienda arrives without touching the orders (#190)', function () {
    $useCases = array_map(
        fn (string $path): string => 'Src\\'.str_replace('/', '\\', substr($path, strlen(dirname(__DIR__, 2)) + 5)),
        glob(dirname(__DIR__, 2).'/src/*/*/Application/UseCases', GLOB_ONLYDIR) ?: [],
    );

    expect($useCases)->toContain('Src\Sales\Orders\Application\UseCases')
        ->and($useCases)->not->toUse('Src\Sales\Invoicing\Infrastructure');
});
