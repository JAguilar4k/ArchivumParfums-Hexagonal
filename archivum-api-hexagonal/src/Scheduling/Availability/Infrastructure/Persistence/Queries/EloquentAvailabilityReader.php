<?php

declare(strict_types=1);

namespace Src\Scheduling\Availability\Infrastructure\Persistence\Queries;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Src\Businesses\Members\Infrastructure\Persistence\Models\MemberModel;
use Src\Businesses\Profile\Domain\Contracts\BusinessRepository;
use Src\Businesses\Profile\Domain\ValueObjects\BusinessSettings;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Models\AppointmentModel;
use Src\Scheduling\Availability\Application\Contracts\AvailabilityReader;
use Src\Scheduling\Availability\Application\DTOs\AvailableService;
use Src\Scheduling\Availability\Application\DTOs\BusyRange;
use Src\Scheduling\Availability\Application\DTOs\PersonAvailability;
use Src\Scheduling\Availability\Application\DTOs\StoreAvailability;
use Src\Scheduling\BusinessHours\Infrastructure\Persistence\Models\BusinessHoursModel;
use Src\Scheduling\ScheduleBlocks\Domain\ValueObjects\BlockOrigin;
use Src\Scheduling\ScheduleBlocks\Infrastructure\Persistence\Models\ScheduleBlockModel;
use Src\Scheduling\Services\Domain\ValueObjects\ServiceId;
use Src\Scheduling\Services\Infrastructure\Persistence\Models\ServiceModel;
use Src\Scheduling\Shared\Domain\ValueObjects\TimeRange;
use Src\Scheduling\Shared\Domain\ValueObjects\Weekday;
use Src\Scheduling\StaffSchedules\Infrastructure\Persistence\Models\StaffScheduleModel;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\ValueObjects\MemberId;

/**
 * Reader of the pieces the availability of a day needs. It joins the tables of the scheduling schema in a few queries
 * and filters every one by the business pinned in the transaction, so a row of another store is never read.
 */
