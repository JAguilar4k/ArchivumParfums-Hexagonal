<?php

declare(strict_types=1);

use Src\Purchasing\Suppliers\Domain\Entities\Supplier;
use Src\Purchasing\Suppliers\Domain\ValueObjects\SupplierId;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Domain\ValueObjects\BusinessId;

it('R41: registers the contact of an active supplier with a fixed default of 21 days', function () {
    $id = new SupplierId('0192f0c4-0000-7000-9000-000000000001');
    $businessId = new BusinessId('0192f0c4-0000-7000-9000-000000000002');
    $supplier = Supplier::create($id, $businessId, '  Aromas de Muestra  ', 'Andrea Ejemplo', '+1 202-555-0146', 'andrea@proveedores.test', notes: 'Pedidos los lunes');

    expect($supplier->name)->toBe('Aromas de Muestra')
        ->and($supplier->contactName)->toBe('Andrea Ejemplo')
        ->and($supplier->phone)->toBe('+1 202-555-0146')
        ->and($supplier->email)->toBe('andrea@proveedores.test')
        ->and($supplier->leadTimeDays)->toBe(21)
        ->and($supplier->notes)->toBe('Pedidos los lunes')
        ->and($supplier->isActive)->toBeTrue();

    $supplier->deactivate();
    $restored = Supplier::reconstitute($id, $businessId, $supplier->name, $supplier->contactName, $supplier->phone, $supplier->email, $supplier->leadTimeDays, $supplier->notes, $supplier->isActive);

    expect($restored)->toEqual($supplier)
        ->and($restored->isActive)->toBeFalse();

    $restored->activate();

    expect($restored->id)->toBe($id)
        ->and($restored->isActive)->toBeTrue();
});

it('keeps supplier details intact when an edit violates an invariant', function (string $name, int $leadTimeDays, string $error) {
    $supplier = Supplier::create(
        new SupplierId('0192f0c4-0000-7000-9000-000000000001'),
        new BusinessId('0192f0c4-0000-7000-9000-000000000002'),
        'Aromas de Muestra',
        leadTimeDays: 0,
    );

    expect(fn () => $supplier->updateDetails($name, 'Andrea Ejemplo', null, null, $leadTimeDays, null))
        ->toThrow(InvalidValueException::class, $error)
        ->and($supplier->name)->toBe('Aromas de Muestra')
        ->and($supplier->contactName)->toBeNull()
        ->and($supplier->leadTimeDays)->toBe(0);
})->with([
    'blank name' => [' ', 14, 'purchasing.supplier.name_required'],
    'negative lead time' => ['Otro proveedor', -1, 'purchasing.supplier.invalid_lead_time'],
    'lead time over the storage limit' => ['Otro proveedor', 2147483648, 'purchasing.supplier.invalid_lead_time'],
]);
