<?php

declare(strict_types=1);

return [
    'supplier' => [
        'name_required' => 'El nombre del proveedor es obligatorio.',
        'duplicate_name' => 'Ya existe un proveedor con ese nombre en la tienda.',
        'invalid_lead_time' => 'El tiempo de entrega debe ser un número válido de días, desde cero.',
        'not_found' => 'No se encontró el proveedor.',
    ],
    'purchase_order' => [
        'lines_required' => 'La orden de compra debe tener líneas.',
        'duplicate_line' => 'Una línea de la orden de compra está repetida.',
        'unknown_line' => 'La línea no pertenece a la orden de compra.',
        'invalid_quantity' => 'La cantidad pedida debe ser un entero positivo.',
        'invalid_received_quantity' => 'La cantidad recibida debe estar entre cero y la cantidad pedida.',
        'invalid_transition' => 'La orden de compra no permite esa acción en su estado actual.',
    ],
];
