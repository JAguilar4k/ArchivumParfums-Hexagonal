# Recorrido del código para la defensa individual

Issue #20 · 7 y 9 de diciembre de 2026 · [Guion de demostración](demo-final.md)

## Cómo viaja una petición

Seguir `POST /api/v1/panel/perfumes`. [El arranque de Laravel][bootstrap] pone el prefijo `/api/v1`, [el archivo central de rutas][api] carga [las rutas de Perfumes][perfumes-routes] y la ruta elige `PerfumeController::store`. Sanctum autentica el token y el middleware exige `catalog:manage`. Con `business:staff`, [ScopeRequestToBusiness][scope] selecciona [StaffBusinessContext][staff-context], que toma la tienda de la membresía de la cuenta. [BusinessTransaction][transaction] fija `app.business_id` para la transacción de PostgreSQL.

[StorePerfume][store-perfume] es el **Form Request**. Valida la entrada y la convierte en un comando con los datos necesarios. [PerfumeController][perfume-controller] se lo pasa a [CreatePerfume][create-perfume]. Este caso de uso construye el agregado [Perfume][perfume] y sus valores de dominio, y guarda por medio del puerto [PerfumeRepository][perfume-port]. [PerfumesServiceProvider][perfumes-provider] conecta el puerto con [EloquentPerfumeRepository][perfume-repo]. Ese adaptador usa el identificador de la tienda del contexto al consultar y escribir. Además, [la política RLS del catálogo][catalog-rls] hace que PostgreSQL compruebe `business_id` al leer y escribir.

[PanelPerfume][perfume-resource] es el **Resource** que selecciona los campos del JSON. El controlador devuelve `201` con `Location`. Si falla la validación, [ProblemDetailsRenderer][problem] devuelve `422` con `errores` por campo e `instance` con el identificador de la petición. Las pruebas de [creación][create-perfume-test] muestran la respuesta y comprueban que mandar otra tienda en el cuerpo no cambia la tienda de la sesión.

## Accounts

| Entrada después de `/api/v1` | Caso de uso | Regla o comportamiento | Prueba |
| --- | --- | --- | --- |
| [`POST /sesiones`][session-routes] | [StartSession][start-session] | Capacidades del token por rol. R54 se aplica al entrar al panel con esa sesión. | [StartSessionTest][start-session-test], [RoleGroupsTest][role-groups] |
| [`POST /cuentas`][account-routes] | [RegisterCustomerWithConsent][register] | Registro de cliente con consentimiento. El alta de cuenta tiene su propio caso de uso. | [RegisterCustomerTest][register-test] |

## Businesses

| Entrada después de `/api/v1` | Caso de uso | Regla o comportamiento | Prueba |
| --- | --- | --- | --- |
| [`PATCH /panel/tienda`][profile-routes] | [UpdateBusinessProfile][update-profile] | R18 y R54. Editar el lugar de cita y los ajustes de la tienda de la sesión. | [BusinessProfileTest][profile-test] |
| [`GET /tiendas/{tienda}`][public-business-routes] | [GetPublicBusiness][get-public-business] | R18 y R54. Leer la ficha pública por slug con los campos permitidos. | [PublicBusinessProfileTest][public-business-test] |

## Catalog

| Entrada después de `/api/v1` | Caso de uso | Regla o comportamiento | Prueba |
| --- | --- | --- | --- |
| [`POST /panel/perfumes`][perfumes-routes] | [CreatePerfume][create-perfume] | R5 y R54. Marca, nombre, notas y etiquetas de la tienda propia. | [CreatePerfumeTest][create-perfume-test] |
| [`GET /tiendas/{tienda}/perfumes` y `GET /tiendas/{tienda}/perfumes/{perfume}`][showcase-routes] | [GetShowcase][get-showcase], [GetShowcasePerfume][showcase-detail] | R3–R5, R10 y R54 en la vitrina. Filtros y decants que se pueden ofrecer. | [ShowcaseTest][showcase-test], [ShowcaseDecantsTest][showcase-decants-test] |

## Scheduling

| Entrada después de `/api/v1` | Caso de uso | Regla o comportamiento | Prueba |
| --- | --- | --- | --- |
| [`POST /panel/servicios`][service-routes] | [CreateService][create-service] | R11 y R54. Duración, precio, margen y máximo de perfumes por servicio. | [ServicesTest][services-test] |
| [`GET /tiendas/{tienda}/disponibilidad`][availability-routes] | [GetAvailability][availability] | R13. Cruza los horarios y resta citas activas y bloqueos. | [AvailabilityTest][availability-test] |
| [`POST /tiendas/{tienda}/citas`][appointment-routes] | [BookAppointment][book] | R12–R15 y R18. Valida perfumes y horario, asigna persona si hace falta y devuelve el lugar. | [BookingAppointmentTest][booking-test], [BookingConcurrencyTest][booking-race] |
| [`PATCH /cuenta/citas/{cita}` y `POST /cuenta/citas/{cita}/cancelacion`][appointment-routes] | [RescheduleAppointment][reschedule], [CancelAppointment][cancel] | R16 en la reprogramación, el plazo del cliente y la liberación del horario, con alcance de cuenta según R54. | [RescheduleAppointmentTest][reschedule-test], [CancelAppointmentTest][cancel-test] |

