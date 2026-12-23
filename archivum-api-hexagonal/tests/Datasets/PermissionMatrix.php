<?php

declare(strict_types=1);

use Tests\Support\Catalog\FakeImages;

/*
|--------------------------------------------------------------------------
| Permission matrix
|--------------------------------------------------------------------------
|
| Each row of section 9 of the specification with the endpoints that serve
| it: method, URI as the router names it, body, and the status each role of
| the "roles" dataset gets on a resource of ArchivumParfums (#105). The
| parameters of the URI are the ones of MatrixResources. An allowed role
| gets 2xx, or the 409 or 422 of a business rule after passing the checks
| of permission. A new endpoint of /panel, /plataforma or /cuenta joins its
| row, or PermissionMatrixTest fails.
|
*/

/**
 * Statuses of an endpoint only the owner reaches.
 *
 * @return array<string, int>
 */
function ownerOnly(int $ownerStatus): array
{
    return ['dueno' => $ownerStatus, 'colaborador' => 403, 'cliente' => 403, 'administrador' => 403, 'visitante' => 401];
}

/**
 * Statuses of an endpoint the owner and the staff reach, each one over its own rows.
 *
 * @return array<string, int>
 */
function ownerAndStaff(int $status): array
{
    return ['dueno' => $status, 'colaborador' => $status, 'cliente' => 403, 'administrador' => 403, 'visitante' => 401];
}

/**
 * Statuses of an endpoint only a customer reaches, on their own resources.
 *
 * @return array<string, int>
 */
function customerOnly(int $customerStatus): array
{
    return ['dueno' => 403, 'colaborador' => 403, 'cliente' => $customerStatus, 'administrador' => 403, 'visitante' => 401];
}

/**
 * Statuses of an endpoint every signed-in role reaches.
 *
 * @return array<string, int>
 */
function anySignedIn(int $status): array
{
    return ['dueno' => $status, 'colaborador' => $status, 'cliente' => $status, 'administrador' => $status, 'visitante' => 401];
}

/**
 * Statuses of an endpoint only the administrator of the platform reaches (#347).
 *
 * @return array<string, int>
 */
function platformAdminOnly(int $adminStatus): array
{
    return ['dueno' => 403, 'colaborador' => 403, 'cliente' => 403, 'administrador' => $adminStatus, 'visitante' => 401];
}

/**
 * The rows of section 9 that have endpoints today, by row, then by endpoint. A fifth element, when present, builds
 * the body of the attempt from another business, so it passes the validation and reaches the lookup.
 *
 * @return array<string, array<string, array{0: string, 1: string, 2: array<string, mixed>, 3: array<string, int>, 4?: Closure(): array<string, mixed>}>>
 */
