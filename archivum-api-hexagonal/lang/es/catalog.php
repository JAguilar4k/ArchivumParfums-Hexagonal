<?php

declare(strict_types=1);

return [

    'brand_invalid' => 'La marca es obligatoria y no puede superar los :max caracteres.',
    'climate_invalid' => 'El clima debe ser cálido, templado o frío.',
    'concentration_too_long' => 'La concentración no puede superar los :max caracteres.',
    'description_too_long' => 'La descripción no puede superar los :max caracteres.',
    'duplicate_note' => 'El perfume ya tiene esa nota en esa capa.',
    'duplicate_tag' => 'El perfume ya tiene esa etiqueta.',
    'duplicate_variant_id' => 'El perfume ya tiene una presentación con esa identidad.',
    'duplicate_variant_size' => 'El perfume ya tiene una presentación con esos mililitros.',
    'family_too_long' => 'La familia olfativa no puede superar los :max caracteres.',
    'gender_too_long' => 'El género no puede superar los :max caracteres.',
    'name_invalid' => 'El nombre del perfume es obligatorio y no puede superar los :max caracteres.',
    'note_invalid' => 'La nota es obligatoria y no puede superar los :max caracteres.',
    'note_layer_invalid' => 'La capa de la nota debe ser salida, corazón o fondo.',
    'occasion_invalid' => 'La ocasión es obligatoria y no puede superar los :max caracteres.',
    'perfume_not_found' => 'El perfume no existe.',
    'size_ml_invalid' => 'Los mililitros deben ser un número entero entre 1 y :max.',
    'tag_kind_invalid' => 'El tipo de etiqueta debe ser momento del día, clima u ocasión.',
    'showcase_order_invalid' => 'Elige precio_asc o precio_desc para ordenar por precio.',
    'showcase_price_range_invalid' => 'Escribe un precio mínimo menor o igual que el precio máximo.',
    'time_of_day_invalid' => 'El momento del día debe ser día, tarde o noche.',
    'variant_not_found' => 'El perfume no tiene esa presentación.',
    'unify_wordings_description' => 'Unifica las formas de las notas y ocasiones guardadas en cada tienda.',
    'unify_wordings_dry_run' => 'Revisa los cambios previstos. Esta ejecución no guarda cambios.',
    'unify_wordings_no_groups' => 'No hay variantes de notas u ocasiones para unificar.',
    'unify_wordings_group' => 'Tienda :business · :kind · :spellings → :preferred',
    'unify_wordings_note' => 'nota',
    'unify_wordings_occasion' => 'ocasión',
    'demo_perfumes_skipped' => 'Producción no carga los perfumes ficticios de la demostración.',
    'demo_bottles_skipped' => 'Producción no carga las botellas ficticias de la demostración.',
    'remove_demo_perfumes_description' => 'Quita de cada tienda los perfumes ficticios de la demostración.',
    'remove_demo_perfumes_dry_run' => 'Revisa los cambios previstos. Esta ejecución no guarda cambios.',
    'remove_demo_perfumes_none' => 'No hay perfumes de prueba en ninguna tienda.',
    'remove_demo_perfumes_deleted' => 'Tienda :business · :perfume → se borra',
    'remove_demo_perfumes_deactivated' => 'Tienda :business · :perfume → se desactiva, porque un pedido, una cita, una orden de compra o un movimiento de decants lo usa',
    'remove_demo_perfumes_summary' => 'Perfumes de prueba: :deleted borrados y :deactivated desactivados.',
    'remove_demo_perfumes_planned' => 'Perfumes de prueba: :deleted por borrar y :deactivated por desactivar.',

];
