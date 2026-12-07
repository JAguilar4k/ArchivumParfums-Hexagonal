<?php

declare(strict_types=1);

namespace Src\Businesses\PublicProfile\Application\DTOs;

final readonly class PublicBusinessView
{
    /** @param 'onvo'|'paypal' $defaultGateway */
    public function __construct(
        public string $name,
        public string $slug,
        public ?string $logoUrl,
        public ?string $appointmentPlace,
        public string $timezone,
        public string $defaultGateway,
    ) {}
}
