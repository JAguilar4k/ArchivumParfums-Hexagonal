<?php

declare(strict_types=1);

namespace Src\Recommendations\Recommender\Domain\ValueObjects;

/**
 * A family of notes a customer names with one adjective, such as "cítricas" or "marinas", or with what it evokes, such as
 * "playa" or "tierra después de la lluvia". The catalog writes the notes
 * of a perfume one by one ("Bergamota", "Limón"), so a text that names only the family would not find them. The value
 * is the word shown to the customer.
 */
enum ScentFamily: string
{
    case Citrus = 'cítricas';
    case Marine = 'marinas';
    case Woody = 'amaderadas';
    case Floral = 'florales';
    case Fruity = 'frutales';
    case Sweet = 'dulces';
    case Spicy = 'especiadas';
    case Green = 'verdes';
    case Earthy = 'terrosas';
    case Smoky = 'ahumadas';
    case Clean = 'limpias';

    /** The family that a generic note of the catalog names, such as "notas citricas", or null for a note of its own. */
    public static function ofGenericNote(string $plainNote): ?self
    {
        if (preg_match('/^(?:(?:notas?|acordes?) (?:de )?)?([\p{L}]+)$/u', $plainNote, $found) !== 1) {
            return null;
        }

        foreach (self::cases() as $family) {
            if ($family->position($found[1]) !== null) {
                return $family;
            }
        }

        return null;
    }

    /** Where the plain text, in lowercase and without accents, first names the family, or null when it does not. */
    public function position(string $plainText): ?int
    {
        $words = match ($this) {
            self::Citrus => 'citric[oa]s?',
            self::Marine => 'marin[oa]s?|acuatic[oa]s?|oceanic[oa]s?|mar|playas?|oceano',
            self::Woody => 'amaderad[oa]s?|maderas?|bosques?',
            self::Floral => 'floral(?:es)?|flores|jardin|jardines',
            self::Fruity => 'frutal(?:es)?|afrutad[oa]s?|frutas?',
            self::Sweet => 'dulces?|azucarad[oa]s?|postres?|reposteria',
            self::Spicy => 'especiad[oa]s?|especias',
            self::Green => 'verdes?|herbal(?:es)?',
            self::Earthy => 'terros[oa]s?|tierra|lluvia|montana|cafetal',
            self::Smoky => 'ahumad[oa]s?|humo|fogata|fogon|chimenea|lena',
            self::Clean => 'limpi[oa]s?|jabon|recien banad[oa]|ropa limpia',
        };

        return preg_match('/(?<![\p{L}\p{N}])(?:'.$words.')(?![\p{L}\p{N}])/u', $plainText, $found, PREG_OFFSET_CAPTURE) === 1 ? $found[0][1] : null;
    }

    /** Whether a plain note of the catalog, in lowercase and without accents, belongs to the family. */
    public function includes(string $plainNote): bool
    {
        $words = match ($this) {
            self::Citrus => 'citric[oa]s?|bergamota|limon|limones|lima|mandarina|naranja|pomelo|toronja|yuzu|cidra|clementina',
            self::Marine => 'marin[oa]s?|acuatic[oa]s?|oceanic[oa]s?|ozonic[oa]s?|salin[oa]s?|sal|mar|algas?|agua de mar',
            self::Woody => 'amaderad[oa]s?|maderas?|sandalo|cedro|vetiver|guayaco|oud|abedul|cipres|pino|roble',
            self::Floral => 'floral(?:es)?|flor|flores|(?<!pimienta )(?<!pomelo )rosas?|jazmin|lirio|peonia|gardenia|tuberosa|nardo|violeta|iris|azahar|ylang|magnolia|orquidea|geranio|fresia|neroli',
            self::Fruity => 'frutal(?:es)?|afrutad[oa]s?|frutas?|manzana|pera|melocoton|durazno|frambuesa|fresa|mora|grosellas?|pina|mango|cereza|ciruela|maracuya',
            self::Sweet => 'dulces?|azucarad[oa]s?|azucar|caramelo|vainilla|miel|chocolate|cacao|praline|tonka|toffee|malvavisco',
            self::Spicy => 'especiad[oa]s?|especias|canela|pimienta|cardamomo|clavo|nuez moscada|jengibre|azafran|comino',
            self::Green => 'verdes?|herbal(?:es)?|herbace[oa]s?|hierbas?|galbano',
            self::Earthy => 'terros[oa]s?|tierra|lluvia|petricor|geosmina|musgo|pachuli|vetiver',
            self::Smoky => 'ahumad[oa]s?|humo|incienso|abedul|tabaco|guayaco|cuero',
            self::Clean => 'limpi[oa]s?|jabon|algodon|aldehid[oa]s?|aldehidic[oa]s?|almizcle blanco|lavanda',
        };

        return preg_match('/(?<![\p{L}\p{N}])(?:'.$words.')(?![\p{L}\p{N}])/u', $plainNote) === 1;
    }
}
