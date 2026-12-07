<?php

declare(strict_types=1);

arch('only the notices module uses its adapters: every other module notifies through the port of Shared', function () {
    expect('Src\Notifications')->toOnlyBeUsedIn('Src\Notifications');
});

arch('the use cases notify through the port and never through the mail or the notifications of Laravel', function () {
    expect(['Illuminate\Support\Facades\Mail', 'Illuminate\Support\Facades\Notification', 'Illuminate\Notifications'])
        ->not->toBeUsedIn(['Src\Scheduling', 'Src\Sales', 'Src\Payments', 'Src\Decants']);
});
