<?php

declare(strict_types=1);

namespace Src\Notifications\CustomerNotices\Infrastructure\Accounts;

use Src\Accounts\Users\Infrastructure\Persistence\Models\CustomerModel;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Notifications\CustomerNotices\Application\Contracts\NoticeRecipients;

final readonly class AccountsNoticeRecipients implements NoticeRecipients
{
    public function whatsAppPhoneOf(string $businessId, string $customerId): ?string
    {
        return CustomerModel::query()->where('business_id', $businessId)
            ->whereKey($customerId)
            ->whereNotNull('whatsapp_consent_at')
            ->first(['phone'])?->phone;
    }

    public function emailOf(string $businessId, string $customerId): ?string
    {
        $userId = CustomerModel::query()->where('business_id', $businessId)->whereKey($customerId)->first(['user_id'])?->user_id;

        return $userId === null ? null : UserModel::query()->find($userId, ['email'])?->email;
    }
}
