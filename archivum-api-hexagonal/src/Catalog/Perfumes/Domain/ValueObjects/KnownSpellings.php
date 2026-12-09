<?php

declare(strict_types=1);

namespace Src\Catalog\Perfumes\Domain\ValueObjects;

use Closure;
use Src\Shared\Domain\ValueObjects\WordingKey;

/**
 * The spellings of notes or occasions a store already uses, one per wording key: a perfume that is saved with "Cenas"
 * gets "Cena" when the store writes it that way, so the same occasion is never stored twice.
 */
final readonly class KnownSpellings
{
    /**
     * @param  array<array-key, string>  $byKey
     * @param  Closure(string): WordingKey  $keyOf
     */
    private function __construct(private array $byKey, private Closure $keyOf) {}

    /** @param  array<array-key, int>  $uses  how many perfumes use each spelling of a note */
    public static function ofNotes(array $uses): self
    {
        return self::of($uses, WordingKey::ofNote(...));
    }

    /** @param  array<array-key, int>  $uses  how many perfumes use each spelling of an occasion */
    public static function ofOccasions(array $uses): self
    {
        return self::of($uses, WordingKey::ofOccasion(...));
    }

    /** The spelling the store already uses for the text, or the text itself when the store has none. */
    public function spellingOf(string $text): string
    {
        return $this->byKey[($this->keyOf)($text)->value] ?? trim($text);
    }

    /**
     * @param  array<array-key, int>  $uses
     * @param  Closure(string): WordingKey  $keyOf
     */
    private static function of(array $uses, Closure $keyOf): self
    {
        return new self(array_map(WordingKey::preferred(...), WordingKey::groups($uses, $keyOf)), $keyOf);
    }
}
