<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

it('schedules payment reconciliation and expired token pruning', function (): void {
    $commands = collect(app(Schedule::class)->events())->map(fn (Event $event): string => (string) $event->command);

    expect($commands->contains(fn (string $command): bool => str_contains($command, 'archivum:reconcile-payments')))->toBeTrue()
        ->and($commands->contains(fn (string $command): bool => str_contains($command, 'sanctum:prune-expired --hours=24')))->toBeTrue();
});
