<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Infrastructure\ScheduleBlocks;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Src\Scheduling\Availability\Application\Contracts\AvailabilityReader;
use Src\Scheduling\Calendar\Application\Contracts\CalendarBlocks;
use Src\Scheduling\Calendar\Domain\ValueObjects\BusyTime;
use Src\Scheduling\Calendar\Infrastructure\Persistence\Models\CalendarConnectionModel;
use Src\Scheduling\ScheduleBlocks\Domain\ValueObjects\BlockOrigin;
use Src\Scheduling\ScheduleBlocks\Infrastructure\Persistence\Models\ScheduleBlockModel;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\ValueObjects\MemberId;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;

final readonly class ScheduleBlocksCalendarBlocks implements CalendarBlocks
{
    private const int ROWS_PER_INSERT = 500;

    public function __construct(
        private AvailabilityReader $availability,
        private BusinessContext $business,
        private BusinessTransaction $transaction,
    ) {}

    public function horizon(DateTimeImmutable $now): DateTimeImmutable
    {
        $store = $this->transaction->run($this->business->current()->value, $this->availability->store(...));
        $days = $store->bookingHorizonDays + 1;

        return $now->setTimezone(new DateTimeZone($store->timezone))->setTime(0, 0)->modify("+{$days} days");
    }

    /** The row of the connection is locked first, so two readings of the same calendar never leave both sets of blocks. */
    public function replace(MemberId $memberId, array $busyTimes): void
    {
        $businessId = $this->business->current()->value;

        $this->transaction->run($businessId, function () use ($memberId, $busyTimes, $businessId): void {
            $connected = CalendarConnectionModel::query()
                ->where('business_id', $businessId)
                ->where('member_id', $memberId->value)
                ->lockForUpdate()
                ->exists();

            if (! $connected) {
                return;
            }

            $this->clear($memberId);

            $rows = array_map(fn (BusyTime $busy): array => [
                'business_id' => $businessId,
                'member_id' => $memberId->value,
                'starts_at' => $busy->startsAt->format(DATE_ATOM),
                'ends_at' => $busy->endsAt->format(DATE_ATOM),
                'reason' => __('scheduling.calendar.busy'),
                'source' => BlockOrigin::GOOGLE->value,
                // Free/busy gives no identity of its own, so the calendar and the range are the identity.
                'external_id' => "primary|{$busy->startsAt->format(DATE_ATOM)}|{$busy->endsAt->format(DATE_ATOM)}",
                'created_at' => now(),
                'updated_at' => now(),
            ], $busyTimes);

            foreach (array_chunk($rows, self::ROWS_PER_INSERT) as $chunk) {
                DB::table('schedule_blocks')->insert($chunk);
            }
        });
    }

    public function clear(MemberId $memberId): void
    {
        $businessId = $this->business->current()->value;

        $this->transaction->run($businessId, fn () => ScheduleBlockModel::query()
            ->where('business_id', $businessId)
            ->where('member_id', $memberId->value)
            ->where('source', BlockOrigin::GOOGLE->value)
            ->delete());
    }
}
