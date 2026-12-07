<?php

declare(strict_types=1);

namespace Src\Notifications\CustomerNotices\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

final class CustomerNoticeModel extends Model
{
    protected $table = 'customer_notifications';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;
}
