<?php

declare(strict_types=1);

namespace Tests\Support\Catalog;

use Src\Catalog\Perfumes\Application\Contracts\PerfumeSearch;
use Src\Catalog\Perfumes\Application\DTOs\PerfumePage;
use Src\Catalog\Perfumes\Domain\Contracts\PerfumeRepository;
use Src\Catalog\Perfumes\Domain\Entities\Perfume;
use Src\Catalog\Perfumes\Domain\ValueObjects\Brand;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeId;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeName;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeNote;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeVariantId;
use Src\Catalog\Perfumes\Domain\ValueObjects\TagKind;

final class InMemoryPerfumeRepository implements PerfumeRepository, PerfumeSearch
{
    /** @var array<string, Perfume> */
    private array $perfumes = [];

    private int $sequence = 0;

    /** Generate a predictable identity. */
    public function nextId(): PerfumeId
    {
        return new PerfumeId(sprintf('0192f0c4-0000-7000-9000-%012d', ++$this->sequence));
    }

    /** Generate a predictable identity for a presentation. */
    public function nextVariantId(): PerfumeVariantId
    {
        return new PerfumeVariantId(sprintf('0192f0c4-0001-7000-9000-%012d', ++$this->sequence));
    }

    /** Store the perfume. */
    public function save(Perfume $perfume): void
    {
        $this->perfumes[$perfume->id->value] = $perfume;
    }

    /** Find a perfume by its identity. */
    public function find(PerfumeId $id): ?Perfume
    {
        return $this->perfumes[$id->value] ?? null;
    }

    /** Return the current state; an in-memory operation has no competing connection. */
    public function findForUpdate(PerfumeId $id): ?Perfume
    {
        return $this->find($id);
    }

    public function lockWordings(): void {}

    /** Count, among the stored perfumes, the ones that use each spelling of a note and of an occasion. */
    public function wordingsInUse(?PerfumeId $except = null): array
    {
        $notes = [];
        $occasions = [];

        foreach ($this->perfumes as $perfume) {
            if ($perfume->id->value === $except?->value) {
                continue;
            }

            foreach (array_unique(array_map(fn (PerfumeNote $note): string => $note->note, $perfume->notes)) as $note) {
                $notes[$note] = ($notes[$note] ?? 0) + 1;
            }

            foreach ($perfume->tags as $tag) {
                if ($tag->kind === TagKind::Occasion) {
                    $occasions[$tag->value] = ($occasions[$tag->value] ?? 0) + 1;
                }
            }
        }

        return ['notes' => $notes, 'occasions' => $occasions];
    }

    public function findByBrandAndName(Brand $brand, PerfumeName $name, bool $lock = false): ?Perfume
    {
        $matches = array_filter($this->perfumes, fn (Perfume $perfume): bool => $perfume->brand->value === $brand->value
            && $perfume->name->value === $name->value);
        ksort($matches, SORT_STRING);

        return reset($matches) ?: null;
    }

    /** Search the stored perfumes by brand and name and page the result. This fake stores no photos. */
    public function search(?string $text, int $page, int $perPage, bool $withoutPhoto = false): PerfumePage
    {
        $found = array_values(array_filter(
            $this->perfumes,
            fn (Perfume $perfume): bool => $text === null
                || str_contains(mb_strtolower($perfume->brand->value), mb_strtolower($text))
                || str_contains(mb_strtolower($perfume->name->value), mb_strtolower($text)),
        ));
        usort($found, fn (Perfume $a, Perfume $b): int => [mb_strtolower($a->brand->value), mb_strtolower($a->name->value)] <=> [mb_strtolower($b->brand->value), mb_strtolower($b->name->value)]);

        return new PerfumePage(array_slice($found, ($page - 1) * $perPage, $perPage), count($found), $page, $perPage);
    }

    /** Count the stored perfumes. */
    public function count(): int
    {
        return count($this->perfumes);
    }
}