## Decants

| Entrada después de `/api/v1` | Caso de uso | Regla o comportamiento | Prueba |
| --- | --- | --- | --- |
| [`POST /panel/botellas` y `POST /panel/botellas/{botella}/ajustes`][bottle-routes] | [OpenDecantBottle][open-bottle], [AdjustDecantBottle][adjust-bottle] | R7–R10. Capacidad tomada de la presentación, historial y límites de inventario. | [BottleEndpointsTest][bottle-test], [ConcurrentMlReservationTest][ml-race] |
| [`POST /tiendas/{tienda}/paquetes/{paquete}/compra`][pack-routes] y el [pedido que canjea][order-routes] | [PurchaseDecantPack][buy-pack], [RedeemPackDecant][redeem-pack] | R32–R35. Comprar el bono, activarlo al confirmar el pago y canjear solo con saldo y vigencia. | [PackPurchaseTest][pack-test], [PackPaymentTest][pack-payment-test], [ConcurrentPackRedemptionTest][pack-race] |

## Sales

| Entrada después de `/api/v1` | Caso de uso | Regla o comportamiento | Prueba |
| --- | --- | --- | --- |
| [`POST /tiendas/{tienda}/pedidos`][order-routes] | [PlaceOrder][place-order] | R23–R25 y R34. Calcula y congela importes, reserva ml y descuenta el saldo del bono si se usa. | [OrderEndpointsTest][order-test], [OrderPackRedemptionTest][order-pack-test] |
| [`POST /panel/pedidos/{pedido}/preparacion` y `POST /panel/pedidos/{pedido}/entrega`][order-routes] | [PrepareOrderDecants][prepare], [DeliverOrder][deliver] | R26 y R28–R29. Consume los ml al preparar, y exige saldo cero para entregar. | [OrderEndpointsTest][order-test] |

## Payments

| Entrada después de `/api/v1` | Caso de uso | Regla o comportamiento | Prueba |
| --- | --- | --- | --- |
| [`POST /cuenta/pedidos/{pedido}/pagos` y `GET /cuenta/pagos/{pago}`][payment-routes] | [StartPayment][start-payment], [ObservePayment][observe] | R24 y R36–R38. El servidor decide cuánto se cobra. La consulta de la cuenta lee el estado guardado. | [PaymentEndpointsTest][payment-test] |
| [`POST /webhooks/onvo` y `POST /webhooks/paypal`][payment-routes] | [ReceivePaymentEvent][receive], [ProcessPaymentEvent][process] | R26, R33, R38 y R46. Verifica el origen, registra una vez y procesa en cola. | [PaymentWebhookTest][webhook-test], [PackPaymentTest][pack-payment-test] |
| [`POST /panel/pedidos/{pedido}/pagos-manuales`][payment-routes] | [RecordManualPayment][manual] | R29. Un dueño registra el saldo recibido en la entrega, con referencia. | [ManualPaymentEndpointTest][manual-test] |

## Recommendations

| Entrada después de `/api/v1` | Caso de uso | Regla o comportamiento | Prueba |
| --- | --- | --- | --- |
| [`POST /tiendas/{tienda}/recomendaciones`][recommendation-routes] | [RecommendPerfumes][recommend] | R48–R51. Usa la vitrina de la tienda, valida las sugerencias y recurre a las reglas si la IA falla. Enmascara datos de contacto del texto. | [RecommendationEndpointTest][recommend-test], [RecommendationPrivacyTest][recommend-privacy-test] |

## Notifications

| Entrada | Caso de uso o trabajo | Regla o comportamiento | Prueba |
| --- | --- | --- | --- |
| [Crear pedido][place-order] o [reservar cita][book] llama al puerto [CustomerNotifier][notifier]. | [QueuedCustomerNotifier][queued-notifier] encola [SendCustomerNoticeJob][notice-job] al confirmar la transacción, si está configurado. | R46 en el envío de confirmaciones por WhatsApp. El trabajo registra el intento antes de enviar para evitar un mensaje duplicado. Los recordatorios de R45 están pendientes. | [SendCustomerNoticeJobTest][notice-test] |

## Shared

