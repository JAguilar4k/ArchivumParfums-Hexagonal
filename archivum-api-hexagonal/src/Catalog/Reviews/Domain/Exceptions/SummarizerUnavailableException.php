<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\DomainException;

/** The AI failed, took too long or answered something that is not a summary. */
final class SummarizerUnavailableException extends DomainException {}
