<?php

declare(strict_types=1);

namespace Src\Accounts\Users\Application\Contracts;

use Closure;
use Src\Shared\Domain\ValueObjects\BusinessId;

interface CustomerBusinessScope
{
    /**
     * Run the operation inside each of the account's businesses, optionally narrowing the set of businesses.
     *
     * @template TResult
     *
     * @param  Closure(BusinessId): TResult  $operation
     * @param  list<string>|null  $only
     * @return list<TResult>
     */
    public function eachBusiness(Closure $operation, ?array $only = null): array;
}
