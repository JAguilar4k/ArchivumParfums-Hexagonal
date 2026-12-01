<?php

declare(strict_types=1);

namespace Src\Sales\Orders\Application\Contracts;

interface OrderCustomers
{
    public function findOrCreate(string $userId): string;

    /** Lock the customer until the transaction ends, so two orders of the same customer are placed one after the other. */
    public function lock(string $customerId): void;

    public function owns(string $customerId, string $userId): bool;
}
