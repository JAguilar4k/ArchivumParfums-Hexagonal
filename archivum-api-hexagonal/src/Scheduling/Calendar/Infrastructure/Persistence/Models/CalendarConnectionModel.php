<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $business_id
 * @property string $member_id
 * @property string $access_token
 * @property string $refresh_token
 * @property CarbonImmutable $access_token_expires_at
 * @property CarbonImmutable $connected_at
 * @property CarbonImmutable|null $reconnect_required_at
 */
#[Table('calendar_connections')]
#[Fillable(['business_id', 'member_id', 'access_token', 'refresh_token', 'access_token_expires_at', 'connected_at', 'reconnect_required_at'])]
#[Hidden(['access_token', 'refresh_token'])]
final class CalendarConnectionModel extends Model
{
    use HasUuids;

    /**
     * Store both tokens encrypted with APP_KEY: a query to the database never shows them.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'access_token_expires_at' => 'immutable_datetime',
            'connected_at' => 'immutable_datetime',
            'reconnect_required_at' => 'immutable_datetime',
        ];
    }
}
