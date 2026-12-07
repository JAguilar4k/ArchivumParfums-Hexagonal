<?php

declare(strict_types=1);

namespace Src\Notifications\CustomerNotices\Infrastructure\Jobs;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Src\Notifications\CustomerNotices\Application\Contracts\NoticeRecipients;
use Src\Notifications\CustomerNotices\Infrastructure\Mail\CustomerNoticeMessage;
use Src\Notifications\CustomerNotices\Infrastructure\NoticeText;
use Src\Notifications\CustomerNotices\Infrastructure\Queue\CustomerNoticeJob;

/** Send a notice to the email of the account of the customer. */
final class SendMailNoticeJob extends CustomerNoticeJob
{
    protected const string CHANNEL = 'mail';

    public function handle(NoticeRecipients $recipients): void
    {
        $email = $recipients->emailOf($this->businessId, $this->customerId);

        if ($email === null) {
            Log::info('Mail notice skipped: the customer is not of the business.');

            return;
        }

        // A failed delivery rolls back the attempt, so the next try can claim it.
        $claimed = DB::table('customer_notice_attempts')->insertOrIgnore([
            'business_id' => $this->businessId,
            'notice_type' => $this->notice->value,
            'reference_id' => $this->reference,
            'channel' => self::CHANNEL,
        ]);

        if ($claimed === 1) {
            Mail::to($email)->send(new CustomerNoticeMessage(NoticeText::of($this->notice, $this->reference, $this->details)));
        }
    }
}
