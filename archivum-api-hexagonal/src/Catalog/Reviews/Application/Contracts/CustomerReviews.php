<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Application\Contracts;

use Src\Catalog\Reviews\Application\DTOs\ReviewView;

interface CustomerReviews
{
    /**
     * The reviews of a customer in the business within reach, the newest first.
     *
     * @return list<ReviewView>
     */
    public function of(string $customerId): array;
}
