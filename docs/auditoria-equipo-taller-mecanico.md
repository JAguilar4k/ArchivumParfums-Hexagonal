# Auditoría de seguridad del proyecto Taller Mecánico

Investigación 2 del curso ISW-621, Programación en Ambiente Web II. Auditoría cruzada, **Pista 1: Seguridad**.

| Dato | Valor |
|---|---|
| Equipo auditor | ArchivumParfums (JAguilar4k/ArchivumParfums-Hexagonal) |
| Proyecto auditado | [Danna-uma/taller-mecanico-plataforma](https://github.com/Danna-uma/taller-mecanico-plataforma), repositorio privado |
| Versión auditada | `main` en el commit `c6d3e6a` (17/11/2026 15:55, hora de Costa Rica), último commit antes del cierre del Avance 2 |
| Fecha de la auditoría | 29 y 30 de noviembre de 2026; H-07 y H-08, 1 y 2 de diciembre |
| Entorno de prueba | Copia local propia: PHP 8.4.11, PostgreSQL 16.15, dos talleres ficticios |
| Evidencia | [`docs/evidencia-investigacion-2/`](evidencia-investigacion-2/) |

## Resumen para quien no va a leer el resto

La API del taller mecánico protege bien lo más importante. Ninguna de las 124 peticiones que intentaron leer o cambiar datos de otro taller tuvo éxito, con ninguno de los cuatro roles (personal, dueño, mecánico y cliente). Un cliente tampoco puede ver ni cambiar las citas de otro cliente del mismo taller. Los campos sensibles que un atacante intentaría colar en el cuerpo de la petición (taller, cliente, estado, quién revisó) se rechazan. El inicio de sesión limita los intentos, los tokens vencen y se revocan, no hay secretos en el repositorio y los webhooks de pago se verifican con firma y no se procesan dos veces.

**Tras pruebas en vivo y revisión de código exhaustivas, no encontramos ningún hallazgo crítico ni alto.** Los problemas están en otro lado: la API confía en que cada usuario autenticado use la agenda de forma razonable, y no pone límites de cantidad ni de ritmo.

El hallazgo más importante es que **una sola cuenta de cliente puede reservar todos los horarios de su taller**. En la prueba, una cuenta reservó diez citas seguidas y dejó el día sin horario libre; el siguiente cliente recibió "No hay un mecánico disponible". Como las citas se piden hasta siete días antes, una cuenta puede bloquear la semana entera: clientes reales que no logran reservar y personal que cancela citas falsas una por una.

Las pruebas de inyección SQL (154 peticiones), de XSS y de valores extremos no encontraron ningún camino. En total hay **tres hallazgos de severidad media y cinco de severidad baja**. Recomendamos atender primero el límite de citas activas por cliente (enviamos un pull request con esa corrección y su prueba) y después un límite de ritmo general para las operaciones de escritura.

## 1. Alcance

**Qué se auditó.** La API REST bajo `/api/v1` del commit `c6d3e6a`: sus 72 operaciones del contrato `openapi/v1.json`, la autenticación con Sanctum, la autorización por rol (personal, dueño, colaborador o mecánico, y cliente), el aislamiento entre talleres, la propiedad de los recursos, los webhooks de ONVO y PayPal (por lectura de código), la integración con Gemini (por lectura de código), las dependencias de Composer y npm, el historial de git en busca de secretos, CORS, encabezados y límites de tasa.

**Por qué ese commit.** El enunciado pide auditar la etiqueta `v-avance2` congelada el 18 de noviembre, pero el repositorio auditado no tiene ninguna etiqueta. Tomamos el estado de `main` al cierre del Avance 2 (18/11 a las 13:00): su último commit es `c6d3e6a`, del 17/11, que ya incluye la rama `avance2` (`3609451`). Los cambios posteriores, 43 commits hasta `cee40a6`, no se auditaron. El pull request de corrección sí se preparó sobre el `main` actual, para que el equipo lo pueda fusionar. H-08 se reprodujo sobre `c6d3e6a`; H-07 es la configuración del repositorio.

**Qué quedó fuera.** El despliegue compartido del equipo (no se tocó), las pasarelas ONVO y PayPal y el proveedor Gemini (prohibido probar contra terceros: se revisó solo el código y sus pruebas), el cliente Vue más allá de lo que expone la API, las pruebas de carga y las otras tres pistas.

## 2. Método

1. Se clonó el repositorio en una carpeta aparte, se instaló con su README y se levantó la API con PostgreSQL local. El seeder `TallerAccountsDemoSeeder` creó el taller A con una cuenta por rol; con [`preparar-taller-b.php`](evidencia-investigacion-2/preparar-taller-b.php) se creó un taller B con las mismas cuatro cuentas y datos propios (horarios, servicio, vehículo, cita y trabajo). Todo es ficticio y nada salió de la máquina.
2. Con cada rol del taller A se intentó leer y modificar cada recurso del taller B, cambiando el identificador en la URL y en el cuerpo ([`matriz-entre-talleres.py`](evidencia-investigacion-2/matriz-entre-talleres.py)); se repitió dentro del mismo taller entre dos clientes y entre roles sobre operaciones del personal.
3. Se revisó el código de cada caso de uso con la lista del OWASP API Security Top 10 (edición 2023) y se confirmó cada sospecha con una petición real antes de anotarla.
4. Se ejecutó `composer audit`, `npm audit` y un barrido de patrones de secretos sobre los 247 commits de las 17 ramas ([barrido-secretos](evidencia-investigacion-2/barrido-secretos.md)).
5. La suite del proyecto (1428 pruebas Pest) pasó en la copia local, salvo dos del contrato OpenAPI que dependen de nuestro `APP_URL`.

La severidad sigue la escala común del curso: **crítica** (datos de otro negocio u otra persona, o cobrar mal), **alta** (compromete seguridad o integridad con una condición adicional), **media** (degrada el servicio o la calidad sin comprometer datos) y **baja** (mejora recomendable).

## 3. Veredicto sobre el OWASP API Security Top 10

| Riesgo | Veredicto | Evidencia |
|---|---|---|
| API1 Autorización a nivel de objeto | **Correcto entre talleres; un caso menor dentro del taller (H-03)** | 124 de 124 peticiones del taller A contra recursos del taller B respondieron 403, 404 o 422 ([resultado](evidencia-investigacion-2/resultado-matriz-entre-talleres.txt)). Un cliente recibe 404 sobre la cita de otro cliente. Los repositorios filtran siempre por el `taller_id` del usuario autenticado, nunca por el de la URL; lo mismo se confirmó en los pagos (saldo, captura, conciliación, devoluciones): [pagos entre talleres](evidencia-investigacion-2/resultado-cross-tenant-pagos.txt). |
| API2 Autenticación | **Correcto, con una observación baja (H-08)** | Las 63 operaciones protegidas responden 401 sin token. El sexto intento fallido de login responde 429 (5/min por correo+IP, 30/min por IP). Los tokens vencen a las 24 horas, el cierre de sesión revoca el token y el cambio de contraseña revoca los demás. El registro, en cambio, revela si un correo ya tiene cuenta (H-08). |
| API3 Autorización a nivel de propiedad | **Correcto** | Diez intentos de asignación masiva (`taller_id`, `cliente_id`, `estado`, `revisado_por`, `colaborador_id`, `vehiculo_id`, `realizada_por`) se rechazaron con 422 o se ignoraron. Las respuestas no incluyen contraseñas, hashes ni nonces. |
| API4 Consumo de recursos sin restricción | **Parcial (H-02)** | Hay límites en inicio de sesión, cuentas, IA, horarios disponibles, demostración y webhooks, y la paginación es fija de 15. Las demás operaciones de escritura no tienen límite: un cliente creó 100 órdenes de trabajo en 1,3 segundos. |
| API5 Autorización a nivel de función | **Correcto, con una excepción baja (H-04)** | Cliente, mecánico y dueño reciben 403 en las operaciones del personal (servicios, horarios, colaboradores, vehículos, trabajos). La excepción es que cualquier dueño puede registrar talleres nuevos. |
| API6 Flujos de negocio sensibles | **Hallazgo (H-01)** | Una cuenta de cliente reservó todos los horarios de un día y dejó la agenda en cero. |
| API7 Falsificación de peticiones del lado del servidor | **Correcto** | Ninguna operación recibe una URL del usuario. La verificación de PayPal solo acepta `cert_url` de `api.sandbox.paypal.com` o `api-m.sandbox.paypal.com`, y el punto final de Gemini está fijo en la configuración. |
| API8 Configuración de seguridad | **Aceptable, con observaciones y un hallazgo bajo (H-06)** | CORS responde `Access-Control-Allow-Origin: *`, pero sin credenciales y con el token Bearer solo en memoria, así que otro origen no puede usar la sesión de nadie. Faltan `X-Content-Type-Options`, `X-Frame-Options` o `frame-ancestors`, y se anuncia `X-Powered-By`. Los errores siguen el RFC 9457 sin traza aunque `APP_DEBUG` esté encendido, pero un identificador no numérico en la ruta provoca un 500 en vez de un 404 (H-06). |
| API9 Inventario | **Correcto, con una observación** | El contrato `openapi/v1.json` está versionado y una prueba falla si se desactualiza. `/docs/api` solo se sirve en entorno local. Falta la etiqueta `v-avance2`, que el curso usa para congelar la entrega. |
| API10 Consumo inseguro de APIs | **Correcto (código y prueba en vivo del webhook)** | La salida de Gemini pasa por `Diagnostic::validate` y el servicio recomendado se vuelve a buscar en el catálogo del taller. El webhook de ONVO exige firma HMAC, tolerancia de 300 s, cuenta y modo de prueba, guarda un hash para no repetir y reconsulta el pago. En vivo, cinco webhooks con firma falsa se rechazaron con 401, sin confirmar ningún pago ([firma falsa](evidencia-investigacion-2/resultado-webhook-firma-falsa.txt)). PayPal se verifica con su API oficial. |

### Pruebas obligatorias de la pista

- **Aislamiento entre talleres:** correcto. Se cambió el identificador del taller en la URL (`/talleres/2/...`) y en el cuerpo (`taller_id: 2`), y se usaron identificadores de reservas, trabajos, vehículos, servicios, especialidades y mecánicos del otro taller. Ninguna petición tuvo éxito.
- **Control de acceso por rol:** correcto, salvo H-04. Observación: el rol dueño solo puede cambiar la capacidad física de su taller; conviene confirmar que esa es la matriz de permisos deseada.
- **Propiedad del recurso:** correcta para citas y pagos. Débil para vehículos, que no tienen dueño en el modelo (H-03).
- **Dependencias:** hallazgo bajo (H-05). `npm audit` de producción no reporta avisos. Las seis alertas de npm son de dependencias de desarrollo.
- **Secretos en el repositorio:** correcto. En las 17 ramas y 247 commits, el único archivo de entorno es `.env.example` y está vacío; las coincidencias de "clave en vivo" son cadenas de prueba que verifican su rechazo ([barrido](evidencia-investigacion-2/barrido-secretos.md)).
- **CORS:** aceptable, ver API8.
- **Límites de tasa:** parcial, ver H-02.

### Otras pruebas sin hallazgo

- **Inyección SQL:** 154 peticiones con comillas, `UNION SELECT`, `OR 1=1` y `pg_sleep` ([`inyeccion-sql.py`](evidencia-investigacion-2/inyeccion-sql.py), [salida](evidencia-investigacion-2/resultado-inyeccion-sql.txt)) no dieron error de SQL ni retraso; las consultas usan parámetros y las cargas quedan literales. También se revisó el código: no hay SQL cruda con interpolación, ni `eval/exec/unserialize`, ni subida de archivos.
- **XSS:** la API no tiene puntos de inyección (el cliente no usa `v-html`) y el HTML se guarda como texto.
- **Valores extremos, estados y cuentas:** precio negativo, año fuera de rango, `servicio_id` de 2^63 y fecha imposible se rechazan con 422, igual que las transiciones inválidas; cambiar el correo exige la contraseña actual ([`pruebas-adicionales.py`](evidencia-investigacion-2/pruebas-adicionales.py)).

## 4. Hallazgos

### H-01 · Media · Una sola cuenta de cliente puede ocupar toda la agenda del taller

- **Dónde:** `POST /api/v1/reservas`, en `src/Booking/Reservations/Application/UseCases/RequestReservation.php`. No hay límite de citas activas por cliente ni límite de ritmo en la ruta.
- **Riesgo OWASP:** API6, flujos de negocio sensibles sin protección.
- **Cómo reproducirlo:**
  1. Iniciar sesión como cualquier cliente del taller: `POST /api/v1/auth/login`.
  2. Consultar `GET /api/v1/talleres/1/horarios-disponibles?servicio_id=2&fecha=2026-12-01`: 541 horarios libres.
  3. Enviar diez veces `POST /api/v1/reservas` con `{"servicio_id":2,"fecha":"2026-12-01","hora":"07:00"}`, cambiando la hora de 07:00 a 16:00: las diez responden 201.
  4. Repetir la consulta del paso 2: 0 horarios libres.
  5. Con otra cuenta de cliente, `POST /api/v1/reservas` a las 10:00 de ese día responde 422 con "No hay un mecánico disponible para atender otra cita en el horario solicitado."
- **Prueba de concepto:** [`poc-agenda-completa.sh`](evidencia-investigacion-2/poc-agenda-completa.sh) y su [salida](evidencia-investigacion-2/resultado-poc-agenda-completa.txt). Es un problema porque la regla de siete días de anticipación permite repetirlo cada día de la semana con la misma cuenta, y las citas pendientes ya cuentan como ocupadas.
- **Impacto para el negocio:** clientes reales que no consiguen cita, pérdida de ventas y trabajo manual del personal para cancelar citas falsas. No expone datos.
- **Recomendación:** limitar las citas activas (pendiente, en revisión o confirmada, con fin futuro) por cliente y por taller, y comprobarlo dentro del mismo bloqueo del taller que ya usa la reserva, para que dos peticiones paralelas no lo salten. Proponemos tres y enviamos el pull request con esa regla y su prueba. Se puede sumar un `throttle` en la ruta (H-02).

### H-02 · Media · Las operaciones autenticadas de escritura no tienen límite de ritmo

- **Dónde:** las rutas de `src/*/Infrastructure/Http/routes.php` sin `throttle`, por ejemplo `POST /reservas`, `POST /trabajos`, `POST /vehiculos`, `POST /servicios` y `PATCH /reservas/{id}`. `bootstrap/app.php` no define un límite general para el grupo `api`.
- **Riesgo OWASP:** API4, consumo de recursos sin restricción.
- **Cómo reproducirlo:** con un token de cliente, enviar 100 veces `POST /api/v1/trabajos` con `{"servicio_id":2}`. Las 100 respondieron 201 en 1,3 segundos y dejaron 100 órdenes pendientes. Cien `GET /api/v1/reservas` seguidos también respondieron 200.
- **Impacto para el negocio:** una cuenta comprometida o un script mal hecho llena la base y la lista de trabajos del personal, y consume CPU y conexiones de la base del plan de alojamiento.
- **Recomendación:** definir en `bootstrap/app.php` un límite por usuario para todo el grupo `api` (por ejemplo, 60 por minuto con `RateLimiter::for('api', ...)`) y límites más estrictos en las escrituras de clientes (`throttle:10,1` en `POST /reservas` y `POST /trabajos`).

### H-03 · Media · Un cliente puede asociar a su orden de trabajo un vehículo que no es suyo

- **Dónde:** `POST /api/v1/trabajos`, en `src/Scheduling/WorkAssignments/Application/UseCases/RegisterWork.php`. El caso de uso solo comprueba que el vehículo pertenezca al taller. Los vehículos no tienen dueño en el modelo.
- **Riesgo OWASP:** API1, propiedad del recurso.
- **Cómo reproducirlo:** el personal registra el vehículo `AAA111` (id 2). Un cliente, que no puede ver vehículos (`GET /vehiculos/2` responde 403), envía `POST /api/v1/trabajos` con `{"servicio_id":2,"vehiculo_id":2}` y recibe 201 con `"cliente_id": 4, "vehiculo_id": 2`. Con un id inexistente recibe 422, así que también puede saber qué ids existen.
- **Impacto para el negocio:** órdenes de trabajo atribuidas al cliente equivocado sobre el carro de otra persona, que el personal puede confirmar sin notarlo. No revela los datos del vehículo.
- **Recomendación:** prohibir `vehiculo_id` cuando quien crea el trabajo es un cliente, igual que ya se hace con `mecanico_id`, o agregar `cliente_id` a `vehiculos` y exigir que coincida.

### H-04 · Baja · Cualquier dueño puede registrar talleres que quedan sin responsable

- **Dónde:** `POST /api/v1/talleres`, en `src/Workshops/Profile/Application/UseCases/RegisterWorkshop.php`.
- **Riesgo OWASP:** API5, una función de nivel plataforma expuesta a un rol de un solo taller.
- **Cómo reproducirlo:** con la cuenta `dueno@taller.test` del taller 1, `POST /api/v1/talleres` con `{"nombre":"Taller nuevo"}` responde 201 con el taller 3. Ninguna cuenta queda asociada a él, y su catálogo público `GET /api/v1/talleres/3/servicios` responde 200.
- **Impacto para el negocio:** registros huérfanos y activos que nadie administra. No afecta a los talleres existentes.
- **Recomendación:** reservar el alta de talleres a un rol de plataforma, o asociar el taller nuevo al dueño que lo crea y limitar cuántos puede crear.

### H-05 · Baja · Dependencias con avisos de seguridad y CI sin `composer audit`

- **Dónde:** `composer.lock` y `.github/workflows/`.
- **Cómo reproducirlo:** `composer audit --locked` sobre `c6d3e6a` reporta 14 avisos en 6 paquetes ([resultado](evidencia-investigacion-2/composer-audit-c6d3e6a.json)). Nueve ya estaban publicados antes del 18/11, por ejemplo CVE-2026-128083 en `laravel/framework` 13.36.0 (corregido en 13.40.0) y cinco en `symfony/http-foundation` 8.1.9. Ninguno de los cuatro flujos de trabajo ejecuta `composer audit`.
- **Impacto para el negocio:** bajo hoy. Revisamos los avisos y ninguno tiene un camino de explotación en esta configuración: el proyecto no configura proxies de confianza ni usa `Concurrency`. El riesgo es no enterarse del próximo.
- **Recomendación:** actualizar con `composer update laravel/framework symfony/*` y agregar un paso `composer audit` al flujo `pest.yml`.

### H-06 · Baja · Un identificador no numérico en la ruta provoca un error 500, también sin sesión

- **Dónde:** las rutas con un parámetro entero sin restricción (`whereNumber`) en `src/*/Infrastructure/Http/routes.php`, por ejemplo `GET /talleres/{taller}/servicios`, `GET /reservas/{reserva}` y `GET /vehiculos/{vehiculo}`.
- **Riesgo OWASP:** API8, configuración de seguridad (y API4, por el ruido en el registro de errores).
- **Cómo reproducirlo:** sin ninguna sesión, `GET /api/v1/talleres/abc/servicios` responde 500 ("Internal Server Error", RFC 9457) en vez de 404. Un identificador fuera del rango de `bigint`, como `GET /api/v1/vehiculos/99999999999999999999`, hace lo mismo. En total, 31 de las operaciones probadas con un id no numérico responden 500 por un `TypeError` de PHP que queda registrado en el nivel ERROR. Al menos una, el catálogo público de servicios, no exige token ([`pruebas-adicionales.py`](evidencia-investigacion-2/pruebas-adicionales.py), [salida](evidencia-investigacion-2/resultado-pruebas-adicionales.txt)).
- **Impacto para el negocio:** un visitante sin cuenta puede llenar el registro de errores con peticiones triviales y disparar alertas falsas de monitoreo. No expone datos ni cambia nada.
- **Recomendación:** restringir los parámetros de ruta a enteros con `->whereNumber('...')` en cada ruta, o un `Route::pattern` global, para que un identificador inválido responda 404.

### H-07 · Baja · La rama `main` no exige revisión ni impide la fusión directa

- **Dónde:** la configuración del repositorio en GitHub. La rama `main` no tiene ninguna regla de protección.
- **Riesgo:** CICD-SEC-1, controles insuficientes en el flujo de integración (OWASP Top 10 de CI/CD). No pertenece al API Top 10.
- **Cómo reproducirlo:**
  1. Con acceso al repositorio, consultar `GET https://api.github.com/repos/Danna-uma/taller-mecanico-plataforma/branches/main`: responde `"protected": false`.
  2. Abrir cualquier pull request abierto, por ejemplo [#294](https://github.com/Danna-uma/taller-mecanico-plataforma/pull/294): GitHub permite fusionarlo sin ninguna revisión aprobada.
- **Contexto:** el repositorio es privado y está en el plan gratuito de GitHub, que no permite reglas de protección en repositorios privados. Por eso es tanto un punto de proceso como de configuración.
- **Impacto para el negocio:** un cambio puede llegar a `main`, la rama que se entrega y se despliega, sin que nadie más lo lea, y la revisión es el control que detecta a tiempo los errores de seguridad. No expone datos.
- **Recomendación:** hacer público el repositorio para habilitar la protección gratuita y exigir un pull request con al menos una revisión aprobada y los checks en verde; o, si debe seguir privado, acordar por escrito que cada cambio entra por un pull request revisado por otra persona.

### H-08 · Baja · El registro revela si un correo ya tiene cuenta

- **Dónde:** `POST /api/v1/auth/register`, en el método `unique()` de `src/Identity/Users/Infrastructure/Persistence/EloquentAccounts.php`.
- **Riesgo OWASP:** API2, autenticación (enumeración de cuentas).
- **Cómo reproducirlo:**
  1. `POST /api/v1/auth/register` con un correo que ya tiene cuenta, aunque sea de otro taller: responde 422 con `{"errors":{"email":["El correo no está disponible."]}}`.
  2. La misma petición con un correo nuevo responde 201.
  3. `POST /api/v1/auth/forgot-password` responde 200 con el mismo mensaje genérico en los dos casos, como corresponde.
- **Impacto para el negocio:** cualquiera puede comprobar si una persona tiene cuenta en la plataforma, un dato útil para un correo de phishing dirigido. La ruta tiene límite de ritmo (`throttle:account-public`), que frena la enumeración masiva, y no se expone ningún otro dato de la cuenta.
- **Recomendación:** responder igual en los dos casos, como ya hace la recuperación de contraseña, y avisar por correo a quien ya tiene la cuenta.

## 5. Lo que está bien hecho

Es la mayor parte del sistema:

- **El aislamiento no depende de la URL.** El taller sale siempre del usuario autenticado y cada repositorio lo usa en la consulta. Por eso cambiar `/talleres/2` o `taller_id` no sirve de nada.
- **Entre talleres no se filtra existencia.** Un recurso de otro taller responde igual que uno inexistente.
- **El cuerpo está cerrado.** Los campos que solo decide el servidor se rechazan en la validación.
- **Los pagos están bien defendidos:** montos calculados en el servidor, claves de idempotencia, verificación posterior con el proveedor, devoluciones solo para el personal y bloqueo por taller.
- **Las cuentas están bien cuidadas:** contraseñas de 12 a 72 bytes, enlaces de verificación de un solo uso, revocación de sesiones y respuestas genéricas en la recuperación (no así en el registro, H-08).
- **Las pruebas acompañan:** el proyecto ya tiene matrices de acceso cruzado y aislamiento, y nuestras peticiones confirmaron lo que afirman.

## 6. Recomendación principal

Si el equipo solo puede atender una cosa antes de la entrega final, que sea **H-01**: limitar las citas activas por cliente dentro de la transacción de la reserva. Es un cambio de pocas líneas, ya tiene prueba en nuestro pull request y cierra el único camino que encontramos para dañar el negocio sin una contraseña ajena.

## 7. Comunicación con el equipo auditado

| Producto | Estado |
|---|---|
| Issues, uno por hallazgo | [#288](https://github.com/Danna-uma/taller-mecanico-plataforma/issues/288) (H-01), [#289](https://github.com/Danna-uma/taller-mecanico-plataforma/issues/289), [#290](https://github.com/Danna-uma/taller-mecanico-plataforma/issues/290), [#291](https://github.com/Danna-uma/taller-mecanico-plataforma/issues/291), [#292](https://github.com/Danna-uma/taller-mecanico-plataforma/issues/292), [#293](https://github.com/Danna-uma/taller-mecanico-plataforma/issues/293), [#296](https://github.com/Danna-uma/taller-mecanico-plataforma/issues/296) (H-07), [#297](https://github.com/Danna-uma/taller-mecanico-plataforma/issues/297) (H-08) |
| Pull request de corrección de H-01 | [#294](https://github.com/Danna-uma/taller-mecanico-plataforma/pull/294) |

Ningún hallazgo es crítico, así que no hizo falta el aviso previo al docente que pide el enunciado para esos casos. Cada hallazgo se comunicó al equipo auditado por su issue antes de la presentación.
