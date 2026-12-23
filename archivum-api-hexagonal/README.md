# archivum-api-hexagonal

API REST de ArchivumParfums. Laravel 13, PHP 8.4 y PostgreSQL 18.

## Alcance integrado

La API incluye sesiones, cuenta actual, perfil y ajustes de la tienda, logo, perfumes y presentaciones, fotos, cálculo de precio de venta y vitrina pública, con aislamiento por tienda y contrato OpenAPI. Investigación 1 incorpora botellas y movimientos de ml, pedidos, cobros sandbox con ONVO y PayPal confirmados por consulta del servidor y reembolsos ONVO. Avance 2 suma la confirmación de pagos por aviso verificado de ONVO y PayPal (#94), procesado una sola vez en la cola (#95), la conciliación de los pagos pendientes cuyo aviso no llegó (#96), los reembolsos pedidos en la cola a ONVO y a PayPal (#97) y el registro del saldo pagado en la entrega (#98); desde #96, la consulta del cliente solo lee el pago guardado. La SPA Vue que consume la API se mantiene en [ArchivumParfums-Web](https://github.com/JAguilar4k/ArchivumParfums-Web). Los escenarios externos ONVO y PayPal ya tienen [evidencia sandbox](../docs/evidencia-investigacion-1/README.md); el #76 depende del trabajo de citas del equipo. Las pruebas de lo que existe y el avance de las capacidades previstas se consultan por separado en [el plan](../docs/plan.md) y [el tablero](https://github.com/users/JAguilar4k/projects/4).

## Requisitos

| Herramienta | Versión |
|---|---|
| PHP | 8.4 o superior, con las extensiones `pdo_pgsql`, `intl`, `mbstring`, `openssl`, `fileinfo`, `curl`, `ctype` y `tokenizer`. `instalar.bat` las revisa antes de instalar |
| Composer | 2.x |
| PostgreSQL | 18 o superior, con la extensión `btree_gist` del paquete `contrib` |
| Git | Cualquier versión reciente |

`php -v`, `php -m`, `composer --version` y `psql --version` muestran lo instalado.

## Instalación

En Windows, [`instalar.bat`](../instalar.bat) hace todos los pasos de esta sección, también los del cliente web y la base de datos, y se puede repetir sin duplicar datos; ver la [puesta en marcha](../README.md#en-windows-con-instalarbat). Lo que sigue es la instalación a mano.

Los comandos de Composer y Artisan sirven en PowerShell, en Git Bash y en una terminal de Linux o macOS. Abre una terminal con PHP y PostgreSQL en el `PATH`; utiliza PHP 8.4, igual que CI. No se necesita Node.js ni Vite para iniciar esta API.

1. Clonar el repositorio y entrar al proyecto:

   ```bash
   git clone --recurse-submodules https://github.com/JAguilar4k/ArchivumParfums-Hexagonal.git
   cd ArchivumParfums-Hexagonal/archivum-api-hexagonal
   ```

   En un clon existente o al cambiar de rama, ejecuta `git submodule update --init --recursive` desde la raíz antes de instalar o migrar. `database/migrations` apunta a la revisión del esquema que usa la API.

2. Preparar la configuración local. Este comando copia el ejemplo solo si todavía no existe `.env`:

   ```bash
   php -r "file_exists('.env') || copy('.env.example', '.env');"
   ```

   Edita `.env` antes de instalar si PostgreSQL usa otro host o puerto. `APP_URL` debe contener la dirección real por la que se accederá a la API; `http://localhost:8000` es solo un ejemplo local, no una dirección obligatoria. Las conexiones de la aplicación y del dueño del esquema comparten host, puerto y base:

   ```dotenv
   APP_ENV=local
   APP_URL=http://localhost:8000
   DB_HOST=127.0.0.1
   DB_PORT=5432
   DB_DATABASE=archivum_hexagonal
   DB_USERNAME=archivum_app
   DB_ADMIN_USERNAME=archivum_owner
   ```

   Si esos roles ya existen, escribe sus contraseñas actuales en `DB_PASSWORD` y `DB_ADMIN_PASSWORD`. Si son nuevos, el instalador puede generarlas. `ARCHIVUM_DEMO_PASSWORD` define la contraseña de las cuentas ficticias; el ejemplo usa `demo-archivum` para desarrollo local. Las contraseñas SQL y las de las cuentas HTTP cumplen funciones distintas. `DB_URL`, si se configura, debe ser coherente con los campos `DB_*`; para esta instalación por campos separados se puede dejar comentada.

3. Instalar las dependencias y preparar el entorno:

   ```bash
   composer install
   ```

   Al terminar de instalar, Composer ejecuta `php artisan archivum:install`, que deja todo listo en este orden: crea `.env` a partir de `.env.example`, genera la clave de la aplicación, crea los roles `archivum_owner` y `archivum_app` y las bases de desarrollo y de pruebas igual que `database/migrations/roles.sql`, migra con el rol dueño y carga los datos de demostración. Las contraseñas se generan solo para los roles nuevos y quedan en `.env`. Si los roles ya existen en este servidor, se deben escribir sus contraseñas actuales en `DB_ADMIN_PASSWORD` y `DB_PASSWORD`; el instalador nunca las cambia, de modo que otra copia del proyecto sigue conectándose.

4. La primera vez hace falta la contraseña del superusuario `postgres` para crear los roles y las bases. Se pide sin mostrarla y no se guarda. Si el script de Composer no dispone de una terminal interactiva, como puede ocurrir en Windows, completa la preparación ejecutando:

   ```bash
   php artisan archivum:install
   ```

   que sí la pide. Si el superusuario tiene otro nombre, se indica con `--superuser=nombre`; en un script, la contraseña puede venir de la variable de entorno `DB_SUPERUSER_PASSWORD`.

   Volver a ejecutar `composer install` conserva la clave y aplica solo las migraciones pendientes. La siembra automática se ejecuta únicamente cuando la tabla `users` está vacía; si ya hay cuentas, no vuelve a sembrar ni cambia sus datos. `php artisan db:seed` vuelve a aplicar los datos de demostración y puede reasignar valores de esas filas: se utiliza deliberadamente en una base local de demo, no en cada arranque. La siembra corre en una transacción: si falla, se revierte y se puede reintentar después de corregir el error, aunque las migraciones ya estén aplicadas. Con `CI=true` o `CI=1`, con `composer install --no-dev` o con `APP_ENV` distinto de `local`, el instalador omite la preparación local.

5. Preparar las direcciones de archivos públicos y levantar el servidor:

   ```bash
   php artisan config:clear
   php artisan storage:link
   composer run dev
   ```

   `composer run dev` inicia `php artisan serve --no-reload` y funciona en Windows, Linux y macOS sin Node.js ni la extensión PCNTL. La opción conserva el entorno del proceso, incluidas las carpetas temporales que PHP necesita para subir archivos en Windows. Deja abierta esta terminal; **Ctrl+C** detiene el servidor. El enlace `storage:link` publica los logos y las fotos; si ya existe, no hay que recrearlo. Después de cambiar `.env`, limpia la configuración y reinicia el servidor para que las peticiones HTTP usen el mismo host, puerto y credenciales que la consola. Los registros están en `storage/logs/laravel.log`.

6. En Postman, crea una petición **GET** a `/api/v1` sobre la dirección real del servidor, sin autorización, y pulsa **Send**. Con la configuración local de ejemplo sería `http://localhost:8000/api/v1`. Debe responder **200** con `{"nombre":"ArchivumParfums","version":"v1"}`. Consulta también `/up`, `/docs/api`, `/docs/api.json` y `/api/v1/tiendas/archivumparfums/perfumes`. Los dos endpoints de documentación están disponibles fuera de producción.

   Para usar la terminal, abre **otra terminal en esta misma carpeta** y ejecuta:

   ```bash
   curl http://localhost:8000/api/v1
   composer validate --strict
   composer lint
   composer analyse
   composer test
   composer audit --locked
   ```

   En Windows PowerShell, usa `curl.exe` si `curl` es un alias de `Invoke-WebRequest`. La suite comprueba la implementación integrada; la finalización de horarios, disponibilidad, reservas y otros módulos se sigue en sus issues.

### Cambiar dirección o puerto

Las peticiones de la [colección de Postman](tests/Postman/README.md) usan `{{base_url}}`; cambia esa variable una sola vez para apuntar a otra instalación. Las direcciones de los ejemplos cURL también deben sustituirse si tu servidor tiene otra dirección.

El host y el puerto del servidor de desarrollo se eligen al iniciarlo. Por ejemplo:

```bash
php artisan serve --host=localhost --port=8080 --no-reload
```

En ese caso configura `APP_URL=http://localhost:8080` en `.env` y `base_url=http://localhost:8080` en Postman. `APP_URL` no cambia por sí solo el puerto donde escucha Artisan; se utiliza, entre otras cosas, para generar las URL de los archivos públicos. Si Postman corre en otra computadora, su `base_url` debe ser la dirección accesible del servidor, no `localhost` del cliente. En un alojamiento con dominio usa su URL pública; el servidor debe estar configurado para recibir esas peticiones.

`DB_HOST` y `DB_PORT` son la conexión privada a PostgreSQL y no tienen por qué coincidir con la dirección HTTP. No hay IP del equipo de un integrante requerida en el código del producto. Las rutas del contrato OpenAPI son relativas y la paginación genera enlaces para la petición recibida.

La aplicación se conecta con `archivum_app`, que no puede cambiar el esquema; las migraciones corren con `archivum_owner` a través de la conexión `pgsql_admin`. Por eso `php artisan migrate` sin `--database=pgsql_admin` falla con `Insufficient privilege` en cuanto hay una tabla que crear o cambiar. El motivo está en [docs/database.md](../docs/database.md).

Las tablas de una tienda tienen seguridad a nivel de fila forzada: `archivum_app` solo ve y escribe las filas de la tienda fijada en la transacción, y `archivum_owner` tampoco puede escribirlas sin fijarla. `archivum_owner` sí lee todas las filas de `members` y `customers`, por la política `<tabla>_definer_read`, que existe para las funciones `SECURITY DEFINER` que buscan la tienda de una cuenta antes de fijarla. `archivum_app` no es dueño de las tablas ni tiene `BYPASSRLS`, y nunca se le debe otorgar. Para revisar a mano los clientes de la tienda de demostración ArchivumParfums en `psql`, conectado como `archivum_app`:

```sql
BEGIN;
SELECT set_config('app.business_id', '0192f0c4-0000-7000-8000-000000000001', true);
SELECT id, user_id, created_at FROM customers;
COMMIT;
```

## Comandos

| Comando | Qué hace |
|---|---|
| `php artisan archivum:install` | Prepara el entorno local paso a paso. Lo ejecuta `composer install`; a mano solo hace falta para escribir la contraseña de `postgres` en Windows. |
| `composer run dev` | Levanta el servidor local de la API. El worker de colas se inicia en otra terminal. |
| `composer test` | Ejecuta las pruebas de Pest contra la base `archivum_hexagonal_testing`. |
| `composer lint` | Verifica el estilo con Laravel Pint, sin modificar archivos. |
| `composer format` | Corrige el estilo. |
| `composer analyse` | Análisis estático con Larastan en nivel 8. |
| `composer validate --strict` | Verifica que el manifiesto y el archivo de bloqueo de Composer sean coherentes. |
| `composer openapi` | Regenera el contrato versionado `openapi/v1.json` con Scramble. |
| `composer audit --locked` | Revisa vulnerabilidades conocidas de las dependencias del archivo de bloqueo, con todas las severidades. |
| `php artisan config:clear` | Limpia la configuración cacheada después de editar `.env`; reinicia también el servidor HTTP. |
| `php artisan storage:link` | Hace accesibles los logos y fotos guardados en el disco público. Se ejecuta una vez por instalación. |
| `php artisan migrate --database=pgsql_admin` | Aplica migraciones pendientes con el rol dueño del esquema, sin volver a sembrar. |
| `php artisan route:list --path=api --except-vendor` | Muestra las rutas realmente cargadas de la API. Añade `-vv` para consultar sus middleware. |
| `php artisan queue:work` | Corre el worker de la cola en desarrollo, en otra terminal: aplica los avisos de las pasarelas, envía los reembolsos y vence los pedidos sin pagar y los paquetes de decants. En producción lo supervisa el servicio `archivum-worker` de systemd (#21, `docs/deployment.md`). |
| `php artisan queue:failed` | Lista los trabajos que agotaron sus intentos; `php artisan queue:retry all` los vuelve a encolar. |
| `php artisan schedule:work` | Ejecuta las tareas programadas en desarrollo; en producción se usa `schedule:run` desde cron, cada minuto. |
| `php artisan archivum:reconcile-payments` | Consulta a la pasarela los pagos pendientes de todas las tiendas que ya esperaron su aviso (#96), los pagos que el vencimiento de su pedido o de su paquete cerró en las últimas 24 horas, por si la pasarela los cobró igual (#192), y los reembolsos que la pasarela aceptó y siguen pendientes (#97), y aplica su estado real. Corre sola cada cinco minutos y, con `--pending`, que revisa solo los pagos pendientes, cada minuto. |
| `php artisan archivum:create-business` | Da de alta una tienda y la cuenta de su dueño. Ver [Dar de alta una tienda](#dar-de-alta-una-tienda). |
| `php artisan archivum:create-platform-admin` | Abre la cuenta que administra la plataforma: lista las tiendas y registra una nueva desde la API. Ver [Administrar las tiendas de la plataforma](#administrar-las-tiendas-de-la-plataforma). |

Antes de abrir un pull request deben pasar `composer validate --strict`, `composer lint`, `composer analyse` y `composer test`. La auditoría completa se ejecuta con `composer audit --locked`; CI ejecuta `composer audit --locked --ignore-severity=low --ignore-severity=medium` después de las pruebas, por lo que una ejecución local completa puede informar avisos adicionales.

Si cambió un endpoint, regenera el contrato, revisa el diff y versiona el JSON en el mismo PR:

```bash
composer openapi
git diff -- openapi/v1.json
```

Para comprobar que el contrato versionado ya coincide con el generador, usa `git diff --exit-code -- openapi/v1.json` después de exportarlo. Un diff requiere revisar y actualizar el contrato; no significa que se haya ejecutado el comportamiento HTTP.

El check `Web` regenera los tipos del cliente con el contrato propuesto y ejecuta sus pruebas y su compilación. Para actualizar el contrato de la SPA, sigue los pasos del [README de Web](https://github.com/JAguilar4k/ArchivumParfums-Web#tipos-de-la-api) con el SHA del backend que lo publica.

Los avisos de las pasarelas se procesan en la cola (#95): con `QUEUE_CONNECTION=database`, el worker local corre en otra terminal con `php artisan queue:work`, y cada aviso guardado espera en la tabla `jobs` hasta que el worker lo aplica. La cola escribe cada trabajo cuando se confirma la transacción que lo despachó, y mientras una copia espera no se encola otra con la misma clave, como el mismo aviso o el mismo reembolso (#156). Cada trabajo toma sus reintentos de `config/archivum.php` (cinco intentos, con esperas de 10, 60 y 300 segundos, y la última se repite), y uno que los agota queda en `failed_jobs`, desde donde `php artisan queue:retry` lo vuelve a encolar. Las claves de los trabajos son bloqueos de la caché en `cache_locks`, por la conexión `pgsql_locks`, que usa la misma base y el mismo rol que la aplicación: no hace falta configurar nada más. Los reembolsos también salen por la cola (#97): la cancelación, la línea no disponible y el cobro que llega con el pedido ya cerrado o con el paquete ya vencido solo registran el reembolso y su trabajo, y el worker lo pide a la pasarela. Si PayPal no responde, los reintentos del trabajo lo piden otra vez con el mismo `PayPal-Request-Id`; con ONVO, que no documenta una llave de idempotencia, un reembolso sin respuesta no se reenvía y se revisa en su panel. Cada pedido que espera su pago deja su vencimiento en la cola, disponible a los 30 minutos o a los que fije la tienda (#158): si para entonces nadie lo pagó, el worker lo vence, devuelve los ml de sus decants y a su paquete cada decant canjeado, y cierra su pago pendiente. Cada paquete de decants comprado también deja su vencimiento en la cola, disponible a los 30 minutos o a los que fije la tienda, y al confirmarse su pago deja otro para el fin de su vigencia, meses después (#159): a esa hora, si el paquete sigue sin pagar o activo, el worker lo vence, aunque le queden decants, y si no se pagó cierra su pago pendiente; vencer un paquete nunca lo reembolsa, pero un cobro que la pasarela confirme después de que venció sin pago se devuelve completo (#192). El scheduler usa `php artisan schedule:work` y concilia cada minuto los pagos pendientes cuyo aviso no llegó (#96) y cada cinco minutos los reembolsos que la pasarela todavía procesa (#97). Son procesos separados de `composer run dev`. El cobro y su consulta desde la API no necesitan el worker. En local, sin dirección pública, los avisos no llegan: ahí confirma los pagos la conciliación. Los recordatorios y websockets siguen pendientes.

## Pruebas

Las pruebas usan Pest y se ordenan en tres carpetas de `tests/`:

La base de pruebas es `archivum_hexagonal_testing`, configurada en `phpunit.xml`. Las pruebas de funcionalidad recrean tablas y revierten transacciones allí. Ejecuta la suite en una terminal sin valores heredados de `DB_DATABASE` o `DB_URL` que sustituyan la base de pruebas. Si usaste esas variables para otra ejecución, puedes quitarlas solo de la terminal de verificación:

```powershell
Remove-Item Env:DB_DATABASE, Env:DB_URL, Env:APP_ENV -ErrorAction SilentlyContinue
composer test
```

En Bash, el equivalente para una única ejecución es `env -u DB_DATABASE -u DB_URL -u APP_ENV composer test`. El host, puerto y contraseñas de `.env` deben permitir conectar ambos roles al servidor que contiene la base de pruebas. Estas instrucciones no usan `migrate:fresh` sobre la base de desarrollo.

Si la suite agota la memoria del PHP de consola, puedes ejecutar Pest directamente con un límite temporal de 1 GB, conservando `phpunit.xml` y la base de pruebas:

```bash
php artisan config:clear
php -d memory_limit=1G vendor/bin/pest
```

El ajuste pertenece a ese proceso y no modifica `php.ini`. Poner `-d memory_limit=1G` solo delante de `artisan test` no lo garantiza para Pest, porque Artisan lo inicia en otro proceso PHP.

| Carpeta | Qué prueba | Cómo |
|---|---|---|
| `tests/Unit` | El dominio y los casos de uso | Sin arrancar Laravel, con los repositorios en memoria de `tests/Support`. Una prueba de arquitectura falla si un archivo de esta carpeta importa Laravel o código de infraestructura. |
| `tests/Feature` | Los endpoints y los adaptadores | Contra PostgreSQL con el rol `archivum_app`. `RefreshDatabaseAsOwner` migra con `archivum_owner` y envuelve cada prueba en una transacción que se deshace al terminar. |
| `tests/Architecture` | Las reglas de la arquitectura | Con `arch()` de Pest y leyendo los archivos del proyecto. |

Ayudas para las pruebas de `tests/Feature`:

- `actingAsOwner()`, `actingAsStaff()` y `actingAsCustomer()` crean una tienda con su dueño, un colaborador y un cliente (`StaffedBusiness`, con las fábricas de miembros y clientes), inician sesión como esa persona con `Sanctum::actingAs()` y devuelven la tienda. Si reciben una tienda, la reutilizan. `actingAsRole('dueno')` hace lo mismo con el nombre del rol que usa la API; con `visitante` no inicia sesión.
- `DemoAccounts::seed()` siembra los datos de demostración y `DemoAccounts::signIn($correo)` ingresa por `POST /api/v1/sesiones`, como lo hace un cliente de la API, y devuelve el encabezado `Authorization`. Sirve a las pruebas que necesitan un token real, como las de `GET /api/v1/cuenta` en `tests/Feature/Accounts/Sessions/CurrentAccountTest.php`.
- La matriz de permisos de la sección 9 de la especificación (#105) vive en `tests/Datasets/PermissionMatrix.php`: un dataset por fila con cada endpoint, su cuerpo y la respuesta de cada rol del dataset `roles` (dueño, colaborador, cliente y visitante), sobre los datos de los seeders y un pedido de Mariana en ArchivumParfums (`tests/Support/Security/MatrixResources.php`). `tests/Feature/PermissionMatrixTest.php` entra con tokens reales de `POST /api/v1/sesiones` y comprueba el 403 `prohibido` del rol sin permiso y el 401 `no-autenticado` del visitante, sin escribir ninguna fila. También comprueba el 404 `no-encontrado` del dueño de Esencias del Norte, o de una clienta suya en `/cuenta/...`, sobre cada recurso de ArchivumParfums, y el 422 `datos-invalidos` en el campo cuando el cuerpo trae un identificador de otra tienda. La prueba falla si una ruta de `/api/v1/panel` o de `/api/v1/cuenta` no está en ninguna fila, así que cada endpoint nuevo suma su fila. Las filas de citas, reportes y el recomendador quedan como `todo` hasta que existan sus endpoints.
- Los datasets de `tests/Datasets` recorren los roles de la sección 9 (`roles`), los mismos más quien administra la plataforma para la matriz de permisos (`roles of the matrix`) y el personal de otra tienda (`staff of another business`).
- Las pruebas usan la cola `sync` y la caché `array`. Las que necesitan las de producción ponen `queue.default` o `cache.default` en `database` y corren cada trabajo con `queue:work --once`, como el worker. Los bloqueos de `cache_locks` se confirman fuera de la transacción de la prueba, por su propia conexión, así que esas pruebas los borran al terminar. `RecordingJob`, de `tests/Support/Shared`, es un trabajo de una tienda que anota lo que ve en cada intento (#156).
- `inParallel($tablas, $operacion1, $operacion2)` ejecuta cada operación en su propio proceso, con su propia conexión y fuera de la transacción de la prueba, todas en el mismo instante, y devuelve sus resultados en orden. Lo que las operaciones comparten se inserta antes con `DB::connection('pgsql_admin')`, y las tablas de `$tablas` se vacían al terminar la prueba. Cada operación se escribe en su propia línea y no usa `$this`. `audit_logs` no va en `$tablas`, porque nadie puede vaciarla ni cambiarla: sus entradas nombran la tienda que creó la prueba y desaparecen cuando la siguiente corrida recrea las tablas. Es la ayuda de las pruebas de concurrencia; el ejemplo está en `tests/Feature/Shared/InParallelTest.php`.

Cada prueba que demuestra una regla de la sección 5 de la [especificación](../docs/especificacion.md) la nombra al inicio de su descripción, por ejemplo `it('R14: ...')`, de modo que una búsqueda de `R14:` en `tests/` encuentra sus pruebas. `tests/Architecture/BusinessRulesTest.php` falla si una regla no aparece en ninguna prueba ni en la lista de pendientes `tests/Architecture/pending-rules.php`, o si sigue en esa lista cuando una prueba ya la nombra. El issue que prueba una regla la quita de la lista en el mismo pull request.

## Dar de alta una tienda

Una tienda se da de alta desde la consola o, con la cuenta que administra la plataforma, desde la API ([siguiente sección](#administrar-las-tiendas-de-la-plataforma)). Un solo comando crea la tienda, con los ajustes por defecto de la sección 10 de la [especificación](../docs/especificacion.md#10-valores-por-defecto), y la cuenta de su dueño; si alguno de los dos pasos falla, no queda ninguno.

```bash
php artisan archivum:create-business "ArchivumParfums" archivumparfums "Valeria Solano Ruiz" duena@archivumparfums.test
```

| Parámetro | Qué es |
|---|---|
| `name` | Nombre de la tienda, de 100 caracteres como máximo. |
| `slug` | Identificador de la tienda en las direcciones públicas: minúsculas, dígitos y guiones. No puede repetirse. |
| `owner-name` | Nombre del dueño. |
| `owner-email` | Correo del dueño, con el que ingresa. No puede pertenecer a otra cuenta. |
| `--password=` | Contraseña del dueño, de 8 caracteres como mínimo. Si se omite, el comando la pide sin mostrarla; si el terminal no puede ocultar la entrada, el comando falla y debe usarse `--password`. |

El comando pide cada parámetro que falte. Devuelve 0 si da de alta la tienda y 1 si rechaza algún dato, con el motivo en pantalla. Sin `--password` y sin terminal interactiva rechaza la contraseña. Una contraseña escrita en `--password` queda en el historial del terminal; para uso manual conviene dejar que el comando la pida.

## Administrar las tiendas de la plataforma

La cuenta que administra la plataforma (#347), la cuenta `dev`, lista las tiendas y registra una nueva con su dueño sin entrar al servidor. No pertenece a ninguna tienda: no ve su catálogo, sus pedidos, sus citas ni sus clientes, y recibe 403 en el panel y en las rutas del cliente.

Se abre de una de dos formas, y su contraseña nunca entra al repositorio:

- En desarrollo, escribe `ARCHIVUM_PLATFORM_ADMIN_EMAIL` y `ARCHIVUM_PLATFORM_ADMIN_PASSWORD` en `.env` y ejecuta `php artisan db:seed` (o solo `php artisan db:seed --class=PlatformAdminSeeder`). Sin contraseña, el sembrador no abre nada; si se repite, actualiza la contraseña.
- En cualquier servidor, con el comando, que pide la contraseña sin mostrarla:

```bash
php artisan archivum:create-platform-admin "Equipo de desarrollo" dev@archivumparfums.test
```

El comando rechaza un correo que ya tenga cuenta, así que una persona del personal o un cliente nunca pasa a administrar la plataforma por error. Con esa cuenta, `POST /api/v1/sesiones` entrega un token con la sola habilidad `platform:businesses`, y `GET /api/v1/cuenta` responde `rol: "administrador_plataforma"` y `tienda: null`.

| Método | Ruta | Qué hace |
|---|---|---|
| GET | `/api/v1/plataforma/tiendas` | Lista las tiendas por nombre: `id`, `nombre`, `slug` y `zona_horaria`. |
| POST | `/api/v1/plataforma/tiendas` | Registra la tienda con los ajustes por defecto y su dueño, igual que `archivum:create-business`. Recibe `nombre`, `slug`, `nombre_dueno`, `correo_dueno` y `contrasena_dueno`, y opcionalmente `zona_horaria`, `lugar_cita` y `dueno_atiende_citas`. Responde 201; un slug o un correo ya usados responden 422 en su campo. |

Cada tienda registrada deja la entrada `business.registered` en su bitácora de auditoría, con la cuenta que la registró como autora. En el cliente [Web](https://github.com/JAguilar4k/ArchivumParfums-Web), la cuenta llega a "Tiendas de la plataforma" (`/plataforma/tiendas`) al iniciar sesión.

## Endpoints

| Método | Ruta | Quién | Descripción |
|---|---|---|---|
| GET | `/` | Cualquiera | Redirección temporal (302) a `/api/v1`, para que abrir el servidor en el navegador no dé 404. |
| GET | `/up` | Cualquiera | Estado de la aplicación, fuera del prefijo `/api/v1`. |
| GET | `/api/v1` | Cualquiera | Nombre y versión de la API. |
| POST | `/api/v1/cuentas` | Cualquiera | Registra una cuenta de cliente con `nombre`, `correo`, `contrasena` y `acepta_privacidad: true`; responde 201 con `Location` hacia `/api/v1/cuenta` y los datos públicos de la cuenta, sin iniciar sesión. |
| POST | `/api/v1/sesiones` | Cualquiera | Ingresa con `correo`, `contrasena` y el nombre del `dispositivo` y devuelve un token Bearer. |
| DELETE | `/api/v1/sesiones/actual` | Con token | Cierra la sesión: revoca solo el token de la petición y responde 204. |
| POST | `/api/v1/sesiones/actual/renovacion` | Con token vigente | Cambia el token de la petición por uno nuevo con su `vence_en` y revoca el anterior; responde 201. |
| GET | `/api/v1/cuenta` | Con token | Nombre, correo y rol de la cuenta (`dueno`, `colaborador` o `cliente`) y, para el personal, su tienda. |
| GET | `/api/v1/panel/tienda` | Dueño | Perfil y ajustes de la tienda de la sesión: nombre, slug, lugar de la cita, zona horaria y ajustes. |
| PATCH | `/api/v1/panel/tienda` | Dueño | Cambia solo los campos enviados del perfil y de los ajustes. El slug no cambia. |
| POST | `/api/v1/panel/tienda/logo` | Dueño | Sube el logo mediante `multipart/form-data`. |
| PUT | `/api/v1/cuenta/contrasena` | Cualquier rol | Cambia la contraseña con `contrasena_actual` y `contrasena_nueva`. Responde 204 y cierra las demás sesiones de la cuenta. |
| POST | `/api/v1/recuperaciones-de-contrasena` | Cualquiera | Con `correo`, responde 202 con el mismo cuerpo exista o no la cuenta; solo si existe envía el enlace en cola. |
| POST | `/api/v1/recuperaciones-de-contrasena/confirmacion` | Cualquiera | Con `correo`, `token` y `contrasena_nueva`, responde 204 y cierra todas las sesiones. Un token vencido, usado o de otro correo responde 422 en `token`. |
| GET | `/api/v1/panel/personal` | Dueño | Personal de la tienda de la sesión con su rol, si atiende citas y si está activo. |
| POST | `/api/v1/panel/personal` | Dueño | Agrega a una persona con `nombre`, `correo`, `contrasena` inicial, `rol` (`dueno` o `colaborador`) y `atiende_citas`. Responde 201 con `Location`; un correo ya registrado responde 422 en `correo`. |
| GET | `/api/v1/panel/personal/{persona}` | Dueño | Una persona de la tienda; la de otra tienda responde 404. |
| PATCH | `/api/v1/panel/personal/{persona}` | Dueño | Cambia `nombre`, `rol`, `atiende_citas` y `activo`. Cambiar el rol o desactivar revoca sus tokens; quitar al último dueño activo responde 409 `conflicto`. |
| GET | `/api/v1/panel/perfumes` | Dueño | Lista perfumes de su tienda, incluidos los inactivos, con búsqueda por marca/nombre y paginación. |
| POST | `/api/v1/panel/perfumes` | Dueño | Crea un perfume con sus notas y etiquetas. |
| GET | `/api/v1/panel/perfumes/{perfume}` | Dueño | Consulta un perfume de su tienda. |
| PATCH | `/api/v1/panel/perfumes/{perfume}` | Dueño | Edita los campos enviados; `activo=false` lo desactiva. |
| POST | `/api/v1/panel/perfumes/{perfume}/foto` | Dueño | Sube la foto mediante `multipart/form-data`. |
| GET | `/api/v1/panel/perfumes/{perfume}/presentaciones` | Dueño | Lista las presentaciones de ese perfume. |
| POST | `/api/v1/panel/perfumes/{perfume}/presentaciones` | Dueño | Crea una presentación con volumen y precio. |
| PATCH | `/api/v1/panel/perfumes/{perfume}/presentaciones/{presentacion}` | Dueño | Edita la presentación o cambia su estado activo. |
| GET | `/api/v1/panel/servicios` | Dueño | Lista los servicios de su tienda, activos e inactivos, ordenados por nombre. |
| POST | `/api/v1/panel/servicios` | Dueño | Crea un servicio con su duración, precio, margen entre citas y máximo de perfumes. |
| GET | `/api/v1/panel/servicios/{servicio}` | Dueño | Consulta un servicio de su tienda. |
| PATCH | `/api/v1/panel/servicios/{servicio}` | Dueño | Edita los campos enviados; `activo=false` lo desactiva y `activo=true` lo reactiva, sin borrarlo. |

| GET | `/api/v1/tiendas/{tienda}` | Cualquiera | Perfil público de la tienda identificada por su slug. |
| GET | `/api/v1/tiendas/{tienda}/perfumes` | Cualquiera | Vitrina pública de perfumes activos, con búsqueda, filtros y paginación. |
| GET | `/api/v1/tiendas/{tienda}/perfumes/{perfume}` | Cualquiera | Detalle público del perfume activo con sus presentaciones activas. |
| POST | `/api/v1/tiendas/{tienda}/recomendaciones` | Cualquiera | Recomienda hasta 5 perfumes de la vitrina para lo que describe el cliente, con la IA o, si falla, por reglas; `origen` dice cuál respondió. |
| GET | `/api/v1/panel/botellas` | Dueño | Lista botellas de decants de su tienda. |
| POST | `/api/v1/panel/botellas` | Dueño | Registra una botella abierta de una presentación. |
| GET | `/api/v1/panel/botellas/{botella}` | Dueño | Consulta los ml y el estado de una botella. |
| PATCH | `/api/v1/panel/botellas/{botella}` | Dueño | Edita los datos permitidos de una botella. |
| GET | `/api/v1/panel/botellas/{botella}/movimientos` | Dueño | Historial inmutable de reservas, consumo, liberación y ajustes; `canjeado` marca los movimientos de un decant pagado con un paquete. |
| POST | `/api/v1/panel/botellas/{botella}/ajustes` | Dueño | Ajusta ml con motivo, respetando lo reservado y el bloqueo de botellas vacías. |
| GET | `/api/v1/panel/paquetes` | Dueño | Lista las ofertas de paquetes de decants de su tienda, a la venta o no, por nombre. |
| POST | `/api/v1/panel/paquetes` | Dueño | Define una oferta con `nombre`, `cantidad_decants`, `ml_por_decant`, `precio`, `vigencia_dias` y, opcional, `precio_maximo_por_ml`. Los ml deben ser uno de los tamaños de decant de la tienda; si no, responde 422 en `ml_por_decant`. Responde 201 con `Location`. |
| PATCH | `/api/v1/panel/paquetes/{paquete}` | Dueño | Edita los campos enviados; `activo=false` la saca de la venta sin borrarla y `precio_maximo_por_ml: null` le quita el tope. Los paquetes ya comprados conservan sus decants, sus ml y su tope. |
| GET | `/api/v1/panel/paquetes-vendidos` | Dueño | Lista los paquetes vendidos en su tienda, del más reciente al más antiguo, con el nombre del cliente (sin correo ni teléfono), la oferta, los decants totales y restantes, los ml por decant, el `estado` y `vence_en`. Se pagina con `pagina` y `por_pagina` (20 por defecto, hasta 100) y se filtra con `estado`: `pendiente_de_pago`, `activo`, `agotado` o `vencido`. El estado es el de ese momento: un paquete activo o sin pagar cuyo plazo pasó ya sale `vencido`, aunque la cola todavía no lo haya vencido. |
| GET | `/api/v1/tiendas/{tienda}/paquetes` | Cualquiera | Paquetes de decants a la venta en la tienda, con sus decants, ml por decant, precio, vigencia y tope. |
| POST | `/api/v1/tiendas/{tienda}/paquetes/{paquete}/compra` | Cliente | Compra un paquete de una oferta a la venta y empieza su pago completo con `medio`, `tarjeta` o `sinpe_movil` (por defecto, `tarjeta`); el monto es el precio de la oferta guardada y se ignora el que envíe el navegador. Si la cuenta todavía no es cliente de la tienda, queda registrada. Responde 201 con el paquete `pendiente_de_pago` y su `pago` con `url_pago`, o 202 con `Retry-After` si todavía no se sabe si la pasarela creó el cobro. Con el encabezado opcional `Idempotency-Key`, repetir la compra con la misma llave responde 200 con el mismo paquete y su pago, sin un segundo cobro; la misma llave para otra oferta responde 409. El paquete se activa solo con el pago confirmado por el aviso o la conciliación. |
| POST | `/api/v1/tiendas/{tienda}/pedidos` | Cliente | Crea un pedido con precios y depósito calculados por el servidor. Una línea de decant con `paquete_id` se paga con un paquete activo del cliente en esa tienda: descuenta un decant, reserva sus ml y no se cobra. Un paquete ajeno, otros ml o una presentación sobre el tope responden 422 en el campo de esa línea; un paquete pendiente de pago, vencido o agotado responde 409 y no guarda nada. |
| GET | `/api/v1/cuenta/paquetes-comprados` | Cliente | Lista sus paquetes de todas las tiendas, del más reciente al más antiguo, con la `tienda` (y su slug), la `oferta`, los decants totales y restantes, los ml por decant, el `estado` y `vence_en` (el plazo del pago mientras espera su pago; luego, el fin de su vigencia). Un paquete `vencido` o `agotado` no se puede usar: un pedido que lo use responde 409. Como en el panel, un paquete cuyo plazo pasó ya sale `vencido`. |
| GET | `/api/v1/cuenta/pedidos` | Cliente | Lista sus pedidos, también si pertenece a varias tiendas. |
| GET | `/api/v1/cuenta/pedidos/{pedido}` | Cliente propietario | Consulta el pedido y sus importes. |
| POST | `/api/v1/cuenta/pedidos/{pedido}/cancelacion` | Cliente propietario | Cancela cuando las reglas lo permiten, devuelve a su paquete los decants canjeados, registra los reembolsos pendientes y deja su envío en la cola. |
| GET | `/api/v1/panel/pedidos` | Dueño | Lista pedidos de su tienda. |
| GET | `/api/v1/panel/pedidos/{pedido}` | Dueño | Consulta un pedido de su tienda. |
| POST | `/api/v1/panel/pedidos/{pedido}/preparacion` | Dueño | Consume los ml reservados al preparar los decants. |
| POST | `/api/v1/panel/pedidos/{pedido}/listo` | Dueño | Marca listo un pedido con todas las líneas disponibles preparadas o recibidas. |
| POST | `/api/v1/panel/pedidos/{pedido}/entrega` | Dueño | Entrega un pedido listo y pagado, sin reembolsos sin resolver. |
| POST | `/api/v1/panel/pedidos/{pedido}/lineas/{linea}/no-disponible` | Dueño | Marca una botella encargada como no disponible y calcula la devolución correspondiente. |
| POST | `/api/v1/cuenta/pedidos/{pedido}/pagos` | Cliente propietario | Inicia el cobro calculado o devuelve su intento pendiente existente. |
| GET | `/api/v1/cuenta/pagos/{pago}` | Cliente propietario | Lee el pago guardado, sin consultar al proveedor ni cambiarlo; mientras siga `pendiente`, el cliente muestra "procesando". Lo confirman el aviso o la conciliación. |
| POST | `/api/v1/panel/pedidos/{pedido}/pagos-manuales` | Dueño | Registra el saldo que el cliente pagó en la entrega por SINPE o en efectivo, con `metodo`, `monto` y `referencia`; el pago queda confirmado y el saldo baja en la misma transacción, sin pasar por la pasarela. |
| POST | `/api/v1/panel/pedidos/{pedido}/reembolsos` | Dueño | Lista los reembolsos del pedido con su pago, línea, monto y estado, y vuelve a encolar los que nunca salieron hacia la pasarela. `consulta_pendiente` marca los que salieron sin respuesta de la pasarela. |
| POST | `/api/v1/webhooks/onvo` | ONVO Pay | Recibe un aviso firmado en `X-Onvo-Signature`, guarda solo la primera llegada de cada evento y responde de inmediato `recibido`, o `repetido` sin cambiar nada. En la cola, el worker consulta al proveedor y confirma el pago y su pedido, o activa su paquete de decants, o deja el aviso con su error. Un origen no verificado responde 401. |
| POST | `/api/v1/webhooks/paypal` | PayPal | Recibe un aviso cuya firma verifica la API de PayPal y lo guarda y procesa igual que el de ONVO; en la cola, la orden aprobada se captura y el pago se confirma con la captura completada. Un origen no verificado responde 401. |
| GET | `/docs/api` | Desarrollo local | Documentación interactiva de Scramble; el gate la deniega en producción. |
| GET | `/docs/api.json` | Desarrollo local | Contrato OpenAPI generado de las rutas. |

Las rutas sin versión, como `/api`, responden 404: toda ruta de la API lleva el prefijo `/api/v1`.

Cada pull request que agrega un endpoint agrega su fila a esta tabla. La lista prevista está en la sección 8 de la [especificación](../docs/especificacion.md#8-api-inicial). Las rutas de servicios, horarios, disponibilidad y reservas de citas siguen pendientes de integración y no forman parte de esta tabla de rutas disponibles.

## Recorrido básico en Postman

La colección y el entorno se incluyen en [`tests/Postman/`](tests/Postman/README.md), con 35 peticiones ordenadas, datos ficticios y captura de variables desde las respuestas. Al clonar el repositorio, importa ambos JSON y ajusta `base_url` a la dirección real de tu API. La carpeta contiene las instrucciones y el alcance; las pruebas HTTP no añaden dependencias a las capas del producto.

Para los pagos de Investigación 1 hay [dos colecciones adicionales y sus entornos](tests/Postman/README.md#investigación-1-archivos-y-nombres-del-recorrido): ONVO con 24 peticiones y PayPal con 21. Con sesión preparan el recorrido, capturan referencias y comprueban el resultado después del checkout manual del navegador y de la conciliación (#96). Sin cuenta, el mismo README explica cómo enviar las peticiones y copiar las referencias a mano, como en Avance 1.

Realiza este recorrido con las cuentas ficticias de una instalación local. Configura **Accept: application/json**. En los POST y PATCH con JSON, usa **Body → raw → JSON**; en archivos, usa **Body → form-data** y deja que Postman genere `Content-Type` con su boundary.

1. Envía `GET /api/v1/tiendas/archivumparfums/perfumes` sin autorización. Debe responder 200.
2. Envía `POST /api/v1/sesiones` con este cuerpo, usando la contraseña de `ARCHIVUM_DEMO_PASSWORD` de tu instalación:

   ```json
   {
     "correo": "duena@archivumparfums.test",
     "contrasena": "demo-archivum",
     "dispositivo": "Postman local"
   }
   ```

3. La respuesta 201 contiene `data.token`. Cópialo completo, sin las comillas, en **Authorization → Bearer Token**. Envía `GET /api/v1/cuenta` y confirma el correo, el rol `dueno` y la tienda. El token HTTP se obtiene del login; la contraseña del rol SQL se utiliza únicamente para conectar PostgreSQL.
4. Con ese token, envía `POST /api/v1/panel/perfumes` con datos ficticios:

   ```json
   {
     "marca": "Laboratorio local",
     "nombre": "Ensayo de catálogo",
     "familia": "Amaderada",
     "descripcion": "Perfume ficticio para la demostración",
     "activo": true
   }
   ```

5. Conserva `data.id` de la respuesta 201. Sustituye `{perfume}` en `POST /api/v1/panel/perfumes/{perfume}/presentaciones` y envía `{"ml":50,"precio_manual":9000}`. Debe crear una presentación con 201. Son 9000 colones enteros.
6. Sin autorización, consulta `GET /api/v1/tiendas/archivumparfums/perfumes/{perfume}`. El mismo UUID bajo `esencias-del-norte` debe recibir 404. La prueba usa un recurso cuya existencia acabas de confirmar.
7. Ingresa como `asesor@archivumparfums.test` en una petición separada. Confirma su identidad con `GET /api/v1/cuenta` y su token; `GET /api/v1/panel/tienda` debe devolver 403. Un 401 indica un problema de token, no una comprobación correcta del permiso por rol.
8. Con el token de la dueña, envía `DELETE /api/v1/sesiones/actual`. Responde 204 sin cuerpo. Reutiliza **ese mismo token** en `GET /api/v1/cuenta`: ahora debe recibir 401.

Las validaciones fallidas deben responder 422 con `errores`, y los errores usan `application/problem+json`, `type`, `title`, `status`, `detail` e `instance`, correlacionado con `X-Request-Id`. La tienda del panel se toma de la sesión, por lo que cambiar `business_id` en un cuerpo no cambia su alcance. Verifica los dos dueños y las operaciones prohibidas cuando pruebes aislamiento privado; el recorrido público anterior no sustituye esa comprobación.

Para probar fotos, añade `foto` como archivo en el POST de foto; para el logo, el campo es `logo`. Envía una imagen ficticia del tipo y tamaño admitidos por el contrato y abre la URL devuelta. Ese segundo paso comprueba el enlace público y `APP_URL`, además de la respuesta de subida. PHP necesita una carpeta temporal existente y escribible; si informa `unable to create a temporary file`, revisa `upload_tmp_dir` en el PHP que atiende HTTP y utiliza el comando de arranque documentado con `--no-reload`.

### Fotos de perfumes en Cloudflare R2

Cree un bucket para las fotos y un token de API de R2 con permiso de lectura y escritura de objetos limitado a ese bucket. Configure las cinco variables de R2 en el archivo `.env` de la API. [Tokens de R2](https://developers.cloudflare.com/r2/api/tokens/)

Para servir las fotos, configure `R2_PUBLIC_URL` con el origen HTTPS de un dominio personalizado del bucket con Transformaciones de imágenes habilitadas, o de un Worker con acceso al bucket privado. `R2_IMAGE_VARIANTS` indica cuál de los dos sirve las variantes: `cloudflare` (el valor por defecto) para el dominio personalizado o `worker` para el Worker, sea en `workers.dev` o en un dominio propio. El Worker debe servir originales en `/perfumes/{archivo}` y variantes en `/imagenes/{ancho}/perfumes/{archivo}`. [Transformaciones de imágenes](https://developers.cloudflare.com/images/optimization/transformations/overview/) · [Acceso a R2 desde un Worker](https://developers.cloudflare.com/r2/api/workers/workers-api-reference/)

El Worker de [entrega de fotos](deploy/cloudflare/archivum-fotos.mjs) usa el binding `CATALOG_PHOTOS` para el bucket y el binding `IMAGES` para las variantes de 320, 640 y 960 píxeles. Si se agota la cuota de transformaciones del plan Free, la ruta de la variante redirige al original. El Worker sirve cualquier foto bajo `perfumes/`: una foto que no deba verse se elimina del bucket. La caché de Cloudflare guarda cada foto hasta una hora, así que una foto borrada puede verse ese tiempo. [Binding de Images](https://developers.cloudflare.com/images/optimization/binding/) · [Cuota de Images Free](https://developers.cloudflare.com/images/pricing/)

Cambie los anchos juntos en `config/files.php` (`r2_image_widths`) y `deploy/cloudflare/wrangler.jsonc` (`vars.IMAGE_WIDTHS`) y ejecute `node --test deploy/cloudflare/*.test.mjs` y `php vendor/bin/pest tests/Feature/PhotoWorkerConfigurationTest.php` desde la carpeta de la API. Para desplegar, haga que `bucket_name` en `wrangler.jsonc` coincida con `R2_BUCKET` y ejecute `npx wrangler deploy` desde `deploy/cloudflare`.

Las subidas de perfumes usan el disco público local cuando la configuración de R2 está incompleta. Los logos y las fotos locales existentes se sirven desde `/storage`. Las fotos subidas a R2 conservan su URL pública, así que mantenga disponible el dominio configurado al subirlas. La vitrina incluye variantes de 320, 640 y 960 píxeles y el navegador elige el tamaño según el espacio disponible.

Las variantes y el archivo original se sirven desde el mismo dominio. Si Cloudflare no puede generar una variante, por ejemplo al alcanzar la cuota mensual del plan gratuito, `onerror=redirect` dirige el navegador a la foto original. [Cuota de Cloudflare Images](https://developers.cloudflare.com/images/pricing/#images-free) · [Redirección al original](https://developers.cloudflare.com/images/optimization/features/#onerror)

Los ejemplos cURL de la sección siguiente usan sintaxis Bash para continuar líneas; en PowerShell puedes crear las mismas solicitudes en Postman o escribir el comando `curl.exe` en una sola línea.

Un visitante crea su cuenta con `POST /api/v1/cuentas` (#101). Solo se piden `nombre` (hasta 120 caracteres), `correo` y `contrasena` (al menos 8 caracteres, `Password::defaults()`), como pide la Ley 8968. La cuenta nueva siempre es de cliente: `rol`, `business_id` o una tienda enviados en el cuerpo se ignoran, no se crea ninguna fila en `members` y tampoco en `customers`, que se crea al operar en una tienda (#62). La respuesta `201` trae el encabezado `Location` hacia `/api/v1/cuenta` y los mismos datos públicos que `GET /api/v1/cuenta`, nunca la contraseña, su hash ni un token: el registro no inicia sesión y el cliente llama después a `POST /api/v1/sesiones`. Un correo ya registrado, aunque cambien las mayúsculas, responde 422 `datos-invalidos` con el error en `errores.correo`; si dos registros simultáneos usan el mismo correo, la llave única de `users.email` deja pasar uno y el otro recibe ese mismo 422, nunca un 500. El límite por IP llega con #108.

```bash
curl -X POST http://localhost:8000/api/v1/cuentas \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"nombre": "Cliente Ficticia", "correo": "cliente.ficticia@clientes.test", "contrasena": "<una contraseña de 8 o más caracteres>"}'
```

El token de `POST /api/v1/sesiones` se muestra una sola vez y se envía en cada petición en el encabezado `Authorization: Bearer <token>`; cada ingreso crea un token nuevo con el nombre de su dispositivo, así cada sesión se distingue de las demás, y `DELETE /api/v1/sesiones/actual` borra solo el token de la petición, sin cerrar las demás sesiones de la cuenta. Un correo inexistente y una contraseña incorrecta reciben la misma respuesta 401 `credenciales-invalidas`, sin indicar cuál dato falló, como en el proyecto guía. Los campos ausentes o mal formados responden 422 `datos-invalidos` con sus errores de validación. Sin token, o con uno inválido, las rutas protegidas responden 401 `no-autenticado`. Para ingresar con una cuenta de los [datos de demostración](#datos-de-demostración):

```bash
curl -X POST http://localhost:8000/api/v1/sesiones \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"correo": "duena@archivumparfums.test", "contrasena": "<ARCHIVUM_DEMO_PASSWORD>", "dispositivo": "Computadora"}'
```

La respuesta `201` trae el token en `data.token` y su vencimiento en `data.vence_en`. Con él se consulta la cuenta que ingresó:

```bash
curl http://localhost:8000/api/v1/cuenta -H 'Accept: application/json' -H 'Authorization: Bearer <token>'
```

Para cerrar esa sesión se envía el mismo token; la respuesta es `204` y las demás sesiones de la cuenta siguen abiertas:

```bash
curl -X DELETE http://localhost:8000/api/v1/sesiones/actual -H 'Accept: application/json' -H 'Authorization: Bearer <token>'
```

Cada token vence a los minutos de `SANCTUM_EXPIRATION` (10080 por defecto, 7 días, en `sanctum.session_minutes`) y `POST /api/v1/sesiones` lo informa en `vence_en`, en ISO 8601 con el desplazamiento de la zona horaria (#103). Un token vencido responde 401 `no-autenticado` en cualquier ruta protegida. Mientras siga vigente, `POST /api/v1/sesiones/actual/renovacion` lo cambia por uno nuevo para el mismo dispositivo, con su propio `vence_en` y las abilities del rol que la cuenta tiene en ese momento, y responde 201. El token anterior deja de servir: usarlo de nuevo, o renovar con un token vencido o cerrado, responde 401 y hay que ingresar otra vez. `RenewSession` borra el token anterior con un `DELETE` condicionado a que siga vigente y emite el nuevo en la misma transacción, así dos renovaciones simultáneas del mismo token producen un solo token nuevo y la otra recibe 401. Las demás sesiones de la cuenta no cambian. El scheduler ejecuta `sanctum:prune-expired --hours=24` cada día para borrar las filas de los tokens vencidos. Todavía no hay un tiempo máximo de sesión: una sesión que se renueva a tiempo no vence.

```bash
curl -X POST http://localhost:8000/api/v1/sesiones/actual/renovacion -H 'Accept: application/json' -H 'Authorization: Bearer <token>'
```

Cada token lleva solo las abilities del rol de la cuenta (#102). El mapa vive en un solo lugar, el enum `Src\Accounts\Sessions\Domain\ValueObjects\Ability`, y sigue la matriz de la sección 9 de la especificación: el dueño recibe `business:configure`, `catalog:manage`, `appointments:view-all`, `appointments:attendance`, `appointments:book-for-customer`, `orders:manage`, `payments:record`, `packs:manage` y `reports:view`; el colaborador, `appointments:view-own` y `appointments:attendance`; el cliente, `customer:own`. `POST /api/v1/sesiones` fija las abilities al emitir el token, así que cambiar el rol o desactivar a una persona revoca sus tokens (#106) y renovar las recalcula (#103). Cada ruta de `/api/v1/panel`, de `/api/v1/cuenta/...` y de las operaciones autenticadas del cliente bajo `/api/v1/tiendas/{tienda}` declara la que exige con los middleware `abilities` (todas) o `ability` (alguna) de Sanctum, justo después de `auth:sanctum`; un token sin ella recibe 403 `prohibido` antes de que la petición escriba algo. `GET /api/v1/cuenta` y `DELETE /api/v1/sesiones/actual` sirven a los tres roles y las rutas públicas no exigen ability. Que el recurso sea de la cuenta (solo sus citas, solo sus pedidos) lo deciden las policies de #104. `tests/Feature/Accounts/Sessions/RoleAbilitiesTest.php` falla si una de esas rutas no declara ability o declara una que no existe, y `RoleGroupsTest` sigue probando los grupos de los dueños y de los clientes con las abilities.

Las abilities deciden el rol; la propiedad la deciden las policies de cada módulo (#104), en su `Infrastructure` y registradas en su provider: `OrderPolicy` (`view`, `cancel`, `pay` y `manage`), `PaymentPolicy` (`view`) y `AppointmentPolicy` (`view`, `change` y `attend`). El cliente solo alcanza sus citas, sus pedidos y sus pagos, y el dueño todo lo de su tienda; el colaborador no tiene pedidos y solo marca la asistencia de las citas que atiende, salvo que su rol vea toda la agenda. Los middleware `AuthorizeOrder`, `AuthorizePayment` y `AuthorizeAppointment` cargan el `{pedido}`, el `{pago}` o la `{cita}` de la ruta en la tienda de la petición y preguntan a la policy antes del controlador, así que una petición rechazada no escribe nada. Toda negativa usa `Response::denyAsNotFound()`: un recurso de otro cliente, de otra persona del personal o de otra tienda responde 404 `no-encontrado`, igual que uno inexistente. En `/api/v1/cuenta/...`, un recurso de otro cliente ni siquiera resuelve tienda (`fn_customer_resource_business`) y responde 404 antes de llegar a la policy; los listados de la cuenta filtran por el cliente en la consulta. Las policies del paquete comprado y de la entrada de la lista de espera llegan con sus módulos y siguen la misma forma. `tests/Feature/Sales/Orders/OrderPolicyTest.php`, `tests/Feature/Payments/PaymentPolicyTest.php` y `tests/Feature/Scheduling/AppointmentPolicyTest.php` prueban cada policy con el propietario, otro cliente de la misma tienda, un cliente de otra tienda, el colaborador y el dueño de otra tienda.

La tienda de `/api/v1/panel/tienda` siempre es la de la sesión: un `business_id` o un slug en el cuerpo se ignoran. `PATCH` acepta `nombre`, `lugar_cita` (`null` lo deja sin configurar), `zona_horaria` (identificador IANA) y, dentro de `ajustes`, cualquiera de estos campos; los que no se envían conservan su valor:

| Ajuste | Qué define | Por defecto |
|---|---|---|
| `margen_botella` | Margen en colones que se suma al costo del proveedor de cada presentación (R1) | 5000 |
| `tamanos_decant_ml` | Tamaños de decant que se venden, en ml, sin repetir | `[2, 5, 10]` |
| `anticipacion_minima_horas` | Horas mínimas entre la reserva y la cita | 12 |
| `horizonte_reserva_dias` | Días hacia adelante en que se puede reservar; no puede quedar por debajo de la anticipación | 30 |
| `plazo_cambio_cita_horas` | Horas antes de la cita hasta las que se reprograma o cancela | 2 |
| `apartado_lista_espera_horas` | Horas que se aparta un cupo liberado para la lista de espera | 2 |
| `vencimiento_sin_pago_minutos` | Minutos tras los que vence un pedido o paquete sin pagar | 30 |
| `recordatorios_horas` | Horas antes de la cita en que sale cada recordatorio | `[24, 2]` |
| `pasarela_por_defecto` | `onvo` o `paypal` | `onvo` |
| `tipo_cambio_usd` | Colones por dólar para cobrar con PayPal, mayor que cero | `null` |

La base guarda en `businesses.settings` solo los ajustes que difieren de los valores por defecto, así una tienda sigue un cambio posterior de un valor por defecto.

La actualización lee y bloquea la fila de la tienda dentro de una transacción antes de combinar los cambios. Dos peticiones simultáneas que editan ajustes distintos conservan ambos cambios; `UpdateBusinessProfileConcurrencyTest` lo verifica con dos conexiones de PostgreSQL, fuera de una transacción de prueba.

## Datos de demostración

`php artisan db:seed` crea dos tiendas ficticias, solo para desarrollo local y la demostración en clase: `BusinessesSeeder` siembra las tiendas, `StaffSeeder` su personal y `CustomersSeeder` sus clientes, cada tienda en una transacción que la fija. Todas las cuentas usan la contraseña de `ARCHIVUM_DEMO_PASSWORD` en `.env`; sin ella, `db:seed` se detiene sin crear nada. Ejecutarlo otra vez no duplica nada y repone las filas de demostración que falten.

| Tienda | Cuenta | Papel |
|---|---|---|
| ArchivumParfums (`archivumparfums`) | `duena@archivumparfums.test` | Dueña; atiende citas. |
| | `coduena@archivumparfums.test` | Co-dueña; no atiende citas. |
| | `asesor@archivumparfums.test` | Colaborador; atiende citas. |
| | `mariana@clientes.test`, `carlos@clientes.test`, `sofia@clientes.test` | Clientes. |
| Esencias del Norte (`esencias-del-norte`) | `dueno@esenciasdelnorte.test` | Dueño; atiende citas. |
| | `lucia@clientes.test`, `sofia@clientes.test` | Clientes. `sofia@clientes.test` es cliente de las dos tiendas. |

`DecantPackPlansDemoSeeder` deja en cada tienda la oferta inicial de paquetes, «Descubrimiento»: 5 decants de 5 ml por ₡40.000, con 180 días de vigencia y un tope de ₡2.500 por ml. Con ese tope el paquete cubre 3 presentaciones de cada tienda y deja fuera las más caras, como Oud Nocturno y Tabaco Dulce.

Las tiendas tienen identificadores fijos: `0192f0c4-0000-7000-8000-000000000001` es ArchivumParfums y `0192f0c4-0000-7000-8000-000000000002` es Esencias del Norte. La segunda tienda sirve para demostrar el aislamiento entre tiendas: el dueño de cada una pide en el panel un recurso de la otra y recibe 404 `no-encontrado`, la misma respuesta que con un recurso que no existe. Las pruebas de `tests/Feature/Tenancy` comprueban lo mismo en cada endpoint del panel con dos tiendas propias, creadas con las fábricas, así que no dependen de estos datos. Los nombres son inventados, los correos usan el dominio reservado `.test` y los teléfonos son de prueba. Como las contraseñas de los sembradores son conocidas, `db:seed` nunca se ejecuta en producción.

## Variables de entorno

Para Investigación 1, el [recorrido de pagos del README raíz](../README.md#investigación-1-ejecutar-los-cobros) detalla alta sandbox, credenciales, selección de pasarela por tienda, pedidos, tarjetas/SINPE ficticios, consulta de estado y reembolsos. El [informe comparativo](../docs/investigacion-1.md) y el [expediente técnico](../docs/payment-gateways.md) se mantienen separados.

Las guías independientes [Demostración de ONVO](../docs/demostracion-onvo.md) y [Demostración de PayPal](../docs/demostracion-paypal.md) incluyen el recorrido completo en Postman, los resultados esperados y los archivos que se modifican para configurar o ampliar cada pasarela. La colección de Postman existente cubre el recorrido básico; las peticiones adicionales de pagos se crean siguiendo esas guías.

`config/payments.php` lee `ONVO_SECRET_KEY`, `ONVO_PUBLISHABLE_KEY`, `ONVO_WEBHOOK_SECRET`, `PAYPAL_CLIENT_ID`, `PAYPAL_CLIENT_SECRET`, `PAYPAL_WEBHOOK_ID`, `PAYMENTS_RETURN_URL` y `PAYMENTS_CANCEL_URL`. `.env.example` las declara; todas las credenciales quedan vacías. El cobro usa checkout hospedado y se confirma con la consulta del servidor, que piden un aviso verificado o la conciliación (#96); la consulta del cliente solo lee el pago guardado. Para recibir avisos, `ONVO_WEBHOOK_SECRET` lleva el secreto de firma del webhook que muestra el panel de ONVO (empieza por `whsec_`) y `PAYPAL_WEBHOOK_ID` el identificador del webhook registrado en el sandbox de PayPal; vacíos, toda notificación responde 401. La pasarela solo alcanza esas rutas en una dirección pública con HTTPS (#21). PayPal solo admite el host sandbox fijado en configuración. La pasarela y el tipo CRC/USD se eligen en los ajustes existentes de la tienda.

`.env.example` lista todas las variables que lee la aplicación. Las propias del producto:

| Variable | Uso |
|---|---|
| `APP_TIMEZONE` | Zona horaria de la aplicación y de las conexiones de PostgreSQL. Por defecto, `America/Costa_Rica`. |
| `DB_DATABASE` | Base de desarrollo, `archivum_hexagonal`. Las pruebas usan `archivum_hexagonal_testing`, fijada en `phpunit.xml`. |
| `DB_USERNAME`, `DB_PASSWORD` | Rol de la aplicación, `archivum_app`, y su contraseña. Atiende las peticiones y los trabajos de la cola; la conexión `pgsql_locks` lo usa para los bloqueos de la caché (#156). |
| `DB_MAINTENANCE_USERNAME`, `DB_MAINTENANCE_PASSWORD` | Rol de mantenimiento, `archivum_maintenance`, y su contraseña. Solo lee, y lo usa únicamente el barrido de cada minuto (#160); sin contraseña, el barrido no hace nada. |
| `DB_ADMIN_USERNAME`, `DB_ADMIN_PASSWORD` | Rol dueño del esquema, `archivum_owner`, y su contraseña. Lo usa la conexión `pgsql_admin` para migrar. |
| `DB_SSLMODE` | Modo SSL de las conexiones. Por defecto, `prefer`. |
| `ARCHIVUM_DEMO_PASSWORD` | Contraseña de las cuentas de los [datos de demostración](#datos-de-demostración). Se deja vacía fuera del desarrollo local. |
| `R2_ACCESS_KEY_ID` | Identificador de la clave S3 del token de R2. |
| `R2_SECRET_ACCESS_KEY` | Clave secreta S3 del token de R2. |
| `R2_BUCKET` | Nombre del bucket de las fotos de perfumes. |
| `R2_ENDPOINT` | URL HTTPS del endpoint S3 que muestra R2. |
| `R2_PUBLIC_URL` | Origen HTTPS que sirve los originales y sus variantes, sin ruta. |
| `ARCHIVUM_PLATFORM_ADMIN_EMAIL`, `ARCHIVUM_PLATFORM_ADMIN_PASSWORD` | Correo y contraseña de la cuenta que [administra la plataforma](#administrar-las-tiendas-de-la-plataforma), que `db:seed` abre solo si las dos tienen valor. La contraseña se deja vacía en `.env.example` y nunca se versiona. |
| `SANCTUM_EXPIRATION` | Minutos que dura cada token de `POST /api/v1/sesiones` y de su renovación. Por defecto, `10080` (7 días). |
| `ARCHIVUM_INVOICING_DRIVER` | Quién emite los comprobantes electrónicos ([ADR 0015](../docs/adr/0015-electronic-invoicing-behind-a-port.md)). Solo existe `null`, que no emite ninguno. |
| `ARCHIVUM_MCP_TOKEN_DAYS` | Días que dura el token del [servidor MCP](../docs/mcp-server.md) de una tienda. Por defecto, `30`. |
| `GEMINI_API_KEY` | Llave de la Gemini Developer API, que se crea gratis en Google AI Studio, para el recomendador con IA ([ADR 0012](../docs/adr/0012-ai-recommender-through-laravel-ai-with-gemini.md)). El proveedor y el modelo están fijos en `config/ai.php`. Sin llave, cada consulta a la IA falla y la recomendación sale por reglas (#120); las pruebas nunca llaman a Gemini. |

El código nunca lee variables de entorno directamente: lo hacen los archivos de `config/`, porque con `php artisan config:cache` en producción `env()` devuelve `null` fuera de ellos. `tests/Architecture/EnvironmentConfigurationTest.php` falla si se llama `env()` fuera de `config/`, si `config/` lee una variable que `.env.example` no lista o si `.env.example` trae el valor de una llave, un secreto, un token o una contraseña. `config/` solo guarda los archivos que cambian algo del framework, y `.env.example` solo las variables que la API usa: el issue que agrega un servicio (correo, colas en Redis, pasarelas, IA) agrega sus variables a `.env.example` y a esta tabla en el mismo pull request. `.env` nunca se versiona, y las credenciales de producción se cargan en la plataforma de despliegue, nunca en el repositorio.

Los ajustes de cada tienda no son variables de entorno: se guardan en `businesses.settings` y se cambian con `PATCH /api/v1/panel/tienda`. `APP_TIMEZONE` es solo la zona de la instalación; la de cada tienda está en `businesses.timezone`. La configuración del producto que no depende de la tienda, como el tiempo máximo de 10 s de la IA, está fija en `config/archivum.php`.

## Estructura

```
app/         Arranque del framework
bootstrap/   Rutas, middleware y proveedores de la aplicación
config/      Configuración: aplicación, autenticación (auth.php, sanctum.php), base de datos y colas
database/    Submódulo migrations/ con esquema y roles.sql, factories y seeders
lang/        Mensajes al usuario en español, con el inglés como respaldo
routes/      Punto de entrada de las rutas de cada módulo
src/         Código del producto por contexto y módulo: Domain, Application e Infrastructure
tests/       Pruebas unitarias, de funcionalidad y de arquitectura
```

La arquitectura se describe en [docs/architecture.md](../docs/architecture.md).

## Avisos al cliente

`ARCHIVUM_NOTIFICATION_CHANNELS` elige los canales de los avisos, separados por comas: `mail` (correo) y `app` (avisos en la aplicación). Por defecto usa los dos. Los trabajos salen por la cola, así que en desarrollo hace falta `php artisan queue:work`; con `MAIL_MAILER=log` el correo queda en `storage/logs/laravel.log`.

## Google Calendar

Quien atiende citas conecta su propio calendario desde el panel (#181). Hace falta un cliente OAuth de tipo aplicación web en un proyecto de Google Cloud con la API de Google Calendar habilitada. [Guía de OAuth](https://developers.google.com/identity/protocols/oauth2/web-server)

1. Registra como URI de redirección la página de Web que recibe el código: `http://localhost:5173/panel/calendario/autorizacion` en local y la misma ruta con el dominio publicado en producción.
2. Copia el identificador, el secreto y esa dirección exacta en `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` y `GOOGLE_REDIRECT_URI` del `.env` de la API.
3. En la pantalla de consentimiento agrega los permisos `calendar.events` y `calendar.freebusy` y, mientras el proyecto esté en modo de prueba, a cada persona como usuaria de prueba.

En modo de prueba, Google vence el token de refresco a los 7 días: hay que reconectar antes de cada demostración. Sin las tres variables, conectar responde 503 y la agenda funciona igual.

## Confirmaciones por WhatsApp

En el archivo local `.env` de la API, configura `TWILIO_SID` con el Account SID, `TWILIO_TOKEN` con el Auth Token y `TWILIO_WHATSAPP_FROM` con el remitente de WhatsApp. Conserva las credenciales y los teléfonos fuera de Git.

- **Sandbox.** Deja `TWILIO_WHATSAPP_MODE` vacío o usa `sandbox`. Usa el remitente compartido `+14155238886` y une cada número de prueba al sandbox. En `TWILIO_WHATSAPP_TEST_NUMBERS`, indica esos números en formato E.164, separados por comas. Las confirmaciones viajan como texto en español y requieren la ventana de 24 horas que abre el destinatario al escribir. [Guía del sandbox](https://www.twilio.com/docs/whatsapp/sandbox)
- **Cuenta de pago.** Usa `TWILIO_WHATSAPP_MODE=business` y el número propio registrado como remitente de WhatsApp. Las confirmaciones abren la conversación, así que viajan como plantillas aprobadas por Meta y llegan solo a los clientes que aceptaron recibir avisos por WhatsApp y tienen su teléfono en E.164. Crea en el Content Template Builder dos plantillas de categoría *Utility* en español y copia su identificador `HX…` en `TWILIO_WHATSAPP_ORDER_CONTENT_SID` y `TWILIO_WHATSAPP_APPOINTMENT_CONTENT_SID`. Un evento sin plantilla aprobada se omite. [Plantillas de WhatsApp](https://www.twilio.com/docs/content)

| Variable | Texto de la plantilla |
| --- | --- |
| `TWILIO_WHATSAPP_ORDER_CONTENT_SID` | `Recibimos tu pedido {{1}}. Consulta su estado y el saldo en Mis pedidos.` |
| `TWILIO_WHATSAPP_APPOINTMENT_CONTENT_SID` | `Reservamos tu cita de prueba para el {{1}} (hora de la tienda). Referencia: {{2}}. Consulta los detalles en Mis citas.` |

Los textos son los de `lang/es/notices.php`. El adaptador envía `{{1}}` y `{{2}}` en `ContentVariables`: la referencia del pedido, y la fecha y la referencia de la cita.

Aplica las migraciones con `php artisan migrate --database=pgsql_admin`. Después de cambiar la configuración, ejecuta `php artisan config:clear` y reinicia el worker de la cola. Para comprobar el flujo, usa un cliente de demostración que haya guardado su teléfono y aceptado los avisos por WhatsApp en «Mis datos». El formulario de registro no recoge el teléfono.

**Consentimiento (#352).** El cliente acepta los avisos de cada tienda con `PATCH /api/v1/cuenta` y `acepta_whatsapp: true` junto a su teléfono. La fecha queda en `customers.whatsapp_consent_at`. Sin ella no se envía nada, tampoco en el Sandbox, ni se registra un intento. El consentimiento vale para un número: cambiarlo, borrarlo o enviar `acepta_whatsapp: false` lo retira.

**Costo de la cuenta de pago.** Lo asume la tienda, titular de la cuenta de Twilio; el cliente no paga por recibir avisos. Cada mensaje suma dos cargos: la tarifa de Twilio, US$0,005, y la de Meta por una plantilla *Utility* entregada en Costa Rica, que está en el grupo «Rest of Latin America». Las tarifas de Meta cambian: consultá la vigente antes de activar el modo `business` en [Twilio](https://www.twilio.com/en-us/whatsapp/pricing) y en [Meta](https://developers.facebook.com/documentation/business-messaging/whatsapp/pricing). Consultado el 23/12/2026. Cada pedido y cada cita envía como máximo un mensaje.

Los avisos se encolan después de confirmar la operación. PostgreSQL registra un solo intento por aviso habilitado. Una plantilla ausente o inválida omite el evento correspondiente antes de registrar el intento. El adaptador nulo registra la omisión si falta la configuración del envío. Los errores de Twilio se registran sin credenciales ni datos del destinatario. El número público del botón se configura en la SPA con `VITE_STORE_WHATSAPP`.
