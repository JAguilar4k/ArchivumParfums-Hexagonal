<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Infrastructure\Persistence\Queries;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Src\Catalog\Reviews\Application\Contracts\Visits;
use Src\Catalog\Reviews\Domain\ValueObjects\CustomerId;
use Src\Catalog\Reviews\Domain\ValueObjects\Visit;
use Src\Catalog\Reviews\Domain\ValueObjects\VisitKind;
use Src\Sales\Orders\Domain\ValueObjects\OrderLineStatus;
use Src\Sales\Orders\Domain\ValueObjects\OrderStatus;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentStatus;
use Src\Shared\Domain\Contracts\BusinessContext;

final readonly class PostgresVisits implements Visits
{
    public function __construct(private BusinessContext $business) {}

    public function find(VisitKind $kind, string $id): ?Visit
    {
        $visit = DB::table($kind === VisitKind::Appointment ? 'appointments' : 'orders')
            ->where('business_id', $this->business->current()->value)->where('id', $id)->first(['customer_id', 'status']);

        if ($visit === null) {
            return null;
        }

        return new Visit(
            $kind,
            $id,
            new CustomerId($visit->customer_id),
            $visit->status === ($kind === VisitKind::Appointment ? AppointmentStatus::Completed->value : OrderStatus::Delivered->value),
            $kind === VisitKind::Appointment ? $this->triedIn($id) : $this->receivedIn($id),
        );
    }

    /**
     * The perfumes the customer chose to try in the appointment.
     *
     * @return list<string>
     */
    private function triedIn(string $appointmentId): array
    {
        return $this->ids(DB::table('appointment_perfumes')
            ->where('business_id', $this->business->current()->value)->where('appointment_id', $appointmentId), 'perfume_id');
    }

    /**
     * The perfumes of the lines the customer received: a line without stock, or a decant released, never arrived.
     *
     * @return list<string>
     */
    private function receivedIn(string $orderId): array
    {
        return $this->ids(DB::table('order_lines')
            ->leftJoin('decant_bottles', fn (JoinClause $join): JoinClause => $join
                ->on('decant_bottles.id', '=', 'order_lines.decant_bottle_id')
                ->on('decant_bottles.business_id', '=', 'order_lines.business_id'))
            ->join('perfume_variants', fn (JoinClause $join): JoinClause => $join
                ->whereRaw('perfume_variants.id = COALESCE(order_lines.perfume_variant_id, decant_bottles.perfume_variant_id)')
                ->on('perfume_variants.business_id', '=', 'order_lines.business_id'))
            ->where('order_lines.business_id', $this->business->current()->value)
            ->where('order_lines.order_id', $orderId)
            ->whereNotIn('order_lines.status', [OrderLineStatus::Unavailable->value, OrderLineStatus::Released->value]), 'perfume_variants.perfume_id');
    }

    /** @return list<string> */
    private function ids(Builder $query, string $column): array
    {
        return array_values($query->distinct()->pluck($column)->map(fn (mixed $id): string => is_string($id) ? $id : '')->all());
    }
}