function permissionMatrixRows(): array
{
    return [
        'configurar tienda, horarios, servicios y personal' => [
            'ver el perfil' => ['GET', 'api/v1/panel/tienda', [], ownerOnly(200)],
            'editar el perfil' => ['PATCH', 'api/v1/panel/tienda', [], ownerOnly(200)],
            'subir el logo' => ['POST', 'api/v1/panel/tienda/logo', [], ownerOnly(422)],
            'quitar el logo' => ['DELETE', 'api/v1/panel/tienda/logo', [], ownerOnly(204)],
            'ver el horario de la tienda' => ['GET', 'api/v1/panel/horario', [], ownerOnly(200)],
            'reemplazar el horario de la tienda' => ['PUT', 'api/v1/panel/horario', [], ownerOnly(422)],
            'listar el personal' => ['GET', 'api/v1/panel/personal', [], ownerOnly(200)],
            'agregar a una persona' => ['POST', 'api/v1/panel/personal', [], ownerOnly(422)],
            'ver a una persona' => ['GET', 'api/v1/panel/personal/{persona}', [], ownerOnly(200)],
            'editar a una persona' => ['PATCH', 'api/v1/panel/personal/{persona}', [], ownerOnly(200)],
            'ver el horario de una persona' => ['GET', 'api/v1/panel/personal/{persona}/horario', [], ownerOnly(200)],
            'cambiar el horario de una persona' => ['PUT', 'api/v1/panel/personal/{persona}/horario', [], ownerOnly(422), fn (): array => ['tramos' => []]],
            'listar los servicios' => ['GET', 'api/v1/panel/servicios', [], ownerOnly(200)],
            'crear un servicio' => ['POST', 'api/v1/panel/servicios', [], ownerOnly(422)],
            'ver un servicio' => ['GET', 'api/v1/panel/servicios/{servicio}', [], ownerOnly(200)],
            'editar un servicio' => ['PATCH', 'api/v1/panel/servicios/{servicio}', [], ownerOnly(200)],
            'listar los bloqueos' => ['GET', 'api/v1/panel/bloqueos', ['desde' => '2026-11-01', 'hasta' => '2026-12-01'], ownerOnly(200)],
            'crear un bloqueo' => ['POST', 'api/v1/panel/bloqueos', [], ownerOnly(422)],
            'editar un bloqueo' => ['PATCH', 'api/v1/panel/bloqueos/{bloqueo}', [], ownerOnly(200)],
            'quitar un bloqueo' => ['DELETE', 'api/v1/panel/bloqueos/{bloqueo}', [], ownerOnly(204)],
        ],
        'roles propios' => [
            'listar los roles' => ['GET', 'api/v1/panel/roles', [], ownerOnly(200)],
            'crear un rol' => ['POST', 'api/v1/panel/roles', ['nombre' => 'Caja', 'permisos' => ['orders:manage']], ownerOnly(201)],
            'ver un rol' => ['GET', 'api/v1/panel/roles/{rol}', [], ownerOnly(200)],
            'editar un rol' => ['PATCH', 'api/v1/panel/roles/{rol}', ['permisos' => ['reports:view']], ownerOnly(200)],
            'borrar un rol asignado' => ['DELETE', 'api/v1/panel/roles/{rol}', [], ownerOnly(409)],
            'listar los permisos asignables' => ['GET', 'api/v1/panel/permisos', [], ownerOnly(200)],
        ],
        'catálogo, importación, botellas, proveedores y órdenes de compra' => [
            'listar perfumes' => ['GET', 'api/v1/panel/perfumes', [], ownerOnly(200)],
            'crear un perfume' => ['POST', 'api/v1/panel/perfumes', [], ownerOnly(422)],
            'ver un perfume' => ['GET', 'api/v1/panel/perfumes/{perfume}', [], ownerOnly(200)],
            'editar un perfume' => ['PATCH', 'api/v1/panel/perfumes/{perfume}', [], ownerOnly(200)],
            'subir la foto de un perfume' => ['POST', 'api/v1/panel/perfumes/{perfume}/foto', [], ownerOnly(422), fn (): array => ['foto' => FakeImages::png()]],
            'listar presentaciones' => ['GET', 'api/v1/panel/perfumes/{perfume}/presentaciones', [], ownerOnly(200)],
            'crear una presentación' => ['POST', 'api/v1/panel/perfumes/{perfume}/presentaciones', ['ml' => 37], ownerOnly(201)],
            'editar una presentación' => ['PATCH', 'api/v1/panel/perfumes/{perfume}/presentaciones/{presentacion}', [], ownerOnly(200)],
            'listar botellas' => ['GET', 'api/v1/panel/botellas', [], ownerOnly(200)],
            'abrir una botella' => ['POST', 'api/v1/panel/botellas', [], ownerOnly(422)],
            'ver una botella' => ['GET', 'api/v1/panel/botellas/{botella}', [], ownerOnly(200)],
            'editar una botella' => ['PATCH', 'api/v1/panel/botellas/{botella}', [], ownerOnly(200)],
            'ver los movimientos de una botella' => ['GET', 'api/v1/panel/botellas/{botella}/movimientos', [], ownerOnly(200)],
            'ajustar una botella' => ['POST', 'api/v1/panel/botellas/{botella}/ajustes', ['ml' => -1, 'motivo' => 'Prueba de la matriz de permisos'], ownerOnly(201)],
            'listar proveedores' => ['GET', 'api/v1/panel/proveedores', [], ownerOnly(200)],
            'registrar un proveedor' => ['POST', 'api/v1/panel/proveedores', ['nombre' => 'Proveedor de la matriz'], ownerOnly(201)],
            'ver un proveedor' => ['GET', 'api/v1/panel/proveedores/{proveedor}', [], ownerOnly(200)],
            'editar un proveedor' => ['PATCH', 'api/v1/panel/proveedores/{proveedor}', ['activo' => false], ownerOnly(200)],
            'listar importaciones' => ['GET', 'api/v1/panel/importaciones', [], ownerOnly(200)],
            'importar un catálogo' => ['POST', 'api/v1/panel/importaciones', [], ownerOnly(422)],
            'ver una importación' => ['GET', 'api/v1/panel/importaciones/{importacion}', [], ownerOnly(200)],
            'confirmar una importación' => ['POST', 'api/v1/panel/importaciones/{importacion}/confirmacion', [], ownerOnly(200)],
            'listar órdenes de compra' => ['GET', 'api/v1/panel/ordenes-de-compra', [], ownerOnly(200)],
            'armar una orden de compra' => ['POST', 'api/v1/panel/ordenes-de-compra', [], ownerOnly(422)],
            'ver una orden de compra' => ['GET', 'api/v1/panel/ordenes-de-compra/{orden}', [], ownerOnly(200)],
            'editar una orden de compra' => ['PATCH', 'api/v1/panel/ordenes-de-compra/{orden}', ['notas' => 'Pedir factura'], ownerOnly(200)],
            'enviar una orden de compra' => ['POST', 'api/v1/panel/ordenes-de-compra/{orden}/envio', [], ownerOnly(200)],
            'pagar una orden de compra' => ['POST', 'api/v1/panel/ordenes-de-compra/{orden}/pago', ['monto' => 1000], ownerOnly(409)],
            'recibir una orden de compra' => ['POST', 'api/v1/panel/ordenes-de-compra/{orden}/recepcion', ['lineas' => [['id' => '019d0000-0000-7000-8000-000000000000', 'cantidad' => 1]]], ownerOnly(409)],
            'cancelar una orden de compra' => ['POST', 'api/v1/panel/ordenes-de-compra/{orden}/cancelacion', [], ownerOnly(200)],
        ],
        'ver citas' => [
            'listar mis citas' => ['GET', 'api/v1/cuenta/citas', [], customerOnly(200)],
            'autorizar un canal de la agenda' => ['POST', 'api/v1/panel/canales/autorizacion', [], ownerAndStaff(422)],
            'ver mi cita' => ['GET', 'api/v1/cuenta/citas/{cita}', [], customerOnly(200)],
            'ver la agenda del personal' => ['GET', 'api/v1/panel/citas', [], ownerAndStaff(200)],
        ],
        'conectar mi calendario' => [
            'ver mi conexión' => ['GET', 'api/v1/panel/calendario/conexion', [], ownerAndStaff(200)],
            'pedir la autorización de Google' => ['POST', 'api/v1/panel/calendario/conexion', [], ownerAndStaff(503)],
            'conectar con el código de Google' => ['POST', 'api/v1/panel/calendario/conexion/autorizacion', [], ownerAndStaff(422)],
            'desconectar mi calendario' => ['DELETE', 'api/v1/panel/calendario/conexion', [], ownerAndStaff(204)],
        ],
        'reservar, reprogramar o cancelar citas' => [
            'reservar una cita' => ['POST', 'api/v1/tiendas/{tienda}/citas', [], customerOnly(422)],
            'reservar una cita para un cliente' => ['POST', 'api/v1/panel/citas', [], ownerOnly(422)],
            'reprogramar mi cita' => ['PATCH', 'api/v1/cuenta/citas/{cita}', [], customerOnly(422)],
            'reprogramar una cita de la tienda' => ['PATCH', 'api/v1/panel/citas/{cita}', [], ownerOnly(422), fn (): array => ['inicia_en' => '2026-12-01T10:00:00-06:00']],
            'cancelar mi cita' => ['POST', 'api/v1/cuenta/citas/{cita}/cancelacion', [], customerOnly(200)],
            'cancelar una cita de la tienda' => ['POST', 'api/v1/panel/citas/{cita}/cancelacion', [], ownerOnly(200)],
            'ver el resumen de reseñas de un perfume' => ['GET', 'api/v1/panel/perfumes/{perfume}/resumen-resenas', [], ownerOnly(200)],
            'dejar una reseña de mi cita' => ['POST', 'api/v1/cuenta/citas/{cita}/resenas', [], customerOnly(422)],
            'marcar la asistencia de una cita' => ['POST', 'api/v1/panel/citas/{cita}/asistencia', ['asistio' => true], ownerAndStaff(200)],
        ],
        'lista de espera' => [
            'anotarme en la lista' => ['POST', 'api/v1/tiendas/{tienda}/lista-de-espera', [], customerOnly(422)],
            'listar mis entradas' => ['GET', 'api/v1/cuenta/lista-de-espera', [], customerOnly(200)],
            'aceptar una oferta' => ['POST', 'api/v1/cuenta/lista-de-espera/{entrada}/aceptacion', [], customerOnly(409)],
            'salir de la lista' => ['DELETE', 'api/v1/cuenta/lista-de-espera/{entrada}', [], customerOnly(204)],
        ],
        'pedidos' => [
            'listar los pedidos de la tienda' => ['GET', 'api/v1/panel/pedidos', [], ownerOnly(200)],
            'ver un pedido de la tienda' => ['GET', 'api/v1/panel/pedidos/{pedido}', [], ownerOnly(200)],
            'preparar los decants' => ['POST', 'api/v1/panel/pedidos/{pedido}/preparacion', [], ownerOnly(409)],
            'marcar listo' => ['POST', 'api/v1/panel/pedidos/{pedido}/listo', [], ownerOnly(409)],
            'entregar' => ['POST', 'api/v1/panel/pedidos/{pedido}/entrega', [], ownerOnly(409)],
            'marcar una línea no disponible' => ['POST', 'api/v1/panel/pedidos/{pedido}/lineas/{linea}/no-disponible', [], ownerOnly(409)],
            'crear un pedido propio' => ['POST', 'api/v1/tiendas/{tienda}/pedidos', [], customerOnly(422)],
            'listar mis pedidos' => ['GET', 'api/v1/cuenta/pedidos', [], customerOnly(200)],
            'ver mi pedido' => ['GET', 'api/v1/cuenta/pedidos/{pedido}', [], customerOnly(200)],
            'cancelar mi pedido' => ['POST', 'api/v1/cuenta/pedidos/{pedido}/cancelacion', [], customerOnly(200)],
            'dejar una reseña de mi pedido' => ['POST', 'api/v1/cuenta/pedidos/{pedido}/resenas', [], customerOnly(422)],
            'pagar mi pedido' => ['POST', 'api/v1/cuenta/pedidos/{pedido}/pagos', [], customerOnly(409)],
            'ver mi pago' => ['GET', 'api/v1/cuenta/pagos/{pago}', [], customerOnly(200)],
        ],
        'paquetes de decants' => [
            'listar las ofertas de paquetes' => ['GET', 'api/v1/panel/paquetes', [], ownerOnly(200)],
            'definir una oferta de paquetes' => ['POST', 'api/v1/panel/paquetes', [], ownerOnly(422)],
            'editar una oferta de paquetes' => ['PATCH', 'api/v1/panel/paquetes/{paquete}', [], ownerOnly(200)],
            'listar los paquetes vendidos' => ['GET', 'api/v1/panel/paquetes-vendidos', [], ownerOnly(200)],
            // An unknown method stops the customer at the validation, before the purchase saves a pack or asks the gateway.
            'comprar un paquete' => ['POST', 'api/v1/tiendas/{tienda}/paquetes/{paquete}/compra', ['medio' => 'efectivo'], customerOnly(422)],
            'listar mis paquetes' => ['GET', 'api/v1/cuenta/paquetes-comprados', [], customerOnly(200)],
        ],
        'registrar pagos en la entrega y reembolsos' => [
            'registrar un pago en la entrega' => ['POST', 'api/v1/panel/pedidos/{pedido}/pagos-manuales', [], ownerOnly(422), fn (): array => ['metodo' => 'sinpe', 'monto' => 7500, 'referencia' => 'SINPE de otra tienda']],
            'procesar los reembolsos de un pedido' => ['POST', 'api/v1/panel/pedidos/{pedido}/reembolsos', [], ownerOnly(200)],
        ],
        'reportes e ingresos' => [
            'consultar los ingresos' => ['GET', 'api/v1/panel/reportes/ingresos', [], ownerOnly(422)],
            'consultar los perfumes más vendidos' => ['GET', 'api/v1/panel/reportes/mas-vendidos', [], ownerOnly(422)],
        ],
        'administrar las tiendas de la plataforma' => [
            'listar las tiendas' => ['GET', 'api/v1/plataforma/tiendas', [], platformAdminOnly(200)],
            'registrar una tienda con su dueño' => ['POST', 'api/v1/plataforma/tiendas', [], platformAdminOnly(422)],
        ],
        'avisos de la cuenta' => [
            'listar mis avisos' => ['GET', 'api/v1/cuenta/avisos', [], customerOnly(200)],
            'marcar mi aviso como leído' => ['POST', 'api/v1/cuenta/avisos/{aviso}/lectura', [], customerOnly(200)],
            'marcar todos mis avisos como leídos' => ['POST', 'api/v1/cuenta/avisos/lectura', [], customerOnly(204)],
        ],
        'cuenta propia (sección 8)' => [
            'ver la cuenta' => ['GET', 'api/v1/cuenta', [], anySignedIn(200)],
            'exportar mis datos' => ['GET', 'api/v1/cuenta/datos', [], customerOnly(200)],
            'corregir mis datos' => ['PATCH', 'api/v1/cuenta', ['nombre' => 'Nombre corregido'], customerOnly(204)],
            'eliminar la cuenta' => ['DELETE', 'api/v1/cuenta', [], customerOnly(422)],
            'cambiar la contraseña' => ['PUT', 'api/v1/cuenta/contrasena', [], anySignedIn(422)],
        ],
    ];
}

