<?php

declare(strict_types=1);

namespace Tests\Support\Sales;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Src\Sales\Orders\Application\Contracts\OrderCustomers;
use Src\Sales\Orders\Domain\Entities\Order;

/**
 * Keep the lock of the customer until PostgreSQL sees the other request waiting on it. Only the request that is still
 * under the limit of unpaid orders holds it; the one that comes after finds the limit reached and does not wait.
 */
final class HoldCustomerLockForCompetingRequest implements OrderCustomers
{
    public bool $observedOverlap = false;

    public function __construct(private readonly OrderCustomers $customers) {}

    public function findOrCreate(string $userId): string
    {
        return $this->customers->findOrCreate($userId);
    }

    public function lock(string $customerId): void
    {
        $this->customers->lock($customerId);

        if (DB::table('orders')->where('customer_id', $customerId)->where('status', 'pending_payment')->count() >= Order::MAX_PENDING_PAYMENT) {
            return;
        }

        $deadline = microtime(true) + 10;

        do {
            DB::statement('select pg_stat_clear_snapshot()');
            $this->observedOverlap = (bool) DB::scalar(<<<'SQL'
                select exists (select 1 from pg_stat_activity
                    where datname = current_database() and pg_backend_pid() = any (pg_blocking_pids(pid)))
                SQL);

            if (! $this->observedOverlap) {
                if (microtime(true) >= $deadline) {
                    throw new RuntimeException('The other HTTP request never waited for the lock of the customer.');
                }

                usleep(10000);
            }
        } while (! $this->observedOverlap);
    }

    public function owns(string $customerId, string $userId): bool
    {
        return $this->customers->owns($customerId, $userId);
    }
}
