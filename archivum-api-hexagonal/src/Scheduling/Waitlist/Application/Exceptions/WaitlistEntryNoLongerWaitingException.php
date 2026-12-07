<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Application\Exceptions;

use RuntimeException;

/** Roll back the held appointment when another operation already changed its waiting entry. */
final class WaitlistEntryNoLongerWaitingException extends RuntimeException {}
