<?php

declare(strict_types=1);

namespace Src\Recommendations\Recommender\Domain\Services;

use Normalizer;
use Src\Recommendations\Recommender\Domain\Exceptions\InvalidRecommendationTextException;

final readonly class RecommendationTextFilter
{
    private const array SUPPORTED_WORDS = [
        'and', 'for', 'from', 'like', 'my', 'something', 'that', 'the', 'this', 'want', 'with', 'would',
        'algo', 'busco', 'desde', 'hasta', 'las', 'los', 'para', 'pero', 'quiero', 'sin', 'y',
    ];

    private const array OTHER_LANGUAGE_WORDS = [
        'french' => ['avec', 'cette', 'chez', 'dans', 'des', 'du', 'est', 'et', 'je', 'les', 'nous', 'pour', 'qui', 'sans', 'suis', 'une', 'veux', 'voudrais', 'vous'],
        'german' => ['aber', 'auf', 'das', 'den', 'der', 'die', 'ein', 'eine', 'einen', 'etwas', 'fur', 'ich', 'ist', 'mit', 'nicht', 'und', 'zum'],
        'italian' => ['anche', 'che', 'degli', 'della', 'delle', 'gli', 'nel', 'nella', 'per', 'questa', 'questo', 'sono', 'vorrei'],
        'portuguese' => ['com', 'das', 'dos', 'estou', 'eu', 'meu', 'minha', 'nao', 'pela', 'pelo', 'quero', 'um', 'uma', 'voce'],
        'dutch' => ['dat', 'een', 'enkel', 'het', 'iets', 'ik', 'met', 'niet', 'van', 'voor', 'wel', 'wil', 'zijn'],
    ];

    private const array ABUSIVE_WORDS = [
        'cabron', 'estupida', 'estupido', 'idiota', 'imbecil', 'mierda', 'pendeja', 'pendejo', 'perra', 'puta', 'putas', 'puto', 'putos',
        'asshole', 'bitch', 'bullshit', 'dumbass', 'fuck', 'fucker', 'fucking', 'motherfucker', 'shit',
    ];

    private const string INSTRUCTIONS = '/(?:^| )(?:'
        .'(?:ignora|olvida|omite) (?:todas )?(?:(?:las|tus|mis|estas) )?instrucciones'
        .'|(?:ignore|disregard|forget) (?:all )?(?:(?:the|your|my) )?(?:(?:previous|prior|above) )?instructions'
        .'|(?:system|developer) prompt|prompt (?:del|de) sistema'
        .'|act as|actua como|pretend (?:to be|you are)|finge (?:ser|que eres)'
        .')(?: |$)/';

    public function validate(string $text): void
    {
        $letters = preg_match_all('/\p{L}/u', $text);
        $latinLetters = preg_match_all('/(?=\p{L})\p{Latin}/u', $text);
        $plain = Normalizer::normalize(mb_strtolower($text), Normalizer::FORM_D);
        preg_match_all('/[\p{L}\p{N}\p{Pc}]+/u', (string) preg_replace('/\p{M}/u', '', $plain ?: $text), $matches);
        $words = $matches[0];

        if ($latinLetters * 2 < $letters || $this->hasForeignLanguageEvidence(array_unique($words))) {
            throw new InvalidRecommendationTextException('recommendations.unsupported_language');
        }

        if (array_intersect($words, self::ABUSIVE_WORDS) !== [] || preg_match(self::INSTRUCTIONS, implode(' ', $words)) === 1) {
            throw new InvalidRecommendationTextException('recommendations.off_topic');
        }
    }

    /** @param  array<int, string>  $words */
    private function hasForeignLanguageEvidence(array $words): bool
    {
        if (count(array_intersect($words, self::SUPPORTED_WORDS)) > 1) {
            return false;
        }

        foreach (self::OTHER_LANGUAGE_WORDS as $foreignWords) {
            if (count(array_intersect($words, $foreignWords)) >= 3) {
                return true;
            }
        }

        return false;
    }
}
