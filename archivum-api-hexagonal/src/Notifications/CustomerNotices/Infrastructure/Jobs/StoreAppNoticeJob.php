<?php

declare(strict_types=1);

namespace Src\Notifications\CustomerNotices\Infrastructure\Jobs;

use Illuminate\Support\Facades\DB;
use Src\Notifications\CustomerNotices\Infrastructure\NoticeText;
use Src\Notifications\CustomerNotices\Infrastructure\Queue\CustomerNoticeJob;

/** Leave a notice for the customer to read in the app. */
final class StoreAppNoticeJob extends CustomerNoticeJob
{
    protected const string CHANNEL = 'app';

    public function handle(): void
    {
        $text = NoticeText::of($this->notice, $this->reference, $this->details);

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
