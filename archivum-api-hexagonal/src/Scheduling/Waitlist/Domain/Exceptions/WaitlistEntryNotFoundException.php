<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\NotFoundException;

final class WaitlistEntryNotFoundException extends NotFoundException {}
