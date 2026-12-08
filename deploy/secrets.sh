#!/usr/bin/env bash
# Pone en el .env del servidor las llaves de prueba de las pasarelas, la de Gemini y las contraseñas de las
# cuentas de demostración, de la cuenta de plataforma y del panel de monitoreo (#21, #347, #180).
# Lo corre el dueño del servidor, por SSH,
# como el usuario archivum:
#
#   sudo -u archivum bash /srv/archivum/ArchivumParfums-Hexagonal/deploy/secrets.sh
#
# Cada valor se escribe sin mostrarse en pantalla. Enter deja el valor que ya tenía. Nada de esto entra al
# repositorio: el .env está en .gitignore y queda con permisos 600.
set -euo pipefail
# El archivo temporal del .env nace solo legible por archivum.
umask 077

API_DIR=/srv/archivum/ArchivumParfums-Hexagonal/archivum-api-hexagonal
ENV_FILE="$API_DIR/.env"

if [[ "$(id -un)" != "archivum" ]]; then
    echo "Corra este script como archivum: sudo -u archivum bash $0" >&2
    exit 1
fi

ask() {
    local name="$1" label="$2" add_if_missing="${3:-0}" value
    read -rsp "$label ($name, Enter para no cambiarlo): " value
    echo
    if [[ -z "$value" ]]; then return 0; fi
    # Entre comillas simples el .env toma el valor tal cual, con & \ $ # o espacios; solo ' no cabe.
    if [[ "$value" == *"'"* || "$value" == *$'\n'* ]]; then
        echo "  $name no puede llevar comillas simples ni saltos de línea; no se cambió." >&2
        return 0
    fi
    # awk recibe el valor por el entorno, así que ningún carácter se interpreta como en sed.
    if ! NAME="$name" VALUE="$value" ADD_IF_MISSING="$add_if_missing" awk '
        BEGIN { name = ENVIRON["NAME"]; value = ENVIRON["VALUE"] }
        index($0, name "=") == 1 { print name "=\047" value "\047"; found = 1; next }
        { print }
        END {
            if (!found && ENVIRON["ADD_IF_MISSING"] == "1") { print name "=\047" value "\047"; found = 1 }
            exit found ? 0 : 1
        }
    ' "$ENV_FILE" > "$ENV_FILE.tmp"; then
        rm -f "$ENV_FILE.tmp"
        echo "  $name no está en $ENV_FILE; no se cambió." >&2
        return 0
    fi
    # cat conserva el dueño y los permisos 600 del .env.
    cat "$ENV_FILE.tmp" > "$ENV_FILE"
    rm -f "$ENV_FILE.tmp"
    echo "  $name actualizado."
}

ask ONVO_SECRET_KEY "Llave secreta de prueba de ONVO (onvo_test_...)"
ask ONVO_PUBLISHABLE_KEY "Llave pública de prueba de ONVO"
ask ONVO_WEBHOOK_SECRET "Secreto de firma del webhook de ONVO (whsec_...)"
ask PAYPAL_CLIENT_ID "Client ID del sandbox de PayPal"
ask PAYPAL_CLIENT_SECRET "Secret del sandbox de PayPal"
ask PAYPAL_WEBHOOK_ID "Webhook ID del sandbox de PayPal"
ask GEMINI_API_KEY "Llave de Gemini"
ask ARCHIVUM_DEMO_PASSWORD "Contraseña de las cuentas de demostración"
ask ARCHIVUM_PLATFORM_ADMIN_PASSWORD "Contraseña de la cuenta de administrador de la plataforma"
ask OPS_USER "Usuario de operación (Pulse y documentación de la API)" 1
ask OPS_PASSWORD "Contraseña de operación (Pulse y documentación de la API)" 1
# Fotos del catálogo en Cloudflare R2 (#355): sin R2_PUBLIC_URL los perfumes se cargan sin foto.
ask R2_ACCESS_KEY_ID "Access Key ID de Cloudflare R2"
ask R2_SECRET_ACCESS_KEY "Secret Access Key de Cloudflare R2"
ask R2_BUCKET "Bucket de R2"
ask R2_ENDPOINT "Endpoint S3 de R2 (https://<cuenta>.r2.cloudflarestorage.com)"
ask R2_PUBLIC_URL "Dominio público HTTPS del bucket de R2"
ask R2_IMAGE_VARIANTS "Variantes de imagen de R2 (cloudflare o worker)"

cd "$API_DIR"
# Actualiza la configuración en caché antes de recargar los servicios.
php artisan config:cache
php artisan event:cache
php artisan route:cache
sudo /usr/bin/systemctl reload php8.4-fpm
sudo /usr/bin/systemctl restart archivum-worker
echo "Listo. Si la base está vacía, cargue los datos de demostración y el catálogo real con:"
echo "  sudo -u archivum bash -c 'cd $API_DIR && php artisan db:seed --force'"
echo "  sudo -u archivum bash -c 'cd $API_DIR && php artisan db:seed --class=\"Database\\Seeders\\PilotCatalogSeeder\" --force'"