| Entrada | Pieza que la atiende | Regla o comportamiento | Prueba |
| --- | --- | --- | --- |
| Grupos de rutas con [middleware `business`][bootstrap]. | [ScopeRequestToBusiness][scope] y [BusinessTransaction][transaction] | R54–R56. Selección de tienda, filtro de la aplicación, RLS y llaves del esquema. | [BusinessOfTheSessionTest][session-business-test], [RowLevelSecurityTest][rls-test], [BusinessKeysTest][keys-test] |
| Excepciones de la API. | [ProblemDetailsRenderer][problem] | RFC 9457. Un identificador ajeno en la ruta se responde como uno inexistente (R56). | [ProblemDetailsTest][problem-test] |

## Los cinco caminos críticos

Los comandos son para ensayar desde `archivum-api-hexagonal/`, con PostgreSQL 18 de pruebas. Los tres primeros casos hacen competir operaciones en paralelo y comprueban el estado que queda guardado.

| Camino | Qué pasa y qué lo garantiza | Prueba y comando |
| --- | --- | --- |
| **Doble reserva (R14)** | Para la misma tienda, persona y franja se guarda una sola cita. [La restricción `appointments_member_slot_exclusion`][appointment-sql] usa GiST sobre `tstzrange(starts_at, blocked_until)` para las citas activas. Incluye el margen y permite que una franja empiece justo donde termina la anterior. [El repositorio][appointment-repo] traduce la violación de exclusión `23P01` a conflicto, que la API devuelve como `409`. | [BookingConcurrencyTest][booking-race] comprueba `201` y `409`, sin cita a medias. `php vendor/bin/pest tests/Feature/Scheduling/BookingConcurrencyTest.php` |
| **Últimos ml (R9)** | Dos procesos intentan reservar los mismos 5 ml. [PostgresMlReservation][ml-update] aumenta `reserved_ml` solo si la botella está abierta y `remaining_ml - reserved_ml >=` lo pedido. Los [`CHECK` de la botella][bottle-sql] acotan restantes y reservados. El movimiento de inventario acompaña al cambio que sí se hizo. | [ConcurrentMlReservationTest][ml-race] comprueba una reserva de 5 ml y un solo movimiento. `php vendor/bin/pest tests/Feature/Decants/Bottles/ConcurrentMlReservationTest.php` |
| **Canje simultáneo (R34)** | Dos pedidos intentan usar el último decant de un bono. [PostgresDecantPackBalance][pack-update] descuenta solo si el paquete está activo, vigente y con saldo positivo. El [`CHECK decant_packs_remaining_decants_check`][pack-sql] acota el saldo. [PlaceOrder][place-order] guarda el canje y reserva los ml en la misma transacción, y se consumen al preparar. | [ConcurrentPackRedemptionTest][pack-race] comprueba `201` y `409`, saldo cero y que el pedido rechazado no deja cambios parciales. `php vendor/bin/pest tests/Feature/Decants/Packs/ConcurrentPackRedemptionTest.php` |
| **Webhook repetido (R38)** | Dos avisos con la misma pasarela e ID producen un solo cambio. [La llave única `(gateway, event_id)`][webhook-sql] deduplica el ingreso. [DatabaseWebhookEventLog][event-log] bloquea la fila al procesar y excluye los eventos ya procesados. | [PaymentWebhookTest][webhook-test], caso de evento enviado dos veces. `php vendor/bin/pest --filter 'applies an event sent twice only once'` |
| **Webhook con firma inválida (R38)** | Responde `401` y el pago queda igual. [ReceivePaymentEvent][receive-verify] pide verificar la firma antes de registrar el evento. [OnvoGateway][onvo-verify] valida HMAC-SHA256 sobre el cuerpo original y la marca de tiempo. [PayPalGateway][paypal-verify] solicita la verificación a PayPal. | [PaymentWebhookTest][webhook-test], casos de origen ONVO y firma PayPal. `php vendor/bin/pest --filter 'rejects an ONVO notice whose origin is not verified'` y `php vendor/bin/pest --filter 'rejects a PayPal notice whose signature PayPal does not verify'` |

## Preguntas probables

**¿Por qué hexagonal?** Los casos de uso dependen de puertos, así que se puede sustituir Eloquent o una pasarela sin llevar sus detalles al dominio. Por ejemplo, el proveedor del módulo conecta `PerfumeRepository` con Eloquent y la prueba de arquitectura comprueba la dirección de las dependencias. [PerfumesServiceProvider][perfumes-provider] · [LayerDependencyTest][layer-test]

**¿Qué es RLS y por qué hay dos roles?** RLS son políticas de PostgreSQL que restringen qué filas puede leer y escribir una conexión. `archivum_owner` administra el esquema y `archivum_app` atiende peticiones como rol sin propiedad de las tablas ni `BYPASSRLS`. [roles.sql][roles-sql] · [Política del catálogo][catalog-rls]

