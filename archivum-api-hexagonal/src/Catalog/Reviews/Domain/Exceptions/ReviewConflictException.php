<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\DomainException;

/** The visit has not finished, or the customer already reviewed that perfume in it. */
final class ReviewConflictException extends DomainException {}
