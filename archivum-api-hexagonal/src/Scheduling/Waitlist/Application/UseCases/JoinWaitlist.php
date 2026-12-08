<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Application\UseCases;

use DateTimeImmutable;
use Src\Scheduling\Appointments\Application\Contracts\AppointmentCustomers;
use Src\Scheduling\Availability\Application\UseCases\GetAvailability;
use Src\Scheduling\Shared\Domain\ValueObjects\TimeOfDay;
use Src\Scheduling\Waitlist\Application\Contracts\CustomerWaitlistEntries;
use Src\Scheduling\Waitlist\Application\DTOs\JoinWaitlistCommand;
use Src\Scheduling\Waitlist\Application\DTOs\WaitlistEntryView;
use Src\Scheduling\Waitlist\Domain\Contracts\WaitlistEntryRepository;
use Src\Scheduling\Waitlist\Domain\Entities\WaitlistEntry;
use Src\Scheduling\Waitlist\Domain\Exceptions\WaitlistEntryNotFoundException;
use Src\Scheduling\Waitlist\Domain\Exceptions\WaitlistJoinConflictException;
use Src\Scheduling\Waitlist\Domain\ValueObjects\CustomerId;
use Src\Scheduling\Waitlist\Domain\ValueObjects\ServiceId;
use Src\Scheduling\Waitlist\Domain\ValueObjects\TimeWindow;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\Contracts\TransactionRunner;
use Src\Shared\Domain\ValueObjects\MemberId;

final readonly class JoinWaitlist
{
    public function __construct(
        private WaitlistEntryRepository $entries,
        private CustomerWaitlistEntries $views,
        private AppointmentCustomers $customers,
        private GetAvailability $availability,
        private BusinessContext $business,
        private TransactionRunner $transaction,
    ) {}

    public function execute(JoinWaitlistCommand $command): WaitlistEntryView
    {
        $window = $command->timeWindow === null ? null : TimeWindow::from($command->timeWindow);
        $slots = $this->availability->execute($command->serviceId, $command->date, $command->memberId, rejectOutsideHorizon: true);

        foreach ($slots as $slot) {
            if ($window === null || $window->contains(TimeOfDay::fromString($slot->startsAt->format('H:i')))) {
                throw new WaitlistJoinConflictException('scheduling.waitlist.slots_available');
            }
        }

        $entry = $this->transaction->run(function () use ($command, $window): WaitlistEntry {
            $customer = $this->customers->findOrCreate($command->userId);

            $entry = WaitlistEntry::create(
                $this->entries->nextId(),
                $this->business->current(),
                new ServiceId($command->serviceId),
                new CustomerId($customer->value),
                $command->date,
                new DateTimeImmutable,
                $window,
                $command->memberId === null ? null : new MemberId($command->memberId),
            );

            $this->entries->save($entry);

            return $entry;
        });

        return $this->views->find($entry->id->value, $command->userId)
            ?? throw new WaitlistEntryNotFoundException('problems.no-encontrado.detail');
    }
}