**¿Por qué el pago solo cambia por webhook?** Para confirmar un cobro en línea hace falta evidencia de la pasarela. La ruta de consulta de la cuenta solo lee y el servidor puede confirmar por un aviso verificado o por conciliación si el aviso se pierde. Para el saldo pagado en la entrega, el dueño tiene el registro manual de R29. [ObservePayment][observe] · [ApplyPaymentEvent][apply] · [ReconcilePayment][reconcile] · [RecordManualPayment][manual]

**¿Qué es idempotencia aquí?** Repetir el mismo aviso debe producir el mismo efecto que recibirlo una sola vez. La llave única lo registra una vez y el bloqueo de su fila impide que dos trabajos apliquen el mismo evento procesado. [Migración de eventos][webhook-sql] · [DatabaseWebhookEventLog][event-log]

**¿Cómo se controla la concurrencia?** El resultado lo decide PostgreSQL cuando las operaciones compiten. Usa una exclusión para rangos de citas y actualizaciones condicionales para ml y bonos, respaldadas por restricciones de integridad. [Exclusión de citas][appointment-sql] · [Reserva de ml][ml-update] · [Saldo de bonos][pack-update]

**¿Para qué sirven las colas?** Permiten responder después de guardar el webhook, mientras un worker procesa el evento. Los trabajos diferidos también se encolan para ejecutar el vencimiento de un pedido o paquete a la hora prevista. [PaymentWebhookController][webhook-controller] · [QueuedOrderDeadlines][order-deadlines] · [QueuedPackDeadlines][pack-deadlines]

**¿Cómo se valida la salida de la IA?** El agente pide un esquema y el adaptador convierte y comprueba la respuesta. Después el validador comprueba los IDs contra la selección del catálogo activo de esa tienda, elimina sugerencias inválidas y filtra por presupuesto. Si no queda ninguna sugerencia válida o falla la IA, se usa el recomendador por reglas. [RecommendationAgent][agent] · [LaravelAiRecommender][ai-adapter] · [SuggestionValidator][validator] · [RecommendPerfumes][recommend]

**¿Por qué Sanctum?** La SPA usa tokens Bearer y Sanctum permite emitirlos con capacidades y vencimiento, y revocarlos. Las rutas protegidas usan `auth:sanctum` y las capacidades se comprueban donde corresponde. [SanctumTokenIssuer][token-issuer] · [Rutas de sesión][session-routes] · [RoleGroupsTest][role-groups]

**¿Cómo se evita que un rol vea lo ajeno?** La capacidad del token controla el acceso a la acción y la autorización del recurso comprueba su dueño o pertenencia. El contexto de tienda limita las consultas y PostgreSQL aplica RLS. Un cliente que pide el recurso de otro recibe `404`. [Rutas de pedidos][order-routes] · [AuthorizeOrder][authorize-order] · [CustomerIsolationTest][customer-isolation]

**¿Qué pasa si se cae la pasarela?** Si se pierde la respuesta al crear el cobro, queda registrado un intento pendiente que se reutiliza al reintentar para evitar un segundo cargo. La conciliación consulta al proveedor y, si PayPal no puede verificar un aviso al recibirlo, el endpoint devuelve `503` para que reintente. [StartPayment][start-payment] · [ReconcilePayment][reconcile] · [PaymentWebhookController][webhook-controller] · [PaymentEndpointsTest][payment-test]

## Cambios en vivo para ensayar

Aplicar un ejercicio por vez en una copia de práctica y ejecutar la prueba indicada desde `archivum-api-hexagonal/`. Para los cambios de validación HTTP, regenerar el contrato con `composer openapi` y revisar el cambio de esquema. [Comando en Composer][composer]