/**
 * The rows of the matrix with method, URI, body and the status of each role.
 *
 * @return array<string, array<string, array{string, string, array<string, mixed>, array<string, int>}>>
 */
function permissionMatrix(): array
{
    return array_map(
        fn (array $endpoints): array => array_map(fn (array $endpoint): array => array_slice($endpoint, 0, 4), $endpoints),
        permissionMatrixRows(),
    );
}

/**
 * Endpoints whose URI names a resource of ArchivumParfums, with the account of another business that tries them:
 * the owner of the second business on the panel and a customer of it on the account. A route of /tiendas/{tienda}
 * is left out: any account may buy in any store, so the attempt from another store there is an offer of another
 * store under the address of this one, which the tests of each endpoint try.
 *
 * @return array<string, array{string, string, array<string, mixed>|Closure(): array<string, mixed>, string}>
 */
function permissionMatrixFromAnotherBusiness(string $row): array
{
    $endpoints = [];

    foreach (permissionMatrixRows()[$row] as $name => $endpoint) {
        [$method, $uri, $payload] = $endpoint;
        $payload = $endpoint[4] ?? $payload;
        $names = preg_match_all('/\{(?!tienda\})\w+\}/', $uri);

        if ($names > 0 && ! str_starts_with($uri, 'api/v1/tiendas/')) {
            $endpoints[$name] = [$method, $uri, $payload, str_starts_with($uri, 'api/v1/panel/') ? 'otra tienda' : 'cliente de otra tienda'];
        }
    }

    return $endpoints;
}

foreach (array_keys(permissionMatrix()) as $row) {
    dataset("matriz: {$row}", permissionMatrix()[$row]);

    if (permissionMatrixFromAnotherBusiness($row) !== []) {
        dataset("matriz desde otra tienda: {$row}", permissionMatrixFromAnotherBusiness($row));
    }
}
