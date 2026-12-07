<?php

declare(strict_types=1);

namespace Tests\Support\Notifications;

use Src\Shared\Domain\Contracts\CustomerNotifier;
use Src\Shared\Domain\ValueObjects\CustomerNotice;

final class FakeCustomerNotifier implements CustomerNotifier
{
    /** @var list<array{CustomerNotice, string, string, string, array<string, string>}> */
    public array $notices = [];

    public static function install(): self
    {
        $fake = new self;
        app()->instance(CustomerNotifier::class, $fake);

        return $fake;
    }

    public function schedule(CustomerNotice $notice, string $businessId, string $customerId, string $reference, array $details = []): void
    {
        $this->notices[] = [$notice, $businessId, $customerId, $reference, $details];
    }
}
