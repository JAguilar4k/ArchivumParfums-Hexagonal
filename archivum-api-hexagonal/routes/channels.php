<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Broadcast;
use Src\Scheduling\Appointments\Infrastructure\Broadcasting\BusinessAgenda;
use Src\Scheduling\Appointments\Infrastructure\Broadcasting\MemberAgenda;

// AppointmentsServiceProvider loads this file the first time something uses the broadcasting.
Broadcast::channel('business.{businessId}.agenda', BusinessAgenda::class);
Broadcast::channel('member.{memberId}.agenda', MemberAgenda::class);