| Módulo y objetivo | Archivos y pasos | Prueba |
| --- | --- | --- |
| **Accounts / Sessions.** Acortar el nombre del dispositivo de 100 a 80 caracteres. | Cambiar `DEVICE_MAX_LENGTH` en [StoreSessionRequest][store-session]. En [StartSessionTest][start-session-test] ajustar el caso válido a 80 y el inválido a 81 con el mensaje de 80 caracteres. | `php vendor/bin/pest tests/Feature/Accounts/Sessions/StartSessionTest.php` |
| **Sales / Orders (R25).** Admitir tres pedidos pendientes de pago por cliente y tienda. | Cambiar `MAX_PENDING_PAYMENT` de 2 a 3 en [Order](../archivum-api-hexagonal/src/Sales/Orders/Domain/Entities/Order.php). [PlaceOrder][place-order] usa la constante para el límite y el mensaje. En [OrderEndpointsTest][order-test], preparar dos pendientes, aceptar el tercero y comprobar que el cuarto devuelve `409`, indica el límite de tres y no reserva más ml. En [OrderConcurrencyTest](../archivum-api-hexagonal/tests/Feature/Sales/Orders/OrderConcurrencyTest.php), iniciar con dos pendientes y comprobar que solo entra uno de los dos pedidos simultáneos y quedan tres pendientes. | `php vendor/bin/pest tests/Feature/Sales/Orders/OrderEndpointsTest.php tests/Feature/Sales/Orders/OrderConcurrencyTest.php` |
| **Catalog / Perfumes.** Hacer más claro el error de una etiqueta de clima. | Cambiar `climate_invalid` en [lang/es/catalog.php][catalog-lang] a «Seleccionar un clima válido (cálido, templado o frío)». [PerfumeFields][perfume-fields] ya usa la clave al validar la lista. Actualizar la expectativa de `etiquetas.clima.1` en [CreatePerfumeTest][create-perfume-test]. | `php vendor/bin/pest tests/Feature/Catalog/Perfumes/CreatePerfumeTest.php` |
| **Scheduling / Services.** Limitar a 100 caracteres el nombre editado o recién creado. | Cambiar el `max:120` de `nombre` en [ServiceFields][service-fields], que comparten [StoreService][store-service] y [PatchService][patch-service]. En [ServicesTest][services-test] probar 100 y 101 caracteres en creación y edición. Al fallar, comprobar `422` y `errores.nombre`. | `php vendor/bin/pest tests/Feature/Scheduling/ServicesTest.php` |
| **Decants / Bottles.** Poner un límite de 500 caracteres a las notas nuevas. | Agregar `max:500` a `notas` en [StoreDecantBottle][store-bottle] y [PatchDecantBottle][patch-bottle], que usa [DecantBottleController][bottle-controller]. Conservar `sometimes` y `nullable`. En [BottleEndpointsTest][bottle-test] probar 500 y 501 en ambas rutas y un `PATCH` con `null` para borrar la nota. | `php vendor/bin/pest tests/Feature/Decants/Bottles/BottleEndpointsTest.php` |
| **Recommendations / Recommender (R48).** Limitar las sugerencias a tres perfumes. | Cambiar `MAX_PERFUMES` de 5 a 3 en [Recommendation](../archivum-api-hexagonal/src/Recommendations/Recommender/Domain/ValueObjects/Recommendation.php) y ajustar el número en las instrucciones de [RecommendationAgent][agent]. La constante ya limita el esquema, la respuesta de la IA y el respaldo por reglas. En [RecommendationEndpointTest][recommend-test], esperar solo `Oud Wood`, `Oud 1` y `Oud 2` en ese orden. [LaravelAiRecommenderTest](../archivum-api-hexagonal/tests/Feature/Recommendations/LaravelAiRecommenderTest.php) comprueba el máximo del esquema y rechaza una respuesta con un perfume de más. | `php vendor/bin/pest tests/Feature/Recommendations/RecommendationEndpointTest.php tests/Feature/Recommendations/LaravelAiRecommenderTest.php` |

