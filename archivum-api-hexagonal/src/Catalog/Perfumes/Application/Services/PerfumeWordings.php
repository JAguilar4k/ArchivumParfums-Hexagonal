<?php

declare(strict_types=1);

namespace Src\Catalog\Perfumes\Application\Services;

use Src\Catalog\Perfumes\Domain\ValueObjects\KnownSpellings;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeNote;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeTag;
use Src\Catalog\Perfumes\Domain\ValueObjects\TagKind;
use Src\Shared\Domain\ValueObjects\WordingKey;

final readonly class PerfumeWordings
{
    private KnownSpellings $notes;

    private KnownSpellings $occasions;

    /** @param  array{notes: array<array-key, int>, occasions: array<array-key, int>}  $uses */
    public function __construct(array $uses)
    {
        $this->notes = KnownSpellings::ofNotes($uses['notes']);
        $this->occasions = KnownSpellings::ofOccasions($uses['occasions']);
    }

    /**
     * @param  array<string, list<string>>  $replaced
     * @param  list<PerfumeNote>  $previous
     * @return list<PerfumeNote>
     */
    public function notes(array $replaced, array $previous = []): array
    {
        $notes = [];
        foreach ($replaced as $layer => $texts) {
            foreach ($texts as $text) {
                $notes[] = PerfumeNote::fromStored($layer, $text);
            }
        }

        $retained = array_filter($previous, fn (PerfumeNote $note): bool => ! array_key_exists($note->layer->value, $replaced));
        $spellings = [];
        $unique = [];
        foreach ([...$notes, ...$retained] as $note) {
            $key = WordingKey::ofNote($note->note)->value;
            $spellings[$key] ??= $this->notes->spellingOf($note->note);
            $unique[$note->layer->value.'|'.$key] ??= new PerfumeNote($note->layer, $spellings[$key]);
        }

        return array_values($unique);
    }

    /**
     * @param  array<string, list<string>>  $replaced
     * @param  list<PerfumeTag>  $previous
     * @return list<PerfumeTag>
     */
    public function tags(array $replaced, array $previous = []): array
    {
        $tags = array_filter($previous, fn (PerfumeTag $tag): bool => ! array_key_exists($tag->kind->value, $replaced));

        foreach ($replaced as $kind => $texts) {
            foreach ($texts as $text) {
                $tags[] = PerfumeTag::fromStored($kind, $text);
            }
        }

        $unique = [];
        $occasions = [];
        foreach ($tags as $tag) {
            if ($tag->kind !== TagKind::Occasion) {
                $unique[] = $tag;

                continue;
            }

            $spelling = $this->occasions->spellingOf($tag->value);
            $key = WordingKey::ofOccasion($spelling)->value;
            $occasions[$key] ??= PerfumeTag::occasion($spelling);
        }

        return [...$unique, ...array_values($occasions)];
    }
}
