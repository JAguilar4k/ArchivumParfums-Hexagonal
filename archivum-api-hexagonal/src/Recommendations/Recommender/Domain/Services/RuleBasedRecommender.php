<?php

declare(strict_types=1);

namespace Src\Recommendations\Recommender\Domain\Services;

use Src\Recommendations\Recommender\Domain\Contracts\RuleReasons;
use Src\Recommendations\Recommender\Domain\ValueObjects\CatalogPerfume;
use Src\Recommendations\Recommender\Domain\ValueObjects\Climate;
use Src\Recommendations\Recommender\Domain\ValueObjects\CustomerPreferences;
use Src\Recommendations\Recommender\Domain\ValueObjects\PriceRange;
use Src\Recommendations\Recommender\Domain\ValueObjects\Recommendation;
use Src\Recommendations\Recommender\Domain\ValueObjects\RecommendationOrigin;
use Src\Recommendations\Recommender\Domain\ValueObjects\RuleMatch;
use Src\Recommendations\Recommender\Domain\ValueObjects\ScentFamily;
use Src\Recommendations\Recommender\Domain\ValueObjects\SuggestedPerfume;
use Src\Recommendations\Recommender\Domain\ValueObjects\TimeOfDay;
use Src\Shared\Domain\ValueObjects\WordingKey;

/**
 * The recommender without AI that answers when the AI fails, runs out of time or its suggestion does not validate
 * (R50). It reads the preferences by comparing the text, in lowercase and without accents, with the notes and the tags
 * of the store's showcase, scores each perfume by what it shares with them (RuleMatch) and suggests up to five, the
 * best first. It applies the same criterion as SuggestionValidator: only perfumes of the showcase sent, and only those
 * with a presentation within the budget.
 */