final readonly class EloquentAvailabilityReader implements AvailabilityReader
{
    /** Statuses whose appointment keeps the slot blocked, as the exclusion constraint of the table understands it. */
    private const array OCCUPYING_STATUSES = ['held', 'confirmed'];

    /** Receive the business of the request and the repository that rebuilds the settings of the store. */
    public function __construct(
        private BusinessContext $context,
        private BusinessRepository $businesses,
    ) {}

    public function store(): StoreAvailability
    {
        $business = $this->businesses->find($this->context->current());

        return new StoreAvailability(
            $business?->timezone->value ?? (string) config('app.timezone'),
            $business?->settings->minimumNoticeHours ?? BusinessSettings::DEFAULT_MINIMUM_NOTICE_HOURS,
            $business?->settings->bookingHorizonDays ?? BusinessSettings::DEFAULT_BOOKING_HORIZON_DAYS,
        );
    }

    public function service(ServiceId $id): ?AvailableService
    {
        $model = ServiceModel::query()
            ->where('business_id', $this->context->current()->value)
            ->whereKey($id->value)
            ->where('is_active', true)
            ->first();

        return $model === null ? null : new AvailableService((int) $model->duration_minutes, (int) $model->buffer_minutes);
    }

    /** @return list<TimeRange> */
    public function businessHours(Weekday $weekday): array
    {
        $rows = BusinessHoursModel::query()
            ->where('business_id', $this->context->current()->value)
            ->where('weekday', $weekday->value)
            ->orderBy('opens_at')
            ->get();

        return array_values($rows->map(fn (BusinessHoursModel $row): TimeRange => TimeRange::create(
            substr((string) $row->opens_at, 0, 5),
            substr((string) $row->closes_at, 0, 5),
        ))->all());
    }

    /** @return list<PersonAvailability> */
    public function people(Weekday $weekday, DateTimeImmutable $dayStart, DateTimeImmutable $dayEnd, ?MemberId $only, ?string $exceptAppointment = null): array
    {
        $onlyId = $only?->value;

        $memberRows = MemberModel::query()
            ->join('users', 'users.id', '=', 'members.user_id')
            ->where('members.business_id', $this->context->current()->value)
            ->where('members.attends_appointments', true)
            ->when($onlyId !== null, fn ($query) => $query->where('members.id', $onlyId))
            ->orderBy('users.name')
            ->select(['members.id as id', 'users.name as name'])
            ->get();

        if ($memberRows->isEmpty()) {
            return [];
        }

        $memberIds = array_values(array_map(fn (MemberModel $member): string => (string) $member->getAttribute('id'), $memberRows->all()));

        $schedules = StaffScheduleModel::query()
            ->where('business_id', $this->context->current()->value)
            ->whereIn('member_id', $memberIds)
            ->where('weekday', $weekday->value)
            ->orderBy('starts_at')
            ->get()
            ->groupBy('member_id');

        $dayBlocks = $this->blocks($dayStart, $dayEnd, $memberIds);
        $events = $this->calendarEvents($dayBlocks);
        $blocks = $dayBlocks
            ->groupBy(fn (ScheduleBlockModel $block): string => $block->member_id ?? 'store');
        $storeBlocks = $this->busyRanges(array_values($blocks->get('store')?->all() ?? []));
        $appointments = $this->appointments($dayStart, $dayEnd, $memberIds, $exceptAppointment)->groupBy('member_id');

        $people = [];

        foreach ($memberRows as $member) {
            $memberId = (string) $member->getAttribute('id');
            $workingHours = $schedules->get($memberId);

            $people[] = new PersonAvailability(
                $memberId,
                (string) $member->getAttribute('name'),
                $this->minutesOfTheDay($workingHours instanceof Collection ? $workingHours : null, 'starts_at', 'ends_at'),
                [...$storeBlocks, ...$this->personBlocks(array_values($blocks->get($memberId)?->all() ?? []), $events[$memberId] ?? [])],
                $this->busyRanges(array_values($appointments->get($memberId)?->all() ?? [])),
            );
        }

        return $people;
    }

    /**
     * The tramos of one person that weekday, read as the times of the day the columns store.
     *
     * @param  Collection<array-key, StaffScheduleModel>|null  $rows
     * @return list<TimeRange>
     */
    private function minutesOfTheDay(?Collection $rows, string $from, string $to): array
    {
        return array_values(($rows ?? new Collection)->map(fn (StaffScheduleModel $row): TimeRange => TimeRange::create(
            substr((string) $row->getAttribute($from), 0, 5),
            substr((string) $row->getAttribute($to), 0, 5),
        ))->all());
    }

    /**
     * The blocks of the people and the ones of the whole store that cross the day.
     *
     * @param  list<string>  $memberIds
     * @return Collection<array-key, ScheduleBlockModel>
     */
    private function blocks(DateTimeImmutable $dayStart, DateTimeImmutable $dayEnd, array $memberIds): Collection
    {
        return ScheduleBlockModel::query()
            ->where('business_id', $this->context->current()->value)
            ->where('starts_at', '<', $this->instant($dayEnd))
            ->where('ends_at', '>', $this->instant($dayStart))
            ->where(fn ($query) => $query->whereNull('member_id')->orWhereIn('member_id', $memberIds))
            ->get();
    }

    /**
     * The ranges that the active appointments of the people with calendar blocks take in that calendar, by person.
     * The appointment being moved is one of them: its own event must not compete with it (#183).
     *
     * @param  Collection<array-key, ScheduleBlockModel>  $blocks
     * @return array<string, list<BusyRange>>
     */
    private function calendarEvents(Collection $blocks): array
    {
        $fromCalendar = $blocks->filter(fn (ScheduleBlockModel $block): bool => $block->source === BlockOrigin::GOOGLE->value);

        if ($fromCalendar->isEmpty()) {
            return [];
        }

        $events = [];
        $appointments = AppointmentModel::query()
            ->where('business_id', $this->context->current()->value)
            ->whereIn('member_id', array_values(array_unique($fromCalendar->pluck('member_id')->all())))
            ->whereIn('status', self::OCCUPYING_STATUSES)
            ->whereNotNull('google_event_id')
            ->where('starts_at', '<', $fromCalendar->max('ends_at'))
            ->where('ends_at', '>', $fromCalendar->min('starts_at'))
            ->orderBy('starts_at')
            ->get();

        foreach ($appointments as $appointment) {
            $events[$appointment->member_id][] = new BusyRange($this->instantOf($appointment, 'starts_at'), $this->instantOf($appointment, 'ends_at'));
        }

        return $events;
    }

    /**
     * The blocks of one person. Free/busy does not tell the events of the appointments from the other ones, and joins
     * the ones that touch, so the ranges of those appointments are cut out of the blocks of the calendar: the
     * appointments themselves already keep their slot.
     *
     * @param  list<ScheduleBlockModel>  $blocks
     * @param  list<BusyRange>  $events  In the order they start.
     * @return list<BusyRange>
     */
    private function personBlocks(array $blocks, array $events): array
    {
        $ranges = [];

        foreach ($blocks as $block) {
            $from = $this->instantOf($block, 'starts_at');
            $until = $this->instantOf($block, 'ends_at');

            foreach ($block->source === BlockOrigin::GOOGLE->value ? $events : [] as $event) {
                if ($event->startsAt >= $until || $event->endsAt <= $from) {
                    continue;
                }

                if ($event->startsAt > $from) {
                    $ranges[] = new BusyRange($from, $event->startsAt);
                }

                $from = $event->endsAt;
            }

            if ($from < $until) {
                $ranges[] = new BusyRange($from, $until);
            }
        }

        return $ranges;
    }

    /**
     * The appointments that still keep the slot of one of those people, as the exclusion constraint reads them; the
     * appointment being moved is left out.
     *
     * @param  list<string>  $memberIds
     * @return Collection<array-key, AppointmentModel>
     */
    private function appointments(DateTimeImmutable $dayStart, DateTimeImmutable $dayEnd, array $memberIds, ?string $exceptAppointment = null): Collection
    {
        return AppointmentModel::query()
            ->where('business_id', $this->context->current()->value)
            ->whereIn('member_id', $memberIds)
            ->whereIn('status', self::OCCUPYING_STATUSES)
            ->where('starts_at', '<', $this->instant($dayEnd))
            ->where('blocked_until', '>', $this->instant($dayStart))
            ->when($exceptAppointment !== null, fn ($query) => $query->where('appointments.id', '!=', $exceptAppointment))
            ->get();
    }

    /**
     * @param  list<ScheduleBlockModel|AppointmentModel>  $rows
     * @return list<BusyRange>
     */
    private function busyRanges(array $rows): array
    {
        return array_map(fn (ScheduleBlockModel|AppointmentModel $row): BusyRange => new BusyRange(
            $this->instantOf($row, 'starts_at'),
            $this->instantOf($row, $row instanceof AppointmentModel ? 'blocked_until' : 'ends_at'),
        ), $rows);
    }

    /** The instant an attribute holds, whether the model cast it to a date or left the text of the column. */
    private function instantOf(Model $row, string $attribute): DateTimeImmutable
    {
        $value = $row->getAttribute($attribute);

        return $value instanceof DateTimeInterface
            ? DateTimeImmutable::createFromInterface($value)
            : new DateTimeImmutable((string) $value);
    }

    /** The instant as the connection reads it, so a store in another time zone still compares the right way. */
    private function instant(DateTimeImmutable $instant): string
    {
        return $instant
            ->setTimezone(new DateTimeZone((string) config('database.connections.pgsql.timezone', 'UTC')))
            ->format('Y-m-d H:i:s');
    }
}
