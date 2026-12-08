<?php

declare(strict_types=1);

namespace Src\Shared\Domain\Exceptions;

/**
 * Thrown when a free text has the right shape but its content is not accepted, such as another language or an insult.
 */
abstract class RejectedTextException extends InvalidValueException {}
