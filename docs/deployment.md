# Despliegue en producción (#21)

ArchivumParfums corre en un VPS de OVHcloud con Ubuntu 24.04, Caddy, PHP 8.4, PostgreSQL 18, un worker de la cola y el programador de Laravel. La decisión y sus alternativas están en el [ADR 0014](adr/0014-deploy-on-an-ovhcloud-vps.md). Los archivos del servidor están en [`deploy/`](../deploy/). El servidor clona los tres repositorios del proyecto: Backend (este, con Base de datos como submódulo) y [Web](https://github.com/JAguilar4k/ArchivumParfums-Web) uno al lado del otro en `/srv/archivum`, como los deja `instalar.bat`, para que Web compile con el único `.env` de la API.

| Dirección | Qué responde |
| --- | --- |
| `https://<dominio>/` | La tienda, compilada desde Web |
| `https://<dominio>/api/v1` | La API |
| `https://<dominio>/up` | El chequeo de salud |
| `https://<dominio>/pulse` | El panel de monitoreo protegido |
| `https://<dominio>/docs/api` | La documentación de la API protegida |
| `https://<dominio>/api/v1/webhooks/onvo` | Los avisos de ONVO |
| `https://<dominio>/api/v1/webhooks/paypal` | Los avisos de PayPal |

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

## Publicar una versión nueva

Después de fusionar en `main`:

```bash
ssh ubuntu@<dominio>
sudo -u archivum bash /srv/archivum/ArchivumParfums-Hexagonal/deploy/release.sh
```

Trae la rama de Backend con su submódulo y `main` de Web, instala las dependencias sin las de desarrollo (así `composer` no corre `archivum:install`), corre las migraciones con `archivum_owner`, guarda la configuración y las rutas en caché, compila la SPA y reinicia el worker. Al final consulta `/up`.

Si se cambia el `.env` a mano, correr `php artisan config:cache` y reiniciar el worker (`sudo systemctl restart archivum-worker`), porque la configuración queda en caché.

Un servidor preparado antes de diciembre de 2026 escribe todo en un solo `laravel.log` que crece sin límite. Para pasarlo al registro diario, poner `LOG_STACK=daily` en su `.env` y seguir el paso anterior; el `laravel.log` viejo se puede guardar o borrar a mano.

## Dónde mirar cuando algo falla

`GET /up` es público. Responde `200` con `{"estado":"ok"}` cuando PostgreSQL responde a `select 1` y la caché configurada en `CACHE_STORE` permite escribir, leer y borrar una clave de prueba. Si una comprobación falla, devuelve `503` con un problema RFC 9457 de tipo `servicio-no-disponible`. Para encontrar la causa en el registro de Laravel, busque el valor del encabezado `X-Request-Id` de la respuesta en el campo `request_id`.

Las comprobaciones en PostgreSQL tienen límites cercanos a dos segundos. Con `CACHE_STORE=file`, la aplicación mide el tiempo cuando regresa la operación de disco.

| Qué | Dónde |
| --- | --- |
| Errores de la API | `/srv/archivum/ArchivumParfums-Hexagonal/archivum-api-hexagonal/storage/logs/laravel-AAAA-MM-DD.log`, un archivo por día que se borra a los 14 días |
| Worker | `sudo journalctl -u archivum-worker -f` |
| Peticiones y certificado | `/var/log/caddy/archivum.log` y `sudo journalctl -u caddy` |
| Avisos de pago | La tabla `webhook_events`: su `status` y su `error` |
