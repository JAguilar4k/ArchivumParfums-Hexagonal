<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Domain\ValueObjects;

/** The appointment or the order a review comes from, with the perfumes the customer tried or received in it. */
final readonly class Visit
{
    /** @param  list<string>  $perfumeIds */
    public function __construct(
        public VisitKind $kind,
        public string $id,
        public CustomerId $customerId,
        public bool $isFinished,
        public array $perfumeIds,
    ) {}
}
