<?php

declare(strict_types=1);

return [
    'supplier' => [
        'name_required' => 'El nombre del proveedor es obligatorio.',
        'duplicate_name' => 'Ya existe un proveedor con ese nombre en la tienda.',
        'invalid_lead_time' => 'El tiempo de entrega debe ser un número válido de días, desde cero.',
        'not_found' => 'No se encontró el proveedor.',
    ],
    'catalog_import' => [
        'invalid_input' => 'Los datos de la importación no son válidos.',
        'invalid_file' => 'El archivo debe ser una hoja CSV o XLSX válida.',
        'file_too_large' => 'El archivo no puede superar los 5 MB.',
        'sheet_too_large' => 'La hoja excede el límite de filas o de datos admitido.',
        'unknown_column' => 'El encabezado indicado debe existir una sola vez en la primera fila.',
        'reused_column' => 'Elegí un encabezado distinto para cada campo.',
        'invalid_brand' => 'Ingresá una marca de hasta 120 caracteres.',
        'invalid_name' => 'Ingresá un nombre de hasta 120 caracteres.',
        'invalid_size' => 'Ingresá un tamaño entero entre 1 y 32.767 ml.',
        'invalid_cost' => 'Ingresá un costo entero en colones, desde cero y dentro del rango permitido por el margen.',
        'duplicate_variant' => 'Ya hay una fila válida para este perfume y tamaño.',
        'not_found' => 'No se encontró la importación.',
        'already_confirmed' => 'La importación ya fue confirmada.',
        'price_out_of_range' => 'El costo y el margen actual de la tienda superan el precio máximo permitido.',
    ],
    'purchase_order' => [
        'not_found' => 'No se encontró la orden de compra.',
        'invalid_input' => 'Los datos de la orden de compra no son válidos.',
        'unavailable_line' => 'Esa línea no es una botella pendiente de un pedido confirmado, o ya está en otra orden de compra.',
        'no_supplier_cost' => 'Ese proveedor no tiene un costo para la presentación de esta línea.',
        'missing_line' => 'Indicá la cantidad recibida de cada línea de la orden.',
        'lines_required' => 'La orden de compra debe tener líneas.',
        'duplicate_line' => 'Una línea de la orden de compra está repetida.',
        'unknown_line' => 'La línea no pertenece a la orden de compra.',
        'invalid_quantity' => 'La cantidad pedida debe ser un entero positivo.',
        'invalid_received_quantity' => 'La cantidad recibida debe estar entre cero y la cantidad pedida.',
        'invalid_transition' => 'La orden de compra no permite esa acción en su estado actual.',
    ],
];