[bootstrap]: ../archivum-api-hexagonal/bootstrap/app.php
[api]: ../archivum-api-hexagonal/routes/api.php
[scope]: ../archivum-api-hexagonal/src/Shared/Infrastructure/Tenancy/ScopeRequestToBusiness.php
[staff-context]: ../archivum-api-hexagonal/src/Businesses/Members/Infrastructure/Tenancy/StaffBusinessContext.php
[transaction]: ../archivum-api-hexagonal/src/Shared/Infrastructure/Tenancy/BusinessTransaction.php
[perfumes-routes]: ../archivum-api-hexagonal/src/Catalog/Perfumes/Infrastructure/Http/routes.php
[store-perfume]: ../archivum-api-hexagonal/src/Catalog/Perfumes/Infrastructure/Http/Requests/StorePerfume.php
[perfume-controller]: ../archivum-api-hexagonal/src/Catalog/Perfumes/Infrastructure/Http/Controllers/PerfumeController.php
[create-perfume]: ../archivum-api-hexagonal/src/Catalog/Perfumes/Application/UseCases/CreatePerfume.php
[perfume]: ../archivum-api-hexagonal/src/Catalog/Perfumes/Domain/Entities/Perfume.php
[perfume-port]: ../archivum-api-hexagonal/src/Catalog/Perfumes/Domain/Contracts/PerfumeRepository.php
[perfumes-provider]: ../archivum-api-hexagonal/src/Catalog/Perfumes/Infrastructure/PerfumesServiceProvider.php
[perfume-repo]: ../archivum-api-hexagonal/src/Catalog/Perfumes/Infrastructure/Persistence/Repositories/EloquentPerfumeRepository.php
[catalog-rls]: ../archivum-api-hexagonal/database/migrations/2026_10_19_000005_enable_row_level_security_on_catalog_tables.php
[perfume-resource]: ../archivum-api-hexagonal/src/Catalog/Perfumes/Infrastructure/Http/Resources/PanelPerfume.php
[create-perfume-test]: ../archivum-api-hexagonal/tests/Feature/Catalog/Perfumes/CreatePerfumeTest.php
[session-routes]: ../archivum-api-hexagonal/src/Accounts/Sessions/Infrastructure/Http/routes.php
[start-session]: ../archivum-api-hexagonal/src/Accounts/Sessions/Application/UseCases/StartSession.php
[start-session-test]: ../archivum-api-hexagonal/tests/Feature/Accounts/Sessions/StartSessionTest.php
[role-groups]: ../archivum-api-hexagonal/tests/Feature/Accounts/Sessions/RoleGroupsTest.php
[account-routes]: ../archivum-api-hexagonal/src/Accounts/Users/Infrastructure/Http/routes.php
[register]: ../archivum-api-hexagonal/src/Accounts/Users/Application/UseCases/RegisterCustomerWithConsent.php
[register-test]: ../archivum-api-hexagonal/tests/Feature/Accounts/Users/RegisterCustomerTest.php
[profile-routes]: ../archivum-api-hexagonal/src/Businesses/Profile/Infrastructure/Http/routes.php
[update-profile]: ../archivum-api-hexagonal/src/Businesses/Profile/Application/UseCases/UpdateBusinessProfile.php
[profile-test]: ../archivum-api-hexagonal/tests/Feature/Businesses/Profile/BusinessProfileTest.php
[public-business-routes]: ../archivum-api-hexagonal/src/Businesses/PublicProfile/Infrastructure/Http/routes.php
[get-public-business]: ../archivum-api-hexagonal/src/Businesses/PublicProfile/Application/UseCases/GetPublicBusiness.php
[public-business-test]: ../archivum-api-hexagonal/tests/Feature/Businesses/PublicProfile/PublicBusinessProfileTest.php
[showcase-routes]: ../archivum-api-hexagonal/src/Catalog/Showcase/Infrastructure/Http/routes.php
[get-showcase]: ../archivum-api-hexagonal/src/Catalog/Showcase/Application/UseCases/GetShowcase.php
[showcase-detail]: ../archivum-api-hexagonal/src/Catalog/Showcase/Application/UseCases/GetShowcasePerfume.php
[showcase-test]: ../archivum-api-hexagonal/tests/Feature/Catalog/Showcase/ShowcaseTest.php
[showcase-decants-test]: ../archivum-api-hexagonal/tests/Feature/Decants/Bottles/ShowcaseDecantsTest.php
[service-routes]: ../archivum-api-hexagonal/src/Scheduling/Services/Infrastructure/Http/routes.php
[create-service]: ../archivum-api-hexagonal/src/Scheduling/Services/Application/UseCases/CreateService.php
[services-test]: ../archivum-api-hexagonal/tests/Feature/Scheduling/ServicesTest.php
[availability-routes]: ../archivum-api-hexagonal/src/Scheduling/Availability/Infrastructure/Http/routes.php
[availability]: ../archivum-api-hexagonal/src/Scheduling/Availability/Application/UseCases/GetAvailability.php
[availability-test]: ../archivum-api-hexagonal/tests/Feature/Scheduling/AvailabilityTest.php
[appointment-routes]: ../archivum-api-hexagonal/src/Scheduling/Appointments/Infrastructure/Http/routes.php
[book]: ../archivum-api-hexagonal/src/Scheduling/Appointments/Application/UseCases/BookAppointment.php
[booking-test]: ../archivum-api-hexagonal/tests/Feature/Scheduling/BookingAppointmentTest.php
[booking-race]: ../archivum-api-hexagonal/tests/Feature/Scheduling/BookingConcurrencyTest.php
[reschedule]: ../archivum-api-hexagonal/src/Scheduling/Appointments/Application/UseCases/RescheduleAppointment.php
[cancel]: ../archivum-api-hexagonal/src/Scheduling/Appointments/Application/UseCases/CancelAppointment.php
[reschedule-test]: ../archivum-api-hexagonal/tests/Feature/Scheduling/RescheduleAppointmentTest.php
[cancel-test]: ../archivum-api-hexagonal/tests/Feature/Scheduling/CancelAppointmentTest.php
[bottle-routes]: ../archivum-api-hexagonal/src/Decants/Bottles/Infrastructure/Http/routes.php
[open-bottle]: ../archivum-api-hexagonal/src/Decants/Bottles/Application/UseCases/OpenDecantBottle.php
[adjust-bottle]: ../archivum-api-hexagonal/src/Decants/Bottles/Application/UseCases/AdjustDecantBottle.php
[bottle-test]: ../archivum-api-hexagonal/tests/Feature/Decants/Bottles/BottleEndpointsTest.php
[ml-race]: ../archivum-api-hexagonal/tests/Feature/Decants/Bottles/ConcurrentMlReservationTest.php
[pack-routes]: ../archivum-api-hexagonal/src/Decants/Packs/Infrastructure/Http/routes.php
[buy-pack]: ../archivum-api-hexagonal/src/Decants/Packs/Application/UseCases/PurchaseDecantPack.php
[redeem-pack]: ../archivum-api-hexagonal/src/Decants/Packs/Application/UseCases/RedeemPackDecant.php
[pack-test]: ../archivum-api-hexagonal/tests/Feature/Decants/Packs/PackPurchaseTest.php
[pack-payment-test]: ../archivum-api-hexagonal/tests/Feature/Payments/PackPaymentTest.php
[pack-race]: ../archivum-api-hexagonal/tests/Feature/Decants/Packs/ConcurrentPackRedemptionTest.php
[order-routes]: ../archivum-api-hexagonal/src/Sales/Orders/Infrastructure/Http/routes.php
[place-order]: ../archivum-api-hexagonal/src/Sales/Orders/Application/UseCases/PlaceOrder.php
[order-test]: ../archivum-api-hexagonal/tests/Feature/Sales/Orders/OrderEndpointsTest.php
[order-pack-test]: ../archivum-api-hexagonal/tests/Feature/Sales/Orders/OrderPackRedemptionTest.php
[prepare]: ../archivum-api-hexagonal/src/Sales/Orders/Application/UseCases/PrepareOrderDecants.php
[deliver]: ../archivum-api-hexagonal/src/Sales/Orders/Application/UseCases/DeliverOrder.php
[payment-routes]: ../archivum-api-hexagonal/src/Payments/Payments/Infrastructure/Http/routes.php
[start-payment]: ../archivum-api-hexagonal/src/Payments/Payments/Application/UseCases/StartPayment.php
[observe]: ../archivum-api-hexagonal/src/Payments/Payments/Application/UseCases/ObservePayment.php
[payment-test]: ../archivum-api-hexagonal/tests/Feature/Payments/PaymentEndpointsTest.php
[receive]: ../archivum-api-hexagonal/src/Payments/Payments/Application/UseCases/ReceivePaymentEvent.php
[process]: ../archivum-api-hexagonal/src/Payments/Payments/Application/UseCases/ProcessPaymentEvent.php
[webhook-test]: ../archivum-api-hexagonal/tests/Feature/Payments/PaymentWebhookTest.php
[manual]: ../archivum-api-hexagonal/src/Payments/Payments/Application/UseCases/RecordManualPayment.php
[manual-test]: ../archivum-api-hexagonal/tests/Feature/Payments/ManualPaymentEndpointTest.php
[recommendation-routes]: ../archivum-api-hexagonal/src/Recommendations/Recommender/Infrastructure/Http/routes.php
[recommend]: ../archivum-api-hexagonal/src/Recommendations/Recommender/Application/UseCases/RecommendPerfumes.php
[recommend-test]: ../archivum-api-hexagonal/tests/Feature/Recommendations/RecommendationEndpointTest.php
[recommend-privacy-test]: ../archivum-api-hexagonal/tests/Feature/Recommendations/RecommendationPrivacyTest.php
[notifier]: ../archivum-api-hexagonal/src/Shared/Domain/Contracts/CustomerNotifier.php
[queued-notifier]: ../archivum-api-hexagonal/src/Notifications/CustomerNotices/Infrastructure/Queue/QueuedCustomerNotifier.php
[notice-job]: ../archivum-api-hexagonal/src/Notifications/CustomerNotices/Infrastructure/Jobs/SendCustomerNoticeJob.php
[notice-test]: ../archivum-api-hexagonal/tests/Feature/Notifications/CustomerNotices/SendCustomerNoticeJobTest.php
[session-business-test]: ../archivum-api-hexagonal/tests/Feature/Tenancy/BusinessOfTheSessionTest.php
[rls-test]: ../archivum-api-hexagonal/tests/Feature/Tenancy/RowLevelSecurityTest.php
[keys-test]: ../archivum-api-hexagonal/tests/Feature/Tenancy/BusinessKeysTest.php
[problem]: ../archivum-api-hexagonal/src/Shared/Infrastructure/Http/Problem/ProblemDetailsRenderer.php
[problem-test]: ../archivum-api-hexagonal/tests/Feature/Shared/ProblemDetailsTest.php
[appointment-sql]: ../archivum-api-hexagonal/database/migrations/2026_10_21_020815_create_appointments_tables.php#L62
[appointment-repo]: ../archivum-api-hexagonal/src/Scheduling/Appointments/Infrastructure/Persistence/Repositories/EloquentAppointmentRepository.php
[ml-update]: ../archivum-api-hexagonal/src/Decants/Bottles/Infrastructure/Persistence/Repositories/PostgresMlReservation.php#L52
[bottle-sql]: ../archivum-api-hexagonal/database/migrations/2026_10_24_090001_create_decant_bottles_and_movements_tables.php#L35
[pack-update]: ../archivum-api-hexagonal/src/Decants/Packs/Infrastructure/Persistence/Repositories/PostgresDecantPackBalance.php#L25
[pack-sql]: ../archivum-api-hexagonal/database/migrations/2026_11_08_000001_create_decant_pack_tables.php#L65
[webhook-sql]: ../archivum-api-hexagonal/database/migrations/2026_10_24_110001_create_payments_refunds_and_webhook_events.php#L84
[event-log]: ../archivum-api-hexagonal/src/Payments/Payments/Infrastructure/Persistence/Repositories/DatabaseWebhookEventLog.php
[receive-verify]: ../archivum-api-hexagonal/src/Payments/Payments/Application/UseCases/ReceivePaymentEvent.php#L48
[onvo-verify]: ../archivum-api-hexagonal/src/Payments/Payments/Infrastructure/Gateways/Onvo/OnvoGateway.php#L255
[paypal-verify]: ../archivum-api-hexagonal/src/Payments/Payments/Infrastructure/Gateways/PayPal/PayPalGateway.php#L232
[layer-test]: ../archivum-api-hexagonal/tests/Architecture/LayerDependencyTest.php
[roles-sql]: ../archivum-api-hexagonal/database/migrations/roles.sql
[apply]: ../archivum-api-hexagonal/src/Payments/Payments/Application/UseCases/ApplyPaymentEvent.php
[reconcile]: ../archivum-api-hexagonal/src/Payments/Payments/Application/UseCases/ReconcilePayment.php
[webhook-controller]: ../archivum-api-hexagonal/src/Payments/Payments/Infrastructure/Http/Controllers/PaymentWebhookController.php
[order-deadlines]: ../archivum-api-hexagonal/src/Sales/Orders/Infrastructure/Queue/QueuedOrderDeadlines.php
[pack-deadlines]: ../archivum-api-hexagonal/src/Decants/Packs/Infrastructure/Queue/QueuedPackDeadlines.php
[agent]: ../archivum-api-hexagonal/src/Recommendations/Recommender/Infrastructure/Ai/RecommendationAgent.php
[ai-adapter]: ../archivum-api-hexagonal/src/Recommendations/Recommender/Infrastructure/Ai/LaravelAiRecommender.php
[validator]: ../archivum-api-hexagonal/src/Recommendations/Recommender/Domain/Services/SuggestionValidator.php
[token-issuer]: ../archivum-api-hexagonal/src/Accounts/Sessions/Infrastructure/Security/SanctumTokenIssuer.php
[authorize-order]: ../archivum-api-hexagonal/src/Sales/Orders/Infrastructure/Http/Middleware/AuthorizeOrder.php
[customer-isolation]: ../archivum-api-hexagonal/tests/Feature/Tenancy/CustomerIsolationTest.php
[store-session]: ../archivum-api-hexagonal/src/Accounts/Sessions/Infrastructure/Http/Requests/StoreSessionRequest.php
[profile-request]: ../archivum-api-hexagonal/src/Businesses/Profile/Infrastructure/Http/Requests/UpdateBusinessProfileRequest.php
[businesses-lang]: ../archivum-api-hexagonal/lang/es/businesses.php
[catalog-lang]: ../archivum-api-hexagonal/lang/es/catalog.php
[perfume-fields]: ../archivum-api-hexagonal/src/Catalog/Perfumes/Infrastructure/Http/Requests/PerfumeFields.php
[service-fields]: ../archivum-api-hexagonal/src/Scheduling/Services/Infrastructure/Http/Requests/ServiceFields.php
[store-service]: ../archivum-api-hexagonal/src/Scheduling/Services/Infrastructure/Http/Requests/StoreService.php
[patch-service]: ../archivum-api-hexagonal/src/Scheduling/Services/Infrastructure/Http/Requests/PatchService.php
[store-bottle]: ../archivum-api-hexagonal/src/Decants/Bottles/Infrastructure/Http/Requests/StoreDecantBottle.php
[patch-bottle]: ../archivum-api-hexagonal/src/Decants/Bottles/Infrastructure/Http/Requests/PatchDecantBottle.php
[bottle-controller]: ../archivum-api-hexagonal/src/Decants/Bottles/Infrastructure/Http/Controllers/DecantBottleController.php
[recommend-lang]: ../archivum-api-hexagonal/lang/es/recommendations.php
[reasons]: ../archivum-api-hexagonal/src/Recommendations/Recommender/Infrastructure/Reasons/TranslatedRuleReasons.php
[reasons-test]: ../archivum-api-hexagonal/tests/Feature/Recommendations/TranslatedRuleReasonsTest.php
[composer]: ../archivum-api-hexagonal/composer.json