final readonly class RuleBasedRecommender
{
    /** Letters with an accent and their plain form, so "Ámbar" in a text finds the note "ámbar" and the other way round. */
    private const array PLAIN_LETTERS = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ñ' => 'n', 'ç' => 'c',
    ];

    public function __construct(private RuleReasons $reasons) {}

    /**
     * @param  list<CatalogPerfume>  $catalog  The perfumes of the store's showcase, the only ones it may recommend.
     * @param  list<string>  $evoked  The notes the AI finds in the text: the notes asked for when the text names none, and what decides between perfumes with the same score.
     */
    public function recommend(string $text, array $catalog, array $evoked = []): Recommendation
    {
        $preferences = $this->preferences($this->plain($text), $catalog, $evoked);

        // A perfume that shares nothing with the text has nothing to build its reason from: it is not recommended.
        $matches = array_values(array_filter(
            array_column($this->ranked($preferences, $catalog, $evoked), 'match'),
            fn (RuleMatch $match): bool => $match->score() > 0,
        ));

        return new Recommendation(
            RecommendationOrigin::Rules,
            $preferences,
            array_map(
                fn (RuleMatch $match): SuggestedPerfume => new SuggestedPerfume($match->perfumeId, $this->reasons->write($match)),
                array_slice($matches, 0, Recommendation::MAX_PERFUMES),
            ),
        );
    }

    /**
     * The perfumes of the showcase worth sending to the AI for the text, at most $limit, the ones that share the most
     * with it first. A showcase of thousands of perfumes would otherwise travel whole to the provider on every request:
     * hundreds of thousands of tokens that cost money and time and may not fit the 10 s limit (R50). Perfumes over the
     * budget are left out, since the validation discards them anyway (R49); when few perfumes share something with the
     * text, the rest of the showcase fills the list in its order, so the AI can still read what the rules do not.
     *
     * @param  list<CatalogPerfume>  $catalog  The perfumes of the store's showcase.
     * @param  list<string>  $evoked  The notes the AI finds in the text, as in recommend().
     * @return list<CatalogPerfume>
     */
    public function shortlist(string $text, array $catalog, int $limit, array $evoked = []): array
    {
        if (count($catalog) <= $limit) {
            return $catalog;
        }

        $preferences = $this->preferences($this->plain($text), $catalog, $evoked);

        return array_slice(array_column($this->ranked($preferences, $catalog, $evoked), 'perfume'), 0, $limit);
    }

    /**
     * The perfumes of the showcase within the budget, each with what it shares with the preferences, the best first.
     * Among perfumes with the same score go first the ones with the most notes evoked by the text, and then usort keeps
     * the order of the showcase.
     *
     * @param  list<CatalogPerfume>  $catalog
     * @param  list<string>  $evoked
     * @return list<array{perfume: CatalogPerfume, match: RuleMatch, evoked: int}>
     */
    private function ranked(CustomerPreferences $preferences, array $catalog, array $evoked): array
    {
        $evokedNotes = $this->evokedNotes($evoked, $catalog);
        $ranked = [];
        foreach ($catalog as $perfume) {
            if (($preferences->budget !== null || $preferences->minBudget !== null) && ! $perfume->fitsPrices($preferences->minBudget, $preferences->budget)) {
                continue;
            }

            $ranked[] = [
                'perfume' => $perfume,
                'match' => $this->match($perfume, $preferences),
                'evoked' => count($this->sharedNotes($perfume, $evokedNotes)),
            ];
        }

        usort($ranked, fn (array $first, array $second): int => [$second['match']->score(), $second['evoked']] <=> [$first['match']->score(), $first['evoked']]);

        return $ranked;
    }

    /**
     * What the text asks for, among what the showcase has: the notes it names, the time of day and the climate it
     * mentions first, the occasion it mentions first and the budget it gives. A text that names no note asks for the
     * ones it evokes.
     *
     * @param  list<CatalogPerfume>  $catalog
     * @param  list<string>  $evoked
     */
    private function preferences(string $text, array $catalog, array $evoked): CustomerPreferences
    {
        $prices = $this->pricesIn($text);
        $notes = $this->wantedNotes($text, $this->notes($catalog));

        return new CustomerPreferences(
            $notes === [] ? $this->evokedNotes($evoked, $catalog) : $notes,
            $this->mentionedValue($text, TimeOfDay::cases(), $this->tags($catalog, 'time_of_day')),
            $this->mentionedValue($text, Climate::cases(), $this->tags($catalog, 'climate')),
            $this->mentioned($text, $this->tags($catalog, 'occasion'), WordingKey::ofOccasion(...))[0] ?? null,
            $prices->max,
            $prices->min,
        );
    }

    /**
     * The notes of the showcase, each once: thousands of perfumes share a couple of thousand notes.
     *
     * @param  list<CatalogPerfume>  $catalog
     * @return list<string>
     */
    private function notes(array $catalog): array
    {
        $notes = [];
        foreach ($catalog as $perfume) {
            foreach ($perfume->notes as $note) {
                $notes[] = $note;
            }
        }

        return array_values(array_unique($notes));
    }

    /**
     * The evoked notes, as the showcase writes them.
     *
     * @param  list<string>  $evoked
     * @param  list<CatalogPerfume>  $catalog
     * @return list<string>
     */
    private function evokedNotes(array $evoked, array $catalog): array
    {
        return $evoked === [] ? [] : $this->wantedNotes($this->plain(implode(', ', $evoked)), $this->notes($catalog));
    }

    /** What the perfume shares with the preferences. */
    private function match(CatalogPerfume $perfume, CustomerPreferences $preferences): RuleMatch
    {
        $occasion = $preferences->occasion;
        $occasionKey = $occasion === null ? null : WordingKey::ofOccasion($this->plain($occasion))->value;
        $matchesOccasion = array_any($perfume->tags['occasion'],
            fn (string $tag): bool => WordingKey::ofOccasion($this->plain($tag))->value === $occasionKey);

        return new RuleMatch(
            $perfume->id,
            $this->sharedNotes($perfume, $preferences->notes),
            in_array($preferences->timeOfDay, $perfume->tags['time_of_day'], true) ? $preferences->timeOfDay : null,
            in_array($preferences->climate, $perfume->tags['climate'], true) ? $preferences->climate : null,
            $matchesOccasion ? $occasion : null,
            $preferences->budget !== null || $preferences->minBudget !== null,
        );
    }

    /**
     * The notes the text asks for: the ones it names as the catalog writes them, and the families it names with an
     * adjective, when the showcase has a note of that family. "Notas cítricas marinas" asks for both families.
     *
     * @param  list<string>  $notes  The notes of the showcase.
     * @return list<string>
     */
    private function wantedNotes(string $text, array $notes): array
    {
        // A generic note of the catalog, such as "Notas Cítricas", is read as its family and not as a note of its own.
        $named = array_values(array_filter(
            $this->mentioned($text, $notes, WordingKey::ofNote(...)),
            fn (string $note): bool => ScentFamily::ofGenericNote($this->plain($note)) === null,
        ));

        // The words of a named note do not name a family too: "té verde" does not ask for green notes.
        $rest = $text;
        foreach ($named as $note) {
            $plain = $this->plain($note);
            $rest = str_replace($plain, str_repeat(' ', strlen($plain)), $rest);
        }

        $plainNotes = array_unique(array_map($this->plain(...), $notes));
        $families = [];
        foreach (ScentFamily::cases() as $family) {
            $position = $family->position($rest);

            if ($position !== null && array_any($plainNotes, fn (string $note): bool => $family->includes($note))) {
                $families[$family->value] = $position;
            }
        }
        asort($families);

        return [...$named, ...array_keys($families)];
    }

    /**
     * The notes of the perfume that answer what the text asks for: every note it names and, for each family, one note
     * of the perfume, so a perfume with both families asked for goes before one with many notes of a single family.
     *
     * @param  list<string>  $wanted
     * @return list<string>
     */
    private function sharedNotes(CatalogPerfume $perfume, array $wanted): array
    {
        $shared = [];
        foreach ($wanted as $wantedNote) {
            $family = ScentFamily::tryFrom($wantedNote);
            $wantedKey = WordingKey::ofNote($this->plain($wantedNote))->value;

            foreach ($perfume->notes as $note) {
                $plain = $this->plain($note);
                $key = WordingKey::ofNote($plain)->value;

                if ($family === null ? $key === $wantedKey : $family->includes($plain)) {
                    $shared[$key] ??= $note;
                    break;
                }
            }
        }

        return array_values($shared);
    }

    /**
     * The phrases the text mentions, as the catalog writes them, each once and in the order the text mentions them.
     *
     * @param  list<string>  $phrases
     * @param  callable(string): WordingKey  $keyOf
     * @return list<string>
     */
    private function mentioned(string $text, array $phrases, callable $keyOf): array
    {
        $found = [];
        foreach ($phrases as $phrase) {
            $plain = $this->plain($phrase);
            $key = $keyOf($plain)->value;
            $position = $this->position($text, $plain) ?? $this->position($text, $key);

            if ($position !== null && (! isset($found[$key]) || $position < $found[$key]['position'])) {
                $found[$key] = ['phrase' => $phrase, 'position' => $position];
            }
        }

        usort($found, fn (array $first, array $second): int => $first['position'] <=> $second['position']);

        return array_column($found, 'phrase');
    }

    /**
     * The value the text mentions first, by any of its words, among the values the showcase tags its perfumes with.
     *
     * @param  list<TimeOfDay>|list<Climate>  $values
     * @param  list<string>  $tagged  The values of that kind in the tags of the showcase.
     */
    private function mentionedValue(string $text, array $values, array $tagged): ?string
    {
        $first = null;
        $firstPosition = PHP_INT_MAX;

        foreach ($values as $value) {
            if (! in_array($value->value, $tagged, true)) {
                continue;
            }

            foreach ($value->words() as $word) {
                $position = $this->position($text, $word);

                if ($position !== null && $position < $firstPosition) {
                    $first = $value->value;
                    $firstPosition = $position;
                }
            }
        }

        return $first;
    }

    /** The prices the customer's text gives. */
    public function prices(string $text): PriceRange
    {
        return $this->pricesIn($this->plain($text));
    }

    /**
     * The prices the plain text gives. Two amounts joined as a range ("entre 20 y 40 mil", "₡20 000 - ₡40 000") are its
     * two ends and an amount after words such as "más de" or "desde" is a minimum. Any other amount is a maximum, the
     * largest when there are several.
     */
    private function pricesIn(string $text): PriceRange
    {
        // "Entre 20 y 40 mil" gives the thousands only once.
        $text = (string) preg_replace('/(?<![\d.,])(\d{1,3})(\s*(?:y|a|-|–|hasta)\s*₡?\s*\d{1,3}\s*(?:mil|k)(?![\p{L}\p{N}]))/u', '$1 mil$2', $text);

        $min = null;
        $max = null;
        $previous = null;

        foreach ($this->amounts($text) as $amount) {
            $between = $previous === null ? null : substr($text, $previous['end'], $amount['start'] - $previous['end']);

            if ($previous !== null && preg_match('/^\s*(?:y|a|-|–|hasta)\s*(?:los )?$/u', (string) $between) === 1) {
                // The first end was read as a maximum, or as a minimum after "desde": now it is the low end.
                $min = min($previous['colones'], $amount['colones']);
                $max = max($previous['colones'], $amount['colones']);
            } elseif ($this->isMinimum(substr($text, 0, $amount['start']), substr($text, $amount['end']))) {
                $min = max($min ?? 0, $amount['colones']);
            } else {
                $max = max($max ?? 0, $amount['colones']);
            }

            $previous = $amount;
        }

        return $min !== null && $max !== null && $min > $max ? new PriceRange($max, $min) : new PriceRange($min, $max);
    }

    /** Whether the words around an amount make it the least to pay. "No más de" and "que no cueste más de" do not. */
    private function isMinimum(string $before, string $after): bool
    {
        if (preg_match('/^\s*(?:o mas|en adelante|para arriba|como minimo|minimo)(?![\p{L}\p{N}])/u', $after) === 1) {
            return true;
        }

        if (preg_match('/(?<!\p{L})(?:no|nada|nunca|sin)(?!\p{L})[^.,;]{0,25}(?:mas|arriba|encima) de (?:los )?$/u', $before) === 1) {
            return false;
        }

        return preg_match('/(?<!\p{L})(?:mas de|mayor(?:es)? (?:a|de)|superior(?:es)? a|minimo(?: de)?|al menos|por lo menos|no menos de|desde|a partir de|arriba de|encima de) ?(?:los )?$/u', $before) === 1;
    }

    /**
     * The amounts of money the plain text names, in colones. An amount is a number with ₡ before it, with "colones",
     * "mil" or "k" after it, written with thousands separators, of at least five digits, or of four after a word that
     * limits a price. A number of ml is not money, and neither is a short number such as an age or a year.
     *
     * @return list<array{colones: int, start: int, end: int}>
     */
    private function amounts(string $text): array
    {
        preg_match_all(
            '/(₡\s*)?(\d{1,3}(?:[ .,]\d{3})+|\d+)(\s*(?:mil|k)(?![\p{L}\p{N}]))?(\s*(?:colones|ml|mililitros?)(?![\p{L}\p{N}]))?/u',
            $text,
            $numbers,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
        );

        $amounts = [];
        foreach ($numbers as $number) {
            [$whole, $start] = $number[0];
            $unit = trim($number[4][0] ?? '');

            if ($unit !== '' && $unit !== 'colones') {
                continue;
            }

            $digits = (string) preg_replace('/\D/', '', $number[2][0]);
            $thousands = trim($number[3][0] ?? '') !== '';
            $colones = (int) $digits * ($thousands ? 1000 : 1);
            $limited = strlen($digits) === 4
                && preg_match('/(?<!\p{L})(?:(?:mas|menos) de|maximo(?: de)?|minimo(?: de)?|entre(?: \d{4,} y)?) $/u', substr($text, 0, $start)) === 1;
            $isMoney = trim($number[1][0]) !== '' || $thousands || $unit === 'colones' || $digits !== $number[2][0] || strlen($digits) >= 5 || $limited;

            if ($isMoney && $colones > 0) {
                $amounts[] = ['colones' => $colones, 'start' => $start, 'end' => $start + strlen($whole)];
            }
        }

        return $amounts;
    }

    /**
     * The values of one kind of tag across the showcase.
     *
     * @param  list<CatalogPerfume>  $catalog
     * @param  'time_of_day'|'climate'|'occasion'  $kind
     * @return list<string>
     */
    private function tags(array $catalog, string $kind): array
    {
        $tags = [];
        foreach ($catalog as $perfume) {
            foreach ($perfume->tags[$kind] as $tag) {
                $tags[] = $tag;
            }
        }

        return $tags;
    }

    /** Where the plain text first mentions the plain phrase as whole words, also in plural, or null when it does not. */
    private function position(string $text, string $phrase): ?int
    {
        if ($phrase === '') {
            return null;
        }

        if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($phrase, '/').'(?:e?s)?(?![\p{L}\p{N}])/u', $text, $found, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        return $found[0][1];
    }

    /** The text in lowercase, without accents and with single spaces, the form in which texts, notes and tags are compared. */
    private function plain(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', strtr(mb_strtolower($text), self::PLAIN_LETTERS)));
    }
}
