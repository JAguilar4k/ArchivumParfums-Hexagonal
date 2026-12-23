<?php

declare(strict_types=1);

it('restricts the maintenance connection to the installer, scheduled commands and their selection queries', function (): void {
    $root = dirname(__DIR__, 2);
    $allowed = [
        'app/Console/Commands/InstallCommand.php',
        'src/Shared/Infrastructure/Console/SweepExpirationsCommand.php',
        'src/Sales/Orders/Infrastructure/Persistence/Queries/DueUnpaidOrders.php',
        'src/Decants/Packs/Infrastructure/Persistence/Queries/DueDecantPacks.php',
        'src/Scheduling/Waitlist/Infrastructure/Persistence/Queries/DueWaitlistOffers.php',
        'src/Scheduling/Appointments/Infrastructure/Persistence/Queries/DueAppointmentReminders.php',
        'src/Scheduling/Calendar/Infrastructure/Persistence/Queries/ConnectedCalendars.php',
        'src/Shared/Infrastructure/Console/SyncCalendarsCommand.php',
    ];
    $unexpected = [];

    foreach (['src', 'app', 'bootstrap', 'routes'] as $directory) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory));
        foreach ($files as $file) {
            if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            if (! in_array($relative, $allowed, true) && str_contains((string) file_get_contents($file->getPathname()), 'pgsql_maintenance')) {
                $unexpected[] = $relative;
            }
        }
    }

    expect($unexpected)->toBe([]);
});

arch('keeps the maintenance queries out of the HTTP application', function (): void {
    expect([
        'Src\Sales\Orders\Infrastructure\Persistence\Queries\DueUnpaidOrders',
        'Src\Decants\Packs\Infrastructure\Persistence\Queries\DueDecantPacks',
        'Src\Scheduling\Waitlist\Infrastructure\Persistence\Queries\DueWaitlistOffers',
        'Src\Scheduling\Appointments\Infrastructure\Persistence\Queries\DueAppointmentReminders',
        'Src\Scheduling\Calendar\Infrastructure\Persistence\Queries\ConnectedCalendars',
    ])->toOnlyBeUsedIn('Src\Shared\Infrastructure\Console');

    expect([
        'Src\Payments\Payments\Application\Contracts\PendingPayments',
        'Src\Payments\Payments\Application\Contracts\PendingRefunds',
        'Src\Payments\Payments\Infrastructure\Persistence\Queries\PostgresPendingPayments',
        'Src\Payments\Payments\Infrastructure\Persistence\Queries\PostgresPendingRefunds',
    ])->toOnlyBeUsedIn([
        'Src\Payments\Payments\Infrastructure\Console\ReconcilePaymentsConsoleCommand',
        'Src\Payments\Payments\Infrastructure\PaymentsServiceProvider',
        'Src\Payments\Payments\Infrastructure\Persistence\Queries',
    ]);
});
