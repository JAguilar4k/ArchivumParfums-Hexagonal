<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Infrastructure\Persistence\Repositories;

use Src\Scheduling\Calendar\Domain\Contracts\CalendarConnectionRepository;
use Src\Scheduling\Calendar\Domain\Entities\CalendarConnection;
use Src\Scheduling\Calendar\Domain\ValueObjects\CalendarTokens;
use Src\Scheduling\Calendar\Infrastructure\Persistence\Models\CalendarConnectionModel;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\ValueObjects\MemberId;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;

/** Each operation runs its own short transaction, because the use cases wait for Google between them. */
final readonly class EloquentCalendarConnectionRepository implements CalendarConnectionRepository
{
    public function __construct(private BusinessContext $business, private BusinessTransaction $transaction) {}

    public function find(MemberId $memberId): ?CalendarConnection
    {
        $businessId = $this->business->current()->value;
        $model = $this->transaction->run($businessId, fn (): ?CalendarConnectionModel => CalendarConnectionModel::query()
            ->where('business_id', $businessId)
            ->where('member_id', $memberId->value)
            ->first());

        return $model === null ? null : CalendarConnection::reconstitute(
            $memberId,
            new CalendarTokens($model->access_token, $model->refresh_token, $model->access_token_expires_at),
            $model->connected_at,
            $model->reconnect_required_at,
        );
    }

    public function save(CalendarConnection $connection): void
    {
        $businessId = $this->business->current()->value;
        $tokens = $connection->tokens();

        $this->transaction->run($businessId, fn () => CalendarConnectionModel::query()->updateOrCreate(
            ['business_id' => $businessId, 'member_id' => $connection->memberId->value],
            [
                'access_token' => $tokens->accessToken,
                'refresh_token' => $tokens->refreshToken,
                'access_token_expires_at' => $tokens->expiresAt,
                'connected_at' => $connection->connectedAt,
                'reconnect_required_at' => $connection->reconnectRequiredAt(),
            ],
        ));
    }

    public function delete(MemberId $memberId): void
    {
        $businessId = $this->business->current()->value;

        $this->transaction->run($businessId, fn () => CalendarConnectionModel::query()
            ->where('business_id', $businessId)
            ->where('member_id', $memberId->value)
            ->delete());
    }
}
