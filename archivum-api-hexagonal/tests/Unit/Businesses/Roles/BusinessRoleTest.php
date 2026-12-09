<?php

declare(strict_types=1);

use Src\Businesses\Roles\Domain\Entities\BusinessRole;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Domain\ValueObjects\BusinessId;

it('rejects restricted or unknown permissions and empty roles in the domain', function (?string $ability): void {
    $business = new BusinessId('0192f0c4-0000-7000-9000-000000000102');
    $abilities = $ability === null ? [] : [$ability];

    expect(fn () => BusinessRole::create('0192f0c4-0000-7000-9000-000000000103', $business, 'Caja', $abilities))
        ->toThrow(InvalidValueException::class, 'roles.invalid_ability');
})->with([
    'empty' => [null],
    'staff' => ['staff:manage'],
    'customer' => ['customer:own'],
    'platform' => ['platform:businesses'],
    'unknown' => ['unknown:permission'],
]);
