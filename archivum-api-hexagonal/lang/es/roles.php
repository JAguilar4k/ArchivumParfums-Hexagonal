<?php

declare(strict_types=1);

return [
    'not_found' => 'No se encontró el rol en tu tienda.',
    'name_taken' => 'Ya existe un rol con ese nombre en tu tienda.',
    'assigned' => 'Cambia el rol de las personas asignadas antes de borrarlo.',
    'invalid_name' => 'Escribe un nombre de hasta 100 caracteres.',
    'invalid_ability' => 'Elige un permiso que puedas asignar al rol.',
    'default_missing' => 'Tu tienda ya no tiene un rol llamado Colaborador. Elige un rol de tu tienda.',
    'invalid_selection' => 'Elige Dueño o un rol de tu tienda.',
    'owner' => 'Dueño',
    'customer' => 'Cliente',
    'platform_admin' => 'Administrador de plataforma',
    'abilities' => [
        'business:configure' => 'Configura la tienda, sus horarios y servicios.',
        'catalog:manage' => 'Administra el catálogo, las botellas y las compras a proveedores.',
        'appointments:view-all' => 'Consulta todas las citas de la tienda.',
        'appointments:view-own' => 'Consulta sus propias citas.',
        'appointments:attendance' => 'Marca la asistencia de las citas a las que tiene acceso.',
        'appointments:book-for-customer' => 'Reserva, reprograma y cancela citas en nombre de clientes.',
        'orders:manage' => 'Administra los pedidos de la tienda.',
        'payments:record' => 'Procesa los reembolsos. El pago en la entrega solo lo registra un dueño.',
        'packs:manage' => 'Administra las ofertas y los paquetes de decants.',
        'reports:view' => 'Consulta los reportes y los ingresos de la tienda.',
    ],
];
