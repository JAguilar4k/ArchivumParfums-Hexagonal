<?php

declare(strict_types=1);

namespace Src\Shared\Domain\ValueObjects;

use Normalizer;

/**
 * What a note or an occasion says, without the differences in how it was written: case, accents, spaces, plural and
 * the words that only introduce an occasion. "Cena" and "Cenas", "Neroli" and "Nerolí", or "Aire libre" and "Al aire
 * libre" share a key, so the store lists them once and new perfumes reuse the spelling it already has.
 */
final readonly class WordingKey
{
    /** Words that only introduce an occasion: "A diario", "Uso diario" and "Diario" are the same occasion. */
    private const array OCCASION_LEADS = ['a', 'al', 'el', 'la', 'los', 'las', 'en', 'de', 'para', 'uso', 'actividad'];

    private function __construct(public string $value) {}

    /** The key of a note: same text, ignoring case, accents, spaces and plural. */
    public static function ofNote(string $text): self
    {
        return new self(implode(' ', array_map(self::singular(...), self::words($text))));
    }

    /** The key of an occasion: like a note, and also without the words that only introduce it. */
    public static function ofOccasion(string $text): self
    {
        $words = array_map(self::singular(...), self::words($text));

        while (count($words) > 1 && in_array($words[0], self::OCCASION_LEADS, true)) {
            array_shift($words);
        }

        return new self(implode(' ', $words));
    }

    /**
     * @param  array<array-key, int>  $uses
     * @param  callable(string): self  $keyOf
     * @return array<array-key, non-empty-array<array-key, int>>
     */
    public static function groups(array $uses, callable $keyOf): array
    {
        $groups = [];

        foreach ($uses as $spelling => $count) {
            $groups[$keyOf((string) $spelling)->value][$spelling] = $count;
        }

        return $groups;
    }

    /**
     * Choose the spelling to keep among the ones that share a key: the one more perfumes use, then the shorter one,
     * then the first in alphabetical order, so the choice is always the same.
     *
     * @param  non-empty-array<array-key, int>  $uses  how many perfumes use each spelling
     */
    public static function preferred(array $uses): string
    {
        $spellings = array_map(strval(...), array_keys($uses));

        usort($spellings, fn (string $a, string $b): int => [$uses[$b], mb_strlen($a), $a] <=> [$uses[$a], mb_strlen($b), $b]);

        return $spellings[0];
    }

    /** @return list<string> the lowercase words of the text, without accents */
    private static function words(string $text): array
    {
        $text = Normalizer::normalize($text) ?: $text;
        $plain = strtr(mb_strtolower(trim($text)), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'à' => 'a', 'è' => 'e', 'ï' => 'i']);

        return array_values(array_filter(preg_split('/[\s\-]+/u', $plain) ?: [], fn (string $word): bool => $word !== ''));
    }

    /**
     * The Spanish singular of a word, by its ending: "flores" → "flor", "nueces" → "nuez", "cenas" → "cena". Words of
     * three letters or fewer stay as they are, so "mes" or "sal" are never cut.
     */
    private static function singular(string $word): string
    {
        if (mb_strlen($word) <= 3) {
            return $word;
        }

        return match (true) {
            str_ends_with($word, 'ces') => mb_substr($word, 0, -3).'z',
            preg_match('/[lnrdjy]es$/u', $word) === 1 => mb_substr($word, 0, -2),
            preg_match('/[aeiou]s$/u', $word) === 1 => mb_substr($word, 0, -1),
            default => $word,
        };
    }
}
