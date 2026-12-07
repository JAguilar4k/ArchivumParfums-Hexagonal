# Guion de demostración final

Issue #20 · Defensa del 7 y 9 de diciembre de 2026 · [Recorrido del código](code-tour.md)

## Orden y minutos

| Minuto | Mostrar |
| --- | --- |
| 0:00–1:30 | 1. Catálogo, horarios y disponibilidad |
| 1:30–3:00 | 2. Reserva y concurrencia |
| 3:00–4:30 | 3–4. Dos tiendas y tres roles |
| 4:30–7:00 | 5. Depósito con ONVO y pago total con PayPal |
| 7:00–9:00 | 6. Bono prepagado |
| 9:00–10:00 | 7–9. Estado de lista de espera, expiraciones y agenda en vivo |
| 10:00–11:00 | 10. Recomendaciones |
| 11:00–12:00 | 11. Operación |

Abrir [la web pública](https://148-113-145-227.sslip.io). Las rutas de pantalla parten de esa dirección. Las peticiones marcadas **API** parten de `/api/v1`.

Las pantallas se contrastaron con los archivos de la copia web local. Queda por comprobar su coincidencia con `origin/main` de Web y con el sitio público.

**Antes de empezar**

- Dejar sesiones separadas en `/iniciar-sesion` y preparar las pestañas del panel, de reserva y de pago.
- Elegir una franja futura libre. El horario inicial es martes y jueves de 17:00 a 20:00 y sábado de 9:00 a 13:00, hora de Costa Rica.
- Confirmar el modo sandbox en ambas tiendas. Dejar abierto un pedido de botella para ONVO y preparar un pedido de decant en PayPal como respaldo.
- Crear el pedido sin pagar del paso 8 con suficiente antelación (30 min con el ajuste inicial) y anotar los ml reservados de su botella.
- Para el paso 6, dejar preparadas las peticiones, el ID de una botella con 5 ml disponibles dentro del tope del bono y un bono activo como respaldo.

| Cuenta | Correo de demostración |
| --- | --- |
| Dueña de ArchivumParfums | `duena@archivumparfums.test` |
| Colaborador de ArchivumParfums | `asesor@archivumparfums.test` |
| Mariana y Carlos (clientes) | `mariana@clientes.test`, `carlos@clientes.test` |
| Dueño de Esencias del Norte | `dueno@esenciasdelnorte.test` |
| Lucía (cliente) | `lucia@clientes.test` |

## 1. Catálogo, horarios y disponibilidad

**Cuenta:** visitante y dueña de ArchivumParfums.

1. Abrir `/tiendas/archivumparfums` y entrar a un perfume.
2. Pulsar **Reservar una cita para olerlo en la tienda**, elegir **Prueba de olores** y pulsar **Ver los horarios libres** para una fecha futura.
3. Abrir `/panel/servicios` y mostrar el horario de la tienda. Abrir `/panel/personal` y entrar al horario de la persona que atiende.

**Debe verse:** ficha del perfume, servicio de 45 min a ₡0 con margen inicial de 15 min y franjas libres que encajan en ambos horarios.

**Issues:** #48, #53–#57, #61, #75 · **Resultado:** ____

## 2. Reserva y concurrencia

**Cuenta:** Mariana y Carlos.

1. Abrir `/tiendas/archivumparfums/citas/nueva` en ambas sesiones y elegir el mismo servicio, fecha, hora y persona.
2. Pulsar **Reservar la cita** en ambas sesiones casi al mismo tiempo.
3. Abrir `/cuenta/citas` en ambas sesiones y dejar abierto el detalle de la cita creada.

**Debe verse:** una sola cita nueva. La otra sesión recibe el aviso de conflicto y vuelve a consultar los horarios libres.

**Issues:** #59, #62–#64, #129 · **Resultado:** ____

## 3. Multi-inquilino

**Cuenta:** dueña de ArchivumParfums y dueño de Esencias del Norte.

1. Comparar `/tiendas/archivumparfums/vitrina` y `/tiendas/esencias-del-norte/vitrina`.
2. Abrir `/panel/perfumes` con ambos dueños y copiar la ruta de edición de un perfume de Esencias del Norte.
3. Abrir esa ruta en la sesión de la dueña de ArchivumParfums.

**Debe verse:** dos catálogos distintos y un error de recurso no encontrado al abrir el perfume ajeno.

**Issues:** #30, #31 · **Resultado:** ____

## 4. Tres roles

**Cuenta:** dueña, colaborador, Mariana y Carlos.

1. Abrir `/panel/personal` con la dueña y luego con el colaborador.
2. Abrir `/cuenta/citas` con la cuenta que reservó y copiar la ruta del detalle de la cita.
3. Abrir ese detalle desde la otra cuenta cliente.

**Debe verse:** listado de personal para la dueña, **Sin permiso** para el colaborador y acceso al detalle solo para el cliente titular.

**Issues:** #28, #32, #34, #106 · **Resultado:** ____

## 5. Cobro con ONVO y PayPal

**Cuenta:** Mariana en ArchivumParfums, Lucía en Esencias del Norte y los dueños para comprobar la pasarela en `/panel/tienda`.

1. Con Mariana, abrir el pedido de botella preparado en `/cuenta/pedidos`, pulsar **Pagar** y completar el sandbox de ONVO.
2. Con Lucía, abrir un perfume con decants en Esencias del Norte, pulsar **Agregar al carrito** y luego **Crear pedido** en el carrito.
3. Pulsar **Pagar**, mostrar el importe en dólares, pulsar **Continuar al pago** y completar el sandbox de PayPal.
4. Volver a ambos detalles y comprobar el estado. Usar el pedido PayPal preparado si el checkout se demora.
5. Con el dueño de Esencias del Norte, abrir en `/panel/pedidos` el pedido de Lucía y pulsar **Preparar los decants** y luego **Entregar el pedido**.
6. Si queda tiempo, mostrar SINPE Móvil en ONVO. **API** (la pantalla no permite elegir el medio): iniciar otro cobro con `POST /cuenta/pedidos/{pedido}/pagos` y `{"medio":"sinpe_movil"}`, y abrir `data.url_pago` en sandbox.

**Debe verse:** depósito inicial del 50 % en CRC y saldo para la botella. Para el decant, cobro total en USD y saldo cero. Ver **Confirmado** tras el webhook verificado. Si la confirmación llega por conciliación, anotarlo en el resultado.

**Issues:** #33, #80, #85, #87, #88–#90, #92, #94–#96, #130 · **Resultado:** ____

## 6. Bono prepagado

**Cuenta:** Mariana y dueña de ArchivumParfums.

1. Abrir `/panel/paquetes` con la dueña y mostrar la oferta **Descubrimiento**.
2. **API** (sin pantalla de compra): tomar el ID de `GET /tiendas/archivumparfums/paquetes` y enviar `POST /tiendas/archivumparfums/paquetes/{paquete}/compra` con `{"medio":"tarjeta"}`.
3. Abrir `data.pago.url_pago` y pagar en sandbox. **API** (sin pantalla de bonos del cliente): tomar el ID activo de `GET /cuenta/paquetes-comprados` o usar el bono preparado.
4. **API** (sin canje en el carrito): enviar `POST /tiendas/archivumparfums/pedidos` con una línea de `botella_id`, `ml: 5` y `paquete_id` del bono comprado.
5. Abrir el pedido en `/cuenta/pedidos` y comprobar el saldo de decants en `/panel/paquetes-vendidos`.

**Debe verse:** bono activo tras el cobro, saldo de 5 a 4 tras el canje y pedido **Confirmado** con ₡0 por cobrar.

**Issues:** #144–#148 · **Resultado:** ____

## 7. Lista de espera

**Cuenta:** Mariana y Carlos.

1. Mostrar una fecha sin franjas en el formulario de reserva y señalar el pendiente.

**Debe verse:** disponibilidad vacía. Al integrarse la lista, una cancelación ofrecerá el espacio al siguiente cliente y lo apartará hasta 2 h.

**Issues:** #149, #151–#155, #160 · **Resultado:** ____

## 8. Recordatorios y expiraciones en cola

**Cuenta:** Carlos y dueña de ArchivumParfums.

1. Abrir en `/cuenta/pedidos` el pedido de decant dejado sin pagar antes de la demo.
2. Abrir su botella desde `/panel/botellas` y comparar los ml disponibles con los anotados antes del vencimiento.
3. Si hay un bono de prueba vencido, abrir **Vencidos** en `/panel/paquetes-vendidos`.

**Debe verse:** pedido **Vencido sin pago**, los ml liberados y, si se preparó, bono **Vencido**. Los recordatorios quedan pendientes.

**Issues:** #156, #158–#164, #166, #196 · **Resultado:** ____

## 9. Agenda en vivo

**Cuenta:** dueño o colaborador y un cliente de la misma tienda.

1. Señalar el pendiente. Al integrarse, dejar la agenda abierta y mover una cita desde la cuenta cliente.

**Debe verse:** al integrarse, la agenda autorizada se actualizará sin recargar la página.

**Issues:** #137, #138, #167–#169 · **Resultado:** ____

## 10. Recomendaciones con datos estructurados

**Cuenta:** visitante.

1. Abrir `/tiendas/archivumparfums/recomendaciones` y escribir «Busco un perfume de día para clima cálido, con neroli, hasta ₡150.000».
2. Pulsar **Recomendar** y abrir una de las fichas sugeridas.

**Debe verse:** preferencias interpretadas y hasta cinco perfumes de esa tienda con su razón. La pantalla indica si se usó IA o el respaldo por reglas.

**Issues:** #118–#121, #128 · **Resultado:** ____

## 11. Operación

**Cuenta:** visitante e integrante del equipo con acceso a CI.

1. Abrir `/` y luego `/up` en la dirección pública.
2. Mostrar la ejecución de CI de la revisión presentada y el pedido vencido del paso 8 como evidencia del worker.

**Debe verse:** web cargada, respuesta HTTP 200 en `/up` y estado de los checks **Quality** y **Web**.

**Issues:** #21–#23, #179, #180 · **Resultado:** ____

## Pendiente

Pendientes del backend según la copia local de `origin/main` (`65782a6e`).

- Lista de espera, oferta por cancelación y vencimiento del apartado (#149, #151–#155, #160).
- Agenda del personal, registro de asistencia y actualizaciones en vivo (#137, #138, #167–#169).
- Recordatorios de cita y avisos de pedido listo y pago confirmado. Hay confirmaciones de creación por WhatsApp sujetas a configuración (#161–#164, #166, #196).
- Panel Pulse protegido y chequeos de dependencias en la ruta de salud (#179, #180).
- Módulo propio de proveedores: importar el catálogo, emitir órdenes de compra y registrar la recepción (#170–#178, #195).
