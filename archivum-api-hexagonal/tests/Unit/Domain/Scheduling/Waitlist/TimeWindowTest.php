<?php

declare(strict_types=1);

use Src\Scheduling\Shared\Domain\ValueObjects\TimeOfDay;
use Src\Scheduling\Waitlist\Domain\ValueObjects\TimeWindow;

test('matches local start times from the start of the window up to its exclusive end', function (TimeWindow $window, string $start, bool $matches): void {
    expect($window->contains(TimeOfDay::fromString($start), TimeOfDay::fromString('20:30')))->toBe($matches);
})->with([
    [TimeWindow::Morning, '07:59', false],
    [TimeWindow::Morning, '08:00', true],
    [TimeWindow::Morning, '11:59', true],
    [TimeWindow::Morning, '12:00', false],
    [TimeWindow::Afternoon, '11:59', false],
    [TimeWindow::Afternoon, '12:00', true],
    [TimeWindow::Afternoon, '16:59', true],
    [TimeWindow::Afternoon, '17:00', false],
    [TimeWindow::Night, '16:59', false],
    [TimeWindow::Night, '17:00', true],
    [TimeWindow::Night, '20:29', true],
    [TimeWindow::Night, '20:30', false],
]);
