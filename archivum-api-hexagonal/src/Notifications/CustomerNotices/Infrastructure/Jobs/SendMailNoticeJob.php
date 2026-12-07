<?php

declare(strict_types=1);

namespace Src\Notifications\CustomerNotices\Infrastructure\Jobs;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Src\Notifications\CustomerNotices\Application\Contracts\NoticeRecipients;
use Src\Notifications\CustomerNotices\Infrastructure\Mail\CustomerNoticeMessage;
use Src\Notifications\CustomerNotices\Infrastructure\NoticeText;
use Src\Shared\Domain\ValueObjects\CustomerNotice;
use Src\Shared\Infrastructure\Queue\IdempotentJob;
use Src\Shared\Infrastructure\Queue\ScopeJobToBusiness;

/** Send a notice to the email of the account of the customer. */
final class SendMailNoticeJob extends IdempotentJob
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

    public function handle(NoticeRecipients $recipients): void
    {
        $email = $recipients->emailOf($this->businessId, $this->customerId);

        if ($email === null) {
            Log::info('Mail notice skipped: the customer is not of the business.');

            return;
        }

        // The whole job runs in one transaction: a mail that fails gives the attempt back, and the next try sends it.
        $claimed = DB::table('customer_notice_attempts')->insertOrIgnore([
            'business_id' => $this->businessId,
            'notice_type' => $this->notice->value,
            'reference_id' => $this->reference,
            'channel' => 'mail',
        ]);

        if ($claimed === 1) {
            Mail::to($email)->send(new CustomerNoticeMessage(NoticeText::of($this->notice, $this->reference, $this->details)));
        }
    }
}
