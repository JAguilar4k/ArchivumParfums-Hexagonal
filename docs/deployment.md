# Despliegue en producción (#21)

ArchivumParfums corre en un VPS de OVHcloud con Ubuntu 24.04, Caddy, PHP 8.4, PostgreSQL 18, un worker de la cola, el programador de Laravel y Reverb. La decisión y sus alternativas están en el [ADR 0014](adr/0014-deploy-on-an-ovhcloud-vps.md). Los archivos del servidor están en [`deploy/`](../deploy/). El servidor clona los tres repositorios del proyecto: Backend (este, con Base de datos como submódulo) y [Web](https://github.com/JAguilar4k/ArchivumParfums-Web) uno al lado del otro en `/srv/archivum`, como los deja `instalar.bat`, para que Web compile con el único `.env` de la API.

| Dirección | Qué responde |
| --- | --- |
| `https://<dominio>/` | La tienda, compilada desde Web |
| `https://<dominio>/api/v1` | La API |
| `https://<dominio>/up` | El chequeo de salud |
| `https://<dominio>/pulse` | El panel de monitoreo protegido |
| `https://<dominio>/docs/api` | La documentación de la API protegida |
| `https://<dominio>/api/v1/webhooks/onvo` | Los avisos de ONVO |
| `https://<dominio>/api/v1/webhooks/paypal` | Los avisos de PayPal |
| `wss://<dominio>/app/<clave-pública>` | Las conexiones WebSocket de Reverb |

## 1. Comprar el servidor y apuntar el dominio

1. En OVHcloud, pedir un **VPS-1** con **Ubuntu 24.04** en la región más cercana (EE. UU. Este o Canadá). En el pedido, pegar la llave SSH pública de la computadora desde la que se va a entrar (`ssh-keygen -t ed25519` la crea; la pública es el archivo `.pub`).
2. Anotar la IPv4 que OVHcloud manda por correo.
3. En el proveedor del dominio, crear un registro **A** del dominio (o del subdominio) hacia esa IP. Sin dominio propio, `<ip-con-guiones>.sslip.io` (por ejemplo `51-79-1-2.sslip.io`) ya apunta a la IP y también recibe un certificado válido.
4. Comprobar desde la computadora que el nombre ya resuelve: `nslookup <dominio>` debe responder la IP del VPS.

## 2. Preparar el servidor

Desde la computadora, entrar con el usuario que OVHcloud crea en Ubuntu (`ubuntu`):

```bash
ssh ubuntu@<dominio>
curl -fsSL https://raw.githubusercontent.com/JAguilar4k/ArchivumParfums-Hexagonal/main/deploy/provision.sh -o provision.sh
less provision.sh                      # leerlo antes de correrlo como root
sudo bash provision.sh <dominio>
```

Para montar una rama de Backend que aún no está en `main`, se descarga `provision.sh` de esa rama y se corre con `sudo ARCHIVUM_BRANCH=<rama> bash provision.sh <dominio>`; `release.sh` sigue después esa rama. Cuando se fusione, se cambia con `sudo -u archivum git -C /srv/archivum/ArchivumParfums-Hexagonal switch main`.

El script tarda unos minutos. Instala los paquetes, cierra el cortafuegos salvo 22, 80 y 443, crea el usuario `archivum`, clona Backend con su submódulo en `/srv/archivum/ArchivumParfums-Hexagonal` y Web en `/srv/archivum/ArchivumParfums-Web`, crea los roles `archivum_owner` y `archivum_app` con contraseñas al azar, escribe el `.env` de producción (`APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, `ARCHIVUM_WEB_ORIGIN`, `VITE_API_URL` y las direcciones de regreso de los pagos con el dominio) y publica la primera versión. Las contraseñas de la base quedan solo en ese `.env`, que tiene permisos 600.

## 3. Poner las llaves

```bash
sudo -u archivum bash /srv/archivum/ArchivumParfums-Hexagonal/deploy/secrets.sh
```

Pide, sin mostrarlas, la llave secreta y la pública de prueba de ONVO, el secreto de firma del webhook de ONVO, el Client ID, el Secret y el Webhook ID del sandbox de PayPal, la llave de Gemini, la contraseña de las cuentas de demostración, la de la cuenta de administrador de la plataforma (#347) y los datos de Cloudflare R2 para las fotos del catálogo. Enter deja un valor como estaba, así que se puede correr otra vez cuando llegue el secreto de un webhook.

Con las contraseñas puestas, cargar una sola vez los datos ficticios de los seeders (#27) y después el catálogo real de la tienda piloto (#355), que tarda unos minutos y se puede repetir sin duplicar perfumes:

Solo `archivum` puede entrar a `/srv/archivum`, así que el `cd` también corre como ese usuario:

```bash
sudo -u archivum bash -c 'cd /srv/archivum/ArchivumParfums-Hexagonal/archivum-api-hexagonal && php artisan db:seed --force'
sudo -u archivum bash -c 'cd /srv/archivum/ArchivumParfums-Hexagonal/archivum-api-hexagonal && php artisan db:seed --class="Database\Seeders\PilotCatalogSeeder" --force'
```

Con `APP_ENV=production`, `CatalogDemoSeeder` y `BottlesDemoSeeder` no cargan nada: producción solo tiene el catálogo real de la tienda piloto, sin los siete perfumes ficticios de la demostración ni sus botellas.

## 4. Registrar los webhooks

**ONVO** (panel de ONVO, modo de prueba, *Desarrolladores > Webhooks*):

1. Crear un webhook con la URL `https://<dominio>/api/v1/webhooks/onvo`.
2. Elegir los eventos `checkout_session.succeeded`, `payment_intent.succeeded`, `payment_intent.failed` y `payment_intent.processing`.
3. Copiar el secreto de firma (empieza por `whsec_`) y ponerlo en `ONVO_WEBHOOK_SECRET` con `secrets.sh`.
4. Usar *Probar conexión*: la API responde 200 a `webhook_endpoint.test` sin cambiar ningún pago.

ONVO firma cada intento en `X-Onvo-Signature` con HMAC-SHA256 sobre `t.cuerpo`; la API rechaza con 401 una firma que no coincide o que tiene más de cinco minutos.

**PayPal** (developer.paypal.com, *Apps & Credentials*, la app del sandbox):

1. En *Webhooks*, agregar `https://<dominio>/api/v1/webhooks/paypal` con los eventos `CHECKOUT.ORDER.APPROVED`, `PAYMENT.CAPTURE.COMPLETED`, `PAYMENT.CAPTURE.PENDING`, `PAYMENT.CAPTURE.DENIED`, `PAYMENT.CAPTURE.DECLINED` y `PAYMENT.CAPTURE.REFUNDED`.
2. Copiar el *Webhook ID* y ponerlo en `PAYPAL_WEBHOOK_ID` con `secrets.sh`.

## 5. Comprobar

```bash
curl -i https://<dominio>/up               # 200
curl -i https://<dominio>/api/v1           # 200
curl -i https://<dominio>/api/v1/nada      # 404 problem+json, sin traza
curl -i http://<dominio>/api/v1            # 308 a https
sudo systemctl status archivum-worker      # active (running)
```

Un pago de prueba desde la tienda debe terminar confirmado por el aviso de la pasarela: `webhook_events` guarda el aviso como `processed`.

## Panel de monitoreo

Después de publicar la versión que incluye [#180](https://github.com/JAguilar4k/ArchivumParfums-Hexagonal/issues/180), ejecute `deploy/secrets.sh` como `archivum` y defina el usuario y la contraseña de operación. El script guarda `OPS_USER` y `OPS_PASSWORD` en el `.env` de la API, actualiza la configuración en caché y recarga los servicios. Si falta cualquiera de las dos variables, Laravel responde 401 por HTTPS.

Si el servidor ya estaba aprovisionado, instale el `deploy/Caddyfile` actualizado en `/etc/caddy/Caddyfile` y recargue Caddy con `sudo systemctl reload caddy`. El archivo dirige `/pulse` y las actualizaciones de Livewire a Laravel.

Abra `https://<dominio>/pulse` o `https://<dominio>/docs/api` e ingrese las credenciales de operación en el diálogo HTTP Basic del navegador. `/docs/api.json` usa las mismas credenciales. Pulse muestra solicitudes y consultas lentas, excepciones por clase, actividad de colas y uso por cuenta. La tarjeta de uso muestra el identificador y el rol. Livewire usa sesiones en archivos por defecto para proteger las actualizaciones del panel.
## Procesos en segundo plano

- **Worker.** `archivum-worker.service` ejecuta `queue:work` sobre la cola `database` con el usuario `archivum`. Se recicla con `--max-time=3600` y systemd lo vuelve a iniciar con `Restart=always`. Los vencimientos de pedidos y paquetes se procesan mediante trabajos diferidos.
- **Scheduler.** `/etc/cron.d/archivum` llama a `schedule:run` cada minuto con el usuario `archivum`. `php artisan schedule:list` muestra `archivum:reconcile-payments --pending` cada minuto, `archivum:reconcile-payments` cada cinco minutos y `sanctum:prune-expired --hours=24` a diario. `archivum:sweep-expirations` corre cada minuto y vuelve a encolar los pedidos, paquetes, ofertas y recordatorios que la cola haya perdido (#160). Necesita el rol `archivum_maintenance` y `DB_MAINTENANCE_PASSWORD`; sin esa contraseña no hace nada y lo anota en el registro. En un servidor anterior a ese rol, crearlo requiere la aprobación escrita de Julián.
- **Reverb.** `archivum-reverb.service` escucha en `127.0.0.1:8080` con el usuario `archivum` y `Restart=always`. Caddy sirve `/app/*` para WebSocket seguro y `/apps/*` para la API de publicación de Reverb en el mismo dominio HTTPS. Reverb acepta el host de `ARCHIVUM_WEB_ORIGIN` como origen de WebSocket. La autorización de los canales privados y la publicación de cambios de agenda se incorporan en #167 y #168.

En el `.env` del VPS, `provision.sh` genera una aplicación de Reverb al preparar un servidor nuevo. En un servidor existente, agregar estas variables antes de publicar la versión.

| Variable | Valor de producción |
| --- | --- |
| `BROADCAST_CONNECTION` | `reverb`. Si la variable está ausente, Laravel usa la conexión `null`. |
| `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` | Valores únicos generados en el servidor. El secreto queda solo en Backend. |
| `REVERB_SERVER_HOST`, `REVERB_SERVER_PORT` | `127.0.0.1` y `8080`, los valores fijados en la unidad de systemd. |
| `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` | Dominio público sin prefijo, `443` y `https`, para publicar por Caddy. |
| `VITE_REVERB_APP_KEY` | Clave pública de Reverb. Usar `VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"`. |
| `VITE_REVERB_HOST`, `VITE_REVERB_PORT`, `VITE_REVERB_SCHEME` | El mismo dominio, puerto y esquema de `REVERB_HOST`, `REVERB_PORT` y `REVERB_SCHEME`. Vite los incorpora al compilar la SPA. |

Para incorporar Reverb a un VPS existente, se requiere la aprobación escrita de Julián. Un operador con acceso root instala `deploy/archivum-reverb.service` en `/etc/systemd/system/`, valida `deploy/sudoers-archivum` con `visudo -cf` y lo instala en `/etc/sudoers.d/archivum` con permisos `0440`. Luego ejecuta `systemctl daemon-reload`, habilita `archivum-reverb`, instala el Caddyfile actualizado en `/etc/caddy/Caddyfile` y recarga Caddy. Con las variables configuradas, publica la versión como `archivum` para instalar la dependencia y arrancar Reverb.

Después de publicar, comprobar en el VPS que cron está activo, que el scheduler muestra las tareas esperadas y que systemd inicia de nuevo cada servicio cuando termina su proceso. Consultar el PID de cada proceso antes y después de la prueba. El PID debe cambiar y el estado debe volver a `active (running)`.

```bash
sudo systemctl status cron
sudo -u archivum bash -c 'cd /srv/archivum/ArchivumParfums-Hexagonal/archivum-api-hexagonal && php artisan schedule:list'
sudo systemctl status archivum-worker archivum-reverb
sudo systemctl kill archivum-worker
# Esperar a que systemd reinicie el worker y comprobar el nuevo PID.
sudo systemctl status archivum-worker
sudo systemctl kill archivum-reverb
# Esperar a que systemd reinicie Reverb y comprobar el nuevo PID.
sudo systemctl status archivum-reverb
```

Cuando estén disponibles #167 y #168, iniciar sesión en la tienda de demostración como dueño y abrir la agenda. Crear, mover o cancelar una cita desde otra sesión. Verificar en el navegador que la conexión `wss://` se establece y que la agenda muestra el cambio sin recargar la página.

## Publicar una versión nueva

Desde una sesión administrativa en el VPS, ejecutar:

```bash
sudo -u archivum bash /srv/archivum/ArchivumParfums-Hexagonal/deploy/release.sh
```

Se actualizan la rama clonada de Backend, su submódulo de Base de datos y `main` de Web con la tienda abierta. Si falla Composer o la migración, se restauran los commits de inicio y las dependencias de Backend antes de terminar con error, sin regenerar cachés ni reiniciar servicios.

Al comprobar `/up` tras regenerar las cachés, compilar Web y reiniciar los servicios, se registra el cambio en `/srv/archivum/last-release`. La primera línea guarda la versión publicada y la segunda, la anterior. Cada línea contiene el SHA de Backend seguido del de Web.

### Quitar los perfumes de prueba

Un servidor que cargó los sembradores antes de este cambio tiene los perfumes ficticios de la demostración (Oud Nocturno, Alba de Azahar, Sal Marina, Tabaco Dulce, Cedro y Bruma, Café y Vainilla y Jardín de Orquídeas). Después de publicar, se revisa primero la simulación, que no guarda nada:

```bash
sudo -u archivum bash -c 'cd /srv/archivum/ArchivumParfums-Hexagonal/archivum-api-hexagonal && php artisan archivum:quitar-perfumes-de-prueba --dry-run'
```

Si la lista es la esperada, se aplica:

```bash
sudo -u archivum bash -c 'cd /srv/archivum/ArchivumParfums-Hexagonal/archivum-api-hexagonal && php artisan archivum:quitar-perfumes-de-prueba'
```

Cada tienda va en su propia transacción. Un perfume que nada usa se borra con sus presentaciones, notas, etiquetas, precios de proveedor y botellas. Uno que usa un pedido, una cita, una orden de compra o un movimiento de decants se desactiva con sus presentaciones: el historial se conserva y la vitrina, el recomendador y las citas dejan de ofrecerlo. Se puede repetir; la segunda vez avisa que ya no hay perfumes de prueba. El comando no toca el catálogo real.

## Despliegue automático

`Deploy` se ejecuta después de que `CI` aprueba un push a `main` de Backend. Por SSH envía el SHA aprobado a `release.sh --ci`. El script verifica que el SHA pertenece a `main` y lo publica junto con `main` de Web. Si Backend ya está en ese SHA o uno posterior, se omite la publicación. Los scripts esperan hasta diez minutos por el mismo candado. La salida de SSH queda en el registro de `Deploy`.

En un VPS existente, publicar manualmente la versión que incorpora #22 antes de habilitar la llave. Como `archivum`, crear una llave exclusiva para GitHub Actions:

```bash
install -d -m 700 /srv/archivum/.ssh
ssh-keygen -t ed25519 -N '' -C archivum-github-actions -f /srv/archivum/.ssh/github-actions-deploy
```

Agregar la llave pública a `/srv/archivum/.ssh/authorized_keys` con permisos `600` y este comando forzado:

```text
command="bash /srv/archivum/ArchivumParfums-Hexagonal/deploy/release.sh --ci",restrict ssh-ed25519 <clave-pública-de-despliegue> archivum-github-actions
```

En Backend, permitir `main` sin aprobación manual en **Settings > Environments > production** y crear los siguientes secretos. Si falta alguno, el workflow avisa y omite la conexión.

| Secreto | Valor |
| --- | --- |
| `DEPLOY_HOST` | Dominio o IPv4 del VPS. |
| `DEPLOY_USER` | `archivum`. |
| `DEPLOY_SSH_KEY` | Llave privada OpenSSH de GitHub Actions. Borrar la copia temporal del VPS tras cargarla. |
| `DEPLOY_KNOWN_HOSTS` | Línea `<DEPLOY_HOST> ssh-ed25519 <clave-pública-del-host>` del puerto 22. Verificar la huella de `/etc/ssh/ssh_host_ed25519_key.pub` desde una sesión administrativa de confianza. |

## Volver atrás

Confirmar que el código anterior sea compatible con el esquema actual de PostgreSQL. Para restaurar una versión previa a #22, retirar temporalmente la llave de GitHub Actions de `authorized_keys`. Volver a habilitarla tras publicar manualmente una revisión que admita `--ci`.

```bash
sudo -u archivum bash /srv/archivum/ArchivumParfums-Hexagonal/deploy/rollback.sh
```

Se restaura la segunda línea de `last-release` en las ramas de ambos clones, sin ejecutar migraciones. Tras comprobar `/up`, queda solo la pareja restaurada en el registro. Verificar también la tienda, PHP-FPM, el worker y Reverb si está instalado. Registrar el resultado de la prueba.

| Fecha | Resultado |
| --- | --- |
| | |

Si los clones no están en la primera línea de `last-release`, una publicación movió el código y falló antes de confirmar `/up` (por ejemplo, al compilar Web o al reiniciar un servicio). En ese caso el script restaura la primera línea, que es la última versión que respondió, y deja el registro como estaba.

El siguiente merge a `main` vuelve a publicar todo lo integrado. Para que no regrese el problema, corregirlo o revertirlo con un pull request antes de fusionar otra cosa.

### Cuando falla `Deploy`

| Dónde falló, según el registro de `Deploy` | Qué hacer |
| --- | --- |
| `Despliegue omitido. Faltan secretos del entorno production.` | Nada se publicó. Cargar los secretos de la sección anterior. |
| Conexión SSH (`Permission denied`, `Host key verification failed`, tiempo agotado) | Nada se publicó. Revisar `DEPLOY_KNOWN_HOSTS`, la llave en `authorized_keys` y que el VPS acepte SSH. |
| Composer o la migración (`Falló la preparación de la API`) | `release.sh` ya restauró los commits iniciales: la versión anterior sigue atendiendo. Corregir en un pull request. |
| Después de la migración: compilar Web, reiniciar servicios o `/up` | El código nuevo quedó en los clones sin confirmarse. Ejecutar `rollback.sh` como se indica arriba y corregir en un pull request. |

Volver a ejecutar `Deploy` desde **Actions > Deploy > Re-run jobs** publica otra vez el mismo SHA aprobado.

## Ajustar la configuración en producción

Si se cambia el `.env` manualmente, regenerar la caché con `php artisan config:cache` y reiniciar `archivum-worker` y `archivum-reverb`. Si cambian las variables `VITE_REVERB_*`, volver a compilar la SPA.

Un servidor preparado antes de diciembre de 2026 escribe todo en un solo `laravel.log` que crece sin límite. Para pasarlo al registro diario, poner `LOG_STACK=daily` en su `.env` y seguir el paso anterior; el `laravel.log` viejo se puede guardar o borrar a mano.

## Respaldos

El VPS guarda un respaldo diario de PostgreSQL a las 03:30 de Costa Rica y lo conserva localmente durante 14 días. Julián coordina la instalación del cron en el VPS y la elección del destino externo privado. [Procedimiento de respaldo y restauración en Base de datos](https://github.com/JAguilar4k/ArchivumParfums-Database/blob/main/docs/respaldos.md).

## Dónde mirar cuando algo falla

`GET /up` es público. Responde `200` con `{"estado":"ok"}` cuando PostgreSQL responde a `select 1` y la caché configurada en `CACHE_STORE` permite escribir, leer y borrar una clave de prueba. Si una comprobación falla, devuelve `503` con un problema RFC 9457 de tipo `servicio-no-disponible`. Para encontrar la causa en el registro de Laravel, busque el valor del encabezado `X-Request-Id` de la respuesta en el campo `request_id`.

Las comprobaciones en PostgreSQL tienen límites cercanos a dos segundos. Con `CACHE_STORE=file`, la aplicación mide el tiempo cuando regresa la operación de disco.

| Qué | Dónde |
| --- | --- |
| Errores de la API | `/srv/archivum/ArchivumParfums-Hexagonal/archivum-api-hexagonal/storage/logs/laravel-AAAA-MM-DD.log`, un archivo por día que se borra a los 14 días |
| Worker | `sudo journalctl -u archivum-worker -f` |
| Reverb | `sudo journalctl -u archivum-reverb -f` |
| Peticiones y certificado | `/var/log/caddy/archivum.log` y `sudo journalctl -u caddy` |
| Avisos de pago | La tabla `webhook_events`: su `status` y su `error` |
