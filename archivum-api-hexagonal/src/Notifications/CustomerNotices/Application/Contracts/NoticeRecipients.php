<?php

declare(strict_types=1);

namespace Src\Notifications\CustomerNotices\Application\Contracts;

interface NoticeRecipients
{
    /**
     * Read the customer's phone within the transaction scoped to the business, or null when they have none or never
     * accepted the notices by WhatsApp of that business.
     */
    public function whatsAppPhoneOf(string $businessId, string $customerId): ?string;

    /** Read the email of the account of the customer within the transaction scoped to the business. */
    public function emailOf(string $businessId, string $customerId): ?string;
}
