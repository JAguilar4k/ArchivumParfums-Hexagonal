<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $business_id
 * @property string $customer_id
 * @property string $perfume_id
 * @property string|null $appointment_id
 * @property string|null $order_id
 * @property int $rating
 * @property string $text
 * @property CarbonImmutable $created_at
 */
#[Table('reviews', keyType: 'string', incrementing: false)]
#[Fillable(['id', 'business_id', 'customer_id', 'perfume_id', 'appointment_id', 'order_id', 'rating', 'text', 'created_at'])]
final class ReviewModel extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['rating' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}
