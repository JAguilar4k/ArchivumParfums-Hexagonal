<?php

declare(strict_types=1);

namespace Src\Notifications\CustomerNotices\Infrastructure\Persistence\Queries;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\Contracts\CustomerNoticeReader;
use stdClass;

final readonly class PostgresCustomerNoticeReader implements CustomerNoticeReader
{
    public function __construct(private BusinessContext $business) {}

    public function of(string $customerId): array
    {
        $rows = DB::table('customer_notifications')->where('business_id', $this->business->current()->value)
            ->where('customer_id', $customerId)->orderBy('created_at')->orderBy('id')
            ->get(['id', 'notice_type', 'reference_id', 'title', 'body', 'read_at', 'created_at']);

        return array_values($rows->map(fn (stdClass $row): array => [
            'id' => (string) $row->id,
            'type' => (string) $row->notice_type,
            'reference' => (string) $row->reference_id,
            'title' => (string) $row->title,
            'body' => (string) $row->body,
            'readAt' => $row->read_at === null ? null : new DateTimeImmutable((string) $row->read_at)->format(DATE_ATOM),
            'createdAt' => new DateTimeImmutable((string) $row->created_at)->format(DATE_ATOM),
        ])->all());
    }
}
