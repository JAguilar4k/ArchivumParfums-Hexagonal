<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $business_id
 * @property string $service_id
 * @property string $customer_id
 * @property string $date
 * @property string|null $time_window
 * @property string|null $member_id
 * @property string $status
 * @property string|null $offered_appointment_id
 * @property Carbon|null $offer_expires_at
 * @property Carbon $created_at
 */
#[Table('waitlist_entries', keyType: 'string', incrementing: false)]
#[Fillable([
    'id',
    'business_id',
    'service_id',
    'customer_id',
    'date',
    'time_window',
    'member_id',
    'status',
    'offered_appointment_id',
    'offer_expires_at',
    'created_at',
])]
final class WaitlistEntryModel extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return [
            'offer_expires_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
