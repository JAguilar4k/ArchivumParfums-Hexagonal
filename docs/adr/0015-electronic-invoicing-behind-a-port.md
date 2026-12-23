# ADR 0015: La factura electrónica queda detrás de un puerto sin adaptador real

Estado: propuesta. Llega con #190.

## Contexto

El dueño quiere que cada pedido entregado emita su comprobante electrónico (extra 8). La sección 12 de la especificación lo deja fuera hasta que exista la nueva versión de Hacienda, que el equipo esperaba para noviembre de 2026.

El 23/12/2026 se buscó esa versión. No apareció una posterior a la 4.4. Apareció una actualización de los anexos de la 4.4, comunicada en abril de 2026, que varias fuentes dan por obligatoria desde el 1 de noviembre de 2026 ([KPMG](https://kpmg.com/cr/es/insights/2026/05/newsflash-may-8.html), [PwC](https://www.pwc.com/ia/es/publicaciones/Noticias-Tax-Legal/Tax-and-legal-2026/Actualizacion-de-los-Anexos-y-Estructuras-version-4-4.pdf)). Son fuentes secundarias, y KPMG también dice que la fecha está por oficializarse. El equipo debe confirmarlo en el portal de Hacienda antes de empezar #191.

Además falta decidir qué comprobante corresponde, qué datos del receptor se piden y si la compra de un paquete también lo emite.

## Decisión

- El puerto `InvoiceIssuer`, en `Src\Sales\Invoicing\Domain\Contracts`, tiene una sola operación: `issue(InvoiceRequest)`.
- `InvoiceRequest` lleva lo que el sistema ya tiene: pedido, tienda, líneas, montos en colones enteros y fecha de entrega. No lleva datos del cliente ni campos de Hacienda.
- `ARCHIVUM_INVOICING_DRIVER` elige el adaptador. El único es `null`: no emite nada, deja una línea en el log y nunca falla. Un nombre desconocido da error al resolver el puerto, para que un valor mal escrito no pase por facturación activa.
- Nadie llama al puerto todavía. El trabajo en cola que lo llama al entregar un pedido es parte de #191, junto con la tabla del comprobante.

## Alternativas descartadas

- **Esperar a #191 para definir el puerto.** El diseño quedaría atado a los campos de la primera versión que se implemente.
- **Implementar ahora la 4.4.** Contradice la especificación, y faltan las decisiones y las credenciales de prueba.
- **Contratar a un proveedor de facturación.** Tiene costo mensual y recibiría los datos de los clientes. Si se elige después, entra como otro adaptador.
- **Crear ya la tabla del comprobante.** Sus campos dependen de Hacienda.

## Consecuencias

- El sistema no emite comprobantes. La tienda los sigue haciendo por su cuenta.
- El adaptador de Hacienda llega sin cambiar los casos de uso de los pedidos. Una prueba de arquitectura lo vigila.
- `InvoiceRequest` va a crecer en #191. Si pide datos del cliente, hay que actualizar `docs/privacy.md`.
