<?php

declare(strict_types=1);

namespace Src\Notifications\CustomerNotices\Infrastructure\Jobs;

use Illuminate\Support\Facades\DB;
use Src\Notifications\CustomerNotices\Infrastructure\NoticeText;
use Src\Shared\Domain\ValueObjects\CustomerNotice;
use Src\Shared\Infrastructure\Queue\IdempotentJob;
use Src\Shared\Infrastructure\Queue\ScopeJobToBusiness;

/** Leave a notice for the customer to read in the app. */
final class StoreAppNoticeJob extends IdempotentJob
{
    /** @param array<string, string> $details */
    public function __construct(
        public readonly CustomerNotice $notice,
        public readonly string $businessId,
        public readonly string $customerId,
        public readonly string $reference,
        public readonly array $details,
    ) {}

    public function uniqueId(): string
    {
        return $this->notice->value.':'.$this->businessId.':'.$this->reference;
    }

    /** @return list<ScopeJobToBusiness> */
    public function middleware(): array
    {
        return [new ScopeJobToBusiness($this->businessId)];
    }

    public function handle(): void
    {
        $text = NoticeText::of($this->notice, $this->reference, $this->details);

        // The unique key of the table keeps one notice of each type and reference, however many times the job runs.
        DB::table('customer_notifications')->insertOrIgnore([
            'business_id' => $this->businessId,
            'customer_id' => $this->customerId,
            'notice_type' => $this->notice->value,
            'reference_id' => $this->reference,
            'title' => $text->title,
            'body' => $text->url === null ? $text->body : $text->body."\n".$text->url,
        ]);
    }
}
