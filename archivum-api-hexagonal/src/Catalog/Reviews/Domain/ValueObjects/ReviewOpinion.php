<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Domain\ValueObjects;

use Src\Shared\Domain\Exceptions\InvalidValueException;

/** What the AI read in the reviews. It comes from outside, so nothing out of these limits gets in. */
final readonly class ReviewOpinion
{
    public const int MAX_PHRASES = 5;

    public const int MAX_PHRASE_LENGTH = 160;

    /** @var list<string> */
    public array $pros;

    /** @var list<string> */
    public array $cons;

    /**
     * @param  list<string>  $pros
     * @param  list<string>  $cons
     *
     * @throws InvalidValueException
     */
    public function __construct(array $pros, array $cons, public Tone $tone)
    {
        $this->pros = self::phrases($pros);
        $this->cons = self::phrases($cons);
    }

    /**
     * @param  list<string>  $phrases
     * @return list<string>
     */
    private static function phrases(array $phrases): array
    {
        $phrases = array_map(trim(...), $phrases);

        foreach ($phrases as $phrase) {
            if ($phrase === '' || mb_strlen($phrase) > self::MAX_PHRASE_LENGTH) {
                throw new InvalidValueException('catalog.review.summary_invalid');
            }
        }

        if (count($phrases) > self::MAX_PHRASES) {
            throw new InvalidValueException('catalog.review.summary_invalid');
        }

        return $phrases;
    }
}
