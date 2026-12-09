<?php

declare(strict_types=1);

use Src\Shared\Domain\ValueObjects\WordingKey;

describe('the key of an occasion', function (): void {
    it('joins the spellings the preview store had twice', function (array $spellings): void {
        $keys = array_unique(array_map(fn (string $text): string => WordingKey::ofOccasion($text)->value, $spellings));

        expect($keys)->toHaveCount(1);
    })->with([
        'plural' => [['Cena', 'Cenas']],
        'plural in -es' => [['Celebración', 'Celebraciones']],
        'plural of both words' => [['Ocasión Especial', 'Ocasiones Especiales']],
        'case and plural' => [['Salida informal', 'Salidas Informales']],
        'words that introduce it' => [['Aire Libre', 'Al Aire Libre', 'Actividad Al Aire Libre', 'Actividades Al Aire Libre']],
        'daily use' => [['Diario', 'A Diario', 'Uso Diario']],
    ]);

    it('keeps apart the occasions that are not the same', function (string $one, string $other): void {
        expect(WordingKey::ofOccasion($one)->value)->not->toBe(WordingKey::ofOccasion($other)->value);
    })->with([
        ['Evento', 'Evento Formal'],
        ['Salida', 'Salida Nocturna'],
        ['Reunión Informal', 'Reuniones Sociales'],
    ]);
});

describe('the key of a note', function (): void {
    it('ignores case, accents, spaces and plural', function (string $one, string $other): void {
        expect(WordingKey::ofNote($one)->value)->toBe(WordingKey::ofNote($other)->value);
    })->with([
        ['Neroli', 'Nerolí'],
        ['Neroli', "Neroli\u{0301}"],
        ['Almendra', 'Almendras'],
        ['Hoja De Violeta', 'Hojas de  violeta'],
        ['Madera flotada', 'Madera Flotada'],
        ['Flor', 'Flores'],
        ['Nuez', 'Nueces'],
    ]);

    it('never cuts a short word or joins different notes', function (): void {
        expect(WordingKey::ofNote('Sal')->value)->toBe('sal')
            ->and(WordingKey::ofNote('Té')->value)->toBe('te')
            ->and(WordingKey::ofNote('Rosa')->value)->not->toBe(WordingKey::ofNote('Rosa Blanca')->value)
            // Only occasions drop the words that introduce them.
            ->and(WordingKey::ofNote('Al Aire Libre')->value)->not->toBe(WordingKey::ofNote('Aire Libre')->value);
    });
});

describe('the spelling that stays', function (): void {
    it('is the one more perfumes use, then the shorter, then the first alphabetically', function (): void {
        expect(WordingKey::preferred(['Cenas' => 3, 'Cena' => 7]))->toBe('Cena')
            ->and(WordingKey::preferred(['Celebraciones' => 9, 'Celebración' => 2]))->toBe('Celebraciones')
            ->and(WordingKey::preferred(['Al Aire Libre' => 4, 'Aire Libre' => 4]))->toBe('Aire Libre')
            ->and(WordingKey::preferred(['Nerolí' => 1, 'Neroli' => 1]))->toBe('Neroli');
    });
});
