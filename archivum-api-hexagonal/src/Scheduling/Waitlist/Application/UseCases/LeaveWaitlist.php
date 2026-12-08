<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Application\UseCases;

use Src\Scheduling\Waitlist\Domain\Contracts\WaitlistEntryRepository;
use Src\Scheduling\Waitlist\Domain\Exceptions\WaitlistEntryNotFoundException;
use Src\Scheduling\Waitlist\Domain\ValueObjects\WaitlistEntryId;
use Src\Shared\Domain\Contracts\TransactionRunner;

final readonly class LeaveWaitlist
{
    public function __construct(
        private WaitlistEntryRepository $entries,
        private TransactionRunner $transaction,
    ) {}

    public function execute(string $entryId, string $userId): void
    {
        $this->transaction->run(function () use ($entryId, $userId): void {
            $entry = $this->entries->findForCustomerForUpdate(new WaitlistEntryId($entryId), $userId)
                ?? throw new WaitlistEntryNotFoundException('problems.no-encontrado.detail');

            $entry->cancel();
            $this->entries->save($entry);
        });
    }
}
