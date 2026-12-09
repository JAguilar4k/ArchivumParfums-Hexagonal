<?php

declare(strict_types=1);

namespace Src\Recommendations\Recommender\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\RejectedTextException;

final class InvalidRecommendationTextException extends RejectedTextException {}
