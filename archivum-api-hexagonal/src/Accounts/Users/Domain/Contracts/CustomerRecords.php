<?php

declare(strict_types=1);

namespace Src\Accounts\Users\Domain\Contracts;

use Closure;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Domain\ValueObjects\UserId;

/** What each business keeps of an account that is its customer. */
interface CustomerRecords
{
    /**
     * Run the operation once for each business where the account is a customer, with the rows of that business within
     * reach. It joins the transaction that is open.
     *
     * @param  Closure(BusinessId, string): void  $operation  Receives the business and the identifier of the customer in it.
     */
    public function inEachBusiness(UserId $userId, Closure $operation): void;

    /** @return array{id: string, phone: string|null, whatsAppConsentAt: string|null}|null */
    public function inBusiness(UserId $userId, BusinessId $businessId): ?array;

    /**
     * Store the corrected phone in the business within reach, and the date when its consent to receive notices by
     * WhatsApp changes. The consent is for one number: a different one starts without it unless the customer accepts.
     */
    public function correctPhone(BusinessId $businessId, string $customerId, ?string $phone, ?bool $acceptsWhatsApp): void;

    /** Tell whether the customer has an order in progress or an appointment to come in the business within reach. */
    public function isInUse(string $customerId): bool;

    /** Forget the phone of the customer, with its consent, in the business within reach. */
    public function forgetPhone(string $customerId): void;

    /** Delete the reviews of the customer, whose text can tell who wrote it, in the business within reach. */
    public function forgetReviews(string $customerId): void;
}
