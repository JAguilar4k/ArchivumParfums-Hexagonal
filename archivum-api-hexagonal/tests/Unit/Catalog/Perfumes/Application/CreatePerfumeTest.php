<?php

declare(strict_types=1);

use Src\Catalog\Perfumes\Application\DTOs\CreatePerfumeCommand;
use Src\Catalog\Perfumes\Application\UseCases\CreatePerfume;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeNote;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeTag;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Tests\Support\Catalog\FixedBusinessContext;
use Tests\Support\Catalog\InMemoryPerfumeRepository;
use Tests\Support\Shared\RecordingTransactionRunner;

const CREATE_PERFUME_BUSINESS = '0192f0c4-aaaa-7000-9000-000000000001';
const CREATE_PERFUME_OTHER_BUSINESS = '0192f0c4-aaaa-7000-9000-000000000002';

/**
 * Wire the use case to an in-memory repository and a session of the first business.
 *
 * @return array{CreatePerfume, InMemoryPerfumeRepository, FixedBusinessContext, RecordingTransactionRunner}
 */
function createPerfumeWiring(): array
{
    $perfumes = new InMemoryPerfumeRepository;
    $context = new FixedBusinessContext(new BusinessId(CREATE_PERFUME_BUSINESS));
    $transaction = new RecordingTransactionRunner;

    return [new CreatePerfume($perfumes, $context, $transaction), $perfumes, $context, $transaction];
}

/** A fictitious command, with the parts that a test changes given by name. */
function createPerfumeCommand(
    string $brand = 'Tom Ford',
    string $name = 'Oud Wood',
    ?string $concentration = 'EDP',
    bool $isActive = true,
): CreatePerfumeCommand {
    return new CreatePerfumeCommand(
        $brand,
        $name,
        $concentration,
        'unisex',
        'Amaderada',
        null,
        ['top' => ['Cardamomo'], 'heart' => [], 'base' => ['Oud', 'Sándalo']],
        ['time_of_day' => ['night'], 'climate' => ['cold'], 'occasion' => ['Cena']],
        $isActive,
    );
}

it('creates the perfume with its notes and tags in the business of the session', function () {
    [$createPerfume, $perfumes, , $transaction] = createPerfumeWiring();

    $perfume = $createPerfume->execute(createPerfumeCommand());

    expect($perfume->businessId->value)->toBe(CREATE_PERFUME_BUSINESS)
        ->and($perfume->brand->value)->toBe('Tom Ford')
        ->and($perfume->isActive)->toBeTrue()
        ->and($perfume->notes)->toHaveCount(3)
        ->and($perfume->tags)->toHaveCount(3)
        ->and($perfume->variants)->toBe([])
        ->and($perfumes->find($perfume->id))->toBe($perfume)
        ->and($transaction->runs())->toBe(1);
});

it('creates the perfume inactive when the owner asks for it', function () {
    [$createPerfume] = createPerfumeWiring();

    expect($createPerfume->execute(createPerfumeCommand(isActive: false))->isActive)->toBeFalse();
});

it('keeps one spelling across layers and one occurrence per layer and occasion when the store has no spelling', function () {
    [$createPerfume] = createPerfumeWiring();
    $perfume = $createPerfume->execute(new CreatePerfumeCommand(
        'Casa Prueba', 'Alba', null, null, null, null,
        ['top' => ['Nerolí', 'Neroli'], 'heart' => ['Neroli'], 'base' => []],
        ['occasion' => ['Cena', 'Cenas'], 'climate' => ['warm', 'cold'], 'time_of_day' => ['night']], true,
    ));

    expect(array_map(fn (PerfumeNote $note): string => $note->layer->value.':'.$note->note, $perfume->notes))
        ->toBe(['heart:Nerolí', 'top:Nerolí']);
    expect(array_map(fn (PerfumeTag $tag): string => $tag->value, $perfume->tags))->toBe(['cold', 'warm', 'Cena', 'night']);
});

it('reuses the spellings of another perfume in the store', function () {
    [$createPerfume] = createPerfumeWiring();
    $createPerfume->execute(createPerfumeCommand());

    $perfume = $createPerfume->execute(new CreatePerfumeCommand(
        'Casa Prueba', 'Alba', null, null, null, null,
        ['top' => ['Sandalos'], 'heart' => [], 'base' => []],
        ['time_of_day' => [], 'climate' => [], 'occasion' => ['Cenas']], true,
    ));

    expect($perfume->notes[0]->note)->toBe('Sándalo');
    expect($perfume->tags[0]->value)->toBe('Cena');
});

it('takes the business from the session, which can be any of them', function () {
    [$createPerfume, , $context] = createPerfumeWiring();
    $context->switchTo(new BusinessId(CREATE_PERFUME_OTHER_BUSINESS));

    expect($createPerfume->execute(createPerfumeCommand())->businessId->value)->toBe(CREATE_PERFUME_OTHER_BUSINESS);
});

it('rejects the data the domain cannot hold and stores nothing', function (Closure $command, string $key) {
    [$createPerfume, $perfumes] = createPerfumeWiring();

    expect(fn () => $createPerfume->execute($command()))->toThrow(InvalidValueException::class, $key)
        ->and($perfumes->count())->toBe(0);
})->with([
    'empty brand' => [fn () => createPerfumeCommand(brand: ' '), 'catalog.brand_invalid'],
    'empty name' => [fn () => createPerfumeCommand(name: ''), 'catalog.name_invalid'],
    'moment outside the list' => [
        fn () => new CreatePerfumeCommand('A', 'B', null, null, null, null, ['top' => [], 'heart' => [], 'base' => []], ['time_of_day' => ['evening'], 'climate' => [], 'occasion' => []], true),
        'catalog.time_of_day_invalid',
    ],
    'climate outside the list' => [
        fn () => new CreatePerfumeCommand('A', 'B', null, null, null, null, ['top' => [], 'heart' => [], 'base' => []], ['time_of_day' => [], 'climate' => ['hot'], 'occasion' => []], true),
        'catalog.climate_invalid',
    ],
]);
