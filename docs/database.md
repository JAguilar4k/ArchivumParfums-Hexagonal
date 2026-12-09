# Base de datos

El repositorio de Base de datos mantiene el esquema PostgreSQL, los roles y las migraciones. [Convenciones y procedimientos](https://github.com/JAguilar4k/ArchivumParfums-Database/blob/main/docs/database.md).

## Preparar la base de datos local

En Windows, [`instalar.bat`](../instalar.bat) prepara la base junto con la API y el cliente web, y se puede repetir sin duplicar datos:

1. Antes de instalar, revisa que `psql` y `pg_isready` sean de PostgreSQL 18 y que el servidor responda en `DB_HOST` y `DB_PORT` del único `.env` (`archivum-api-hexagonal/.env`). Si algo falta, se detiene sin tocar nada.
2. Descarga el submódulo con las migraciones y `roles.sql`, si todavía no está.
3. Ejecuta `php artisan archivum:install`, que se detiene si el servidor es anterior a PostgreSQL 18 antes de crear roles o migrar. Luego crea o reutiliza los roles `archivum_owner` y `archivum_app` y las bases de desarrollo y de pruebas, aplica solo las migraciones pendientes con `archivum_owner` y siembra solo si la tabla `users` está vacía.
4. Comprueba que la aplicación se conecta con `archivum_app`.

En otros sistemas, o a mano, se siguen los mismos pasos con `git submodule update --init --recursive` y `composer install` desde `archivum-api-hexagonal/`, como explica la [puesta en marcha](../README.md#puesta-en-marcha).

## Actualizar la revisión del esquema

Una vez integrado el PR del esquema, actualiza el submódulo desde la raíz del backend. Sustituye `SHA_PUBLICADO` por el commit revisado de Base de datos.

```bash
git submodule update --init --recursive
git -C archivum-api-hexagonal/database/migrations fetch origin main
git -C archivum-api-hexagonal/database/migrations checkout --detach SHA_PUBLICADO
git add -- archivum-api-hexagonal/database/migrations
```

El PR de backend fija esa revisión. El check `Quality` aprovisiona PostgreSQL 18, aplica las migraciones con `archivum_owner` y ejecuta la suite de Pest.

## Índices de los listados (#141)

Los listados del panel, la vitrina y la disponibilidad leen las relaciones con cargas anticipadas, joins o consultas por conjunto. Las pruebas comparan las consultas de peticiones HTTP con 1 y 20 registros en PostgreSQL bajo el rol `archivum_app`. En la disponibilidad se compara 1 y 20 personas con su horario, bloqueo y cita.

| Tabla | Columnas del índice btree | Uso |
| --- | --- | --- |
| `perfumes` | `(business_id, is_active)` | Catálogo visible por tienda |
| `perfumes` | `(business_id, is_active, lower(family))` | Filtro de familia en la vitrina **(nuevo)** |
| `perfume_notes` | `(business_id, perfume_id, layer, note)` | Notas de los perfumes del panel y filtro de notas en vitrina |
| `perfume_tags` | `(business_id, perfume_id, kind, value)` | Carga y filtro de etiquetas |
| `perfume_variants` | `(business_id, perfume_id, size_ml)` | Carga de presentaciones y búsqueda por perfume |
| `perfume_variants` | `(business_id, is_active)` | Filtro de presentaciones activas |
| `services` | `(business_id, is_active)` | Servicios públicos activos |
| `business_hours` | `(business_id, weekday)` | Horario de la tienda por día de la semana |
| `members` | `(business_id, attends_appointments)` | Personas que atienden citas **(nuevo)** |
| `staff_schedules` | `(business_id, member_id, weekday)` | Horario por persona y día de la semana |
| `schedule_blocks` | `(business_id, starts_at, ends_at)` | Bloqueos por intervalo en la tienda |
| `schedule_blocks` | `(business_id, member_id, starts_at)` | Bloqueos por persona e intervalo **(nuevo)** |
| `appointments` | `(business_id, starts_at)` | Citas de la tienda por fecha |
| `appointments` | `(business_id, member_id, starts_at)` | Citas por persona y fecha, para la disponibilidad y la futura agenda, con todos los estados **(nuevo)** |
| `appointments` | `(business_id, customer_id, starts_at)` | Citas de la cuenta por fecha |
| `appointment_perfumes` | `(business_id, appointment_id, perfume_id)` | Perfumes de las citas |
| `decant_bottles` | `(business_id, opened_at, id)` | Paginación del panel por apertura e identificador en orden descendente **(nuevo)** |
| `decant_bottles` | `(business_id, perfume_variant_id, status)` | Botellas abiertas por presentación en vitrina |
| `orders` | `(business_id, created_at DESC, id DESC)` | Paginación del panel |
| `orders` | `(business_id, customer_id, created_at)` | Historial de pedidos de la cuenta |
| `orders` | `(business_id, status, expires_at)` | Filtro por estado mediante el prefijo `(business_id, status)` |
| `order_lines` | `(business_id, order_id)` | Líneas de los pedidos |

La migración reversible `2026_12_07_000020_add_listing_indexes.php` crea los cinco índices marcados como nuevos. El índice GiST parcial `appointments_member_slot_exclusion` ya existe y aplica la exclusión de traslapes de las citas `held` y `confirmed`. El btree por persona y fecha también cubre las citas canceladas y atendidas. La prueba `ListingIndexesTest` verifica estos índices en `pg_indexes`.

La agenda del personal (#137) queda pendiente de cobertura al integrarse su endpoint.

## Unificar notas y ocasiones del catálogo

En producción, ejecuta `archivum:unificar-textos` solo con la aprobación del dueño de cada tienda. Desde `archivum-api-hexagonal/`, corre primero la simulación y revisa las grafías que el comando propone conservar en cada tienda.

```bash
php artisan archivum:unificar-textos --dry-run
```

Con la aprobación y la revisión de la simulación, aplica los cambios.

```bash
php artisan archivum:unificar-textos
```

El comando usa una transacción por tienda. Conserva la grafía que usan más perfumes y, en caso de empate, la más corta y luego la primera en orden alfabético. Si dos variantes coinciden dentro de un perfume y una capa, conserva una sola nota en esa capa. Hace lo mismo con las ocasiones de cada perfume. Puedes repetirlo después para verificar que ya no quedan grupos por unificar. Ejecútalo manualmente cuando corresponda.

## Seguridad a nivel de fila

[Políticas de PostgreSQL](https://github.com/JAguilar4k/ArchivumParfums-Database/blob/main/docs/database.md#seguridad-a-nivel-de-fila).

## Roles de la tienda

Aplica la migración de roles con `php artisan migrate --database=pgsql_admin`. Crea el rol Colaborador en cada tienda existente y asigna su personal colaborador bajo la política de fila. Cada tienda nueva recibe el mismo rol al insertarse. Si eres dueño, cierra sesión y vuelve a iniciar sesión después del despliegue para recibir `staff:manage`.
