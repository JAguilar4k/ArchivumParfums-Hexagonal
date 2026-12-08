<?php

declare(strict_types=1);

namespace Src\Accounts\Users\Infrastructure\Persistence\Repositories;

use DateTimeImmutable;
use Src\Accounts\Users\Domain\Contracts\PrivacyConsents;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Shared\Domain\ValueObjects\UserId;

final readonly class EloquentPrivacyConsents implements PrivacyConsents
{
    /** Keep the date and the version on the row of the account. */
    public function record(UserId $userId, string $noticeVersion): void
    {
        UserModel::query()->whereKey($userId->value)->update([
            'privacy_accepted_at' => now(),
            'privacy_notice_version' => $noticeVersion,
        ]);
    }

    public function acceptedBy(UserId $userId): array
    {
        $user = UserModel::query()->findOrFail($userId->value, ['privacy_accepted_at', 'privacy_notice_version']);
        $acceptedAt = $user->getAttribute('privacy_accepted_at');
        $version = $user->getAttribute('privacy_notice_version');

        return [
            'acceptedAt' => is_string($acceptedAt) ? new DateTimeImmutable($acceptedAt)->format(DATE_ATOM) : null,
            'noticeVersion' => is_string($version) ? $version : null,
        ];
    }
}
