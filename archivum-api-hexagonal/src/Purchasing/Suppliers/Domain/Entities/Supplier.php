<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Domain\Entities;

use Src\Purchasing\Suppliers\Domain\ValueObjects\SupplierId;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Domain\ValueObjects\BusinessId;

final class Supplier
{
    public const int DEFAULT_LEAD_TIME_DAYS = 21;

    public const int MAX_LEAD_TIME_DAYS = 2147483647;

    private function __construct(
        public readonly SupplierId $id,
        public readonly BusinessId $businessId,
        public private(set) string $name,
        public private(set) ?string $contactName,
        public private(set) ?string $phone,
        public private(set) ?string $email,
        public private(set) int $leadTimeDays,
        public private(set) ?string $notes,
        public private(set) bool $isActive,
    ) {
        self::validateDetails($name, $leadTimeDays);
    }

    public static function create(
        SupplierId $id,
        BusinessId $businessId,
        string $name,
        ?string $contactName = null,
        ?string $phone = null,
        ?string $email = null,
        int $leadTimeDays = self::DEFAULT_LEAD_TIME_DAYS,
        ?string $notes = null,
    ): self {
        return new self($id, $businessId, trim($name), $contactName, $phone, $email, $leadTimeDays, $notes, true);
    }

    public static function reconstitute(
        SupplierId $id,
        BusinessId $businessId,
        string $name,
        ?string $contactName,
        ?string $phone,
        ?string $email,
        int $leadTimeDays,
        ?string $notes,
        bool $isActive,
    ): self {
        return new self($id, $businessId, $name, $contactName, $phone, $email, $leadTimeDays, $notes, $isActive);
    }

    public function updateDetails(
        string $name,
        ?string $contactName,
        ?string $phone,
        ?string $email,
        int $leadTimeDays,
        ?string $notes,
    ): void {
        $name = trim($name);
        self::validateDetails($name, $leadTimeDays);

        $this->name = $name;
        $this->contactName = $contactName;
        $this->phone = $phone;
        $this->email = $email;
        $this->leadTimeDays = $leadTimeDays;
        $this->notes = $notes;
    }

    public function activate(): void
    {
        $this->isActive = true;
    }

    public function deactivate(): void
    {
        $this->isActive = false;
    }

    private static function validateDetails(string $name, int $leadTimeDays): void
    {
        if (trim($name) === '') {
            throw new InvalidValueException('purchasing.supplier.name_required');
        }

        if ($leadTimeDays < 0 || $leadTimeDays > self::MAX_LEAD_TIME_DAYS) {
            throw new InvalidValueException('purchasing.supplier.invalid_lead_time');
        }
    }
}
