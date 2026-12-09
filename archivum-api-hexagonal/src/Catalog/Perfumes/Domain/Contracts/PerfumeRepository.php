<?php

declare(strict_types=1);

namespace Src\Catalog\Perfumes\Domain\Contracts;

use Src\Catalog\Perfumes\Domain\Entities\Perfume;
use Src\Catalog\Perfumes\Domain\Exceptions\DuplicateVariantSizeException;
use Src\Catalog\Perfumes\Domain\Exceptions\PerfumeNotFoundException;
use Src\Catalog\Perfumes\Domain\ValueObjects\Brand;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeId;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeName;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeVariantId;

interface PerfumeRepository
{
    /** Generate the identity of a new perfume. */
    public function nextId(): PerfumeId;

    /** Generate the identity of a new presentation. */
    public function nextVariantId(): PerfumeVariantId;

    /**
     * Persist a new or modified perfume with its notes, tags and presentations in the current business; a perfume of another
     * business is refused, as one that does not exist.
     *
     * @throws PerfumeNotFoundException
     * @throws DuplicateVariantSizeException
     */
    public function save(Perfume $perfume): void;

    /** Find a perfume of the current business by its identity. */
    public function find(PerfumeId $id): ?Perfume;

    /** Find a perfume of the current business and lock its stored state until the transaction ends. */
    public function findForUpdate(PerfumeId $id): ?Perfume;

    /** Find the oldest exact brand and name match in the current business. */
    public function findByBrandAndName(Brand $brand, PerfumeName $name, bool $lock = false): ?Perfume;

    /** Serialize writes of notes and occasions for the current business within the transaction. */
    public function lockWordings(): void;

    /**
     * How many perfumes of the current business use each spelling of a note and of an occasion, so a perfume that is
     * saved reuses the spelling the store already has instead of adding "Cenas" next to "Cena".
     *
     * @return array{notes: array<array-key, int>, occasions: array<array-key, int>}
     */
    public function wordingsInUse(?PerfumeId $except = null): array;
}
