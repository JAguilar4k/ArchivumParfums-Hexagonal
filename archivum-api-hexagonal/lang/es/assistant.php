<?php

declare(strict_types=1);

return [

    'appointments' => [
        'title' => 'Citas del día',
        'description' => 'Muestra las citas de la tienda en un día: hora, servicio, persona que atiende, estado y perfumes a llevar. No incluye datos de los clientes.',
        'date' => 'Día de la agenda, AAAA-MM-DD. Sin este dato, hoy.',
    ],
    'availability' => [
        'title' => 'Consultar disponibilidad',
        'description' => 'Muestra las franjas libres para reservar un servicio en un día y quién puede atender cada una.',
        'service' => 'Nombre o identificador del servicio.',
        'service_unknown' => 'Ese servicio no se puede reservar en esta tienda. Servicios disponibles: :services.',
        'date' => 'Día de la cita, AAAA-MM-DD.',
        'person' => 'Identificador de la persona que atiende, tal como aparece en las franjas. Sin este dato, cualquiera.',
    ],
    'perfumes' => [
        'title' => 'Buscar perfumes',
        'description' => 'Busca en el catálogo a la venta de la tienda. Devuelve cada perfume con sus presentaciones y precios de venta, en colones.',
        'text' => 'Parte de la marca o del nombre.',
        'family' => 'Familia olfativa.',
        'note' => 'Nota aromática.',
        'occasion' => 'Ocasión de uso.',
        'colones' => 'En colones, sin decimales.',
        'with_decants' => 'Solo los que se venden también en decants.',
    ],
    'token_days_invalid' => 'ARCHIVUM_MCP_TOKEN_DAYS debe ser mayor que cero.',
    'token_description' => 'Emite el token con que el asistente de IA de una tienda lee sus datos, o revoca todos con --revoke.',
    'token_issued' => 'Token de :name, válido hasta el :date. Cópielo ahora: no se vuelve a mostrar.',
    'tokens_revoked' => 'Tokens de :name revocados: :count.',

];
