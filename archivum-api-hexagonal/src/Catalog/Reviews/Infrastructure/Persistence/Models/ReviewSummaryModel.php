<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $business_id
 * @property string $perfume_id
 * @property string $origin
 * @property list<string> $pros
 * @property list<string> $cons
 * @property string|null $tone
 * @property int $reviews_count
 * @property string $average_rating
 * @property array<int, int> $distribution
 * @property CarbonImmutable $generated_at
 */
#[Table('review_summaries', keyType: 'string', incrementing: false)]
#[Fillable(['business_id', 'perfume_id', 'origin', 'pros', 'cons', 'tone', 'reviews_count', 'average_rating', 'distribution', 'generated_at'])]
final class ReviewSummaryModel extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'pros' => 'array',
            'cons' => 'array',
            'reviews_count' => 'integer',
            'distribution' => 'array',
            'generated_at' => 'immutable_datetime',
        ];
    }
}
