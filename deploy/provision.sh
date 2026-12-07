#!/usr/bin/env bash
# Prepara un VPS nuevo con Ubuntu 24.04 para ArchivumParfums (#21). Se corre una sola vez, como root:
#
#   curl -fsSL https://raw.githubusercontent.com/JAguilar4k/ArchivumParfums-Hexagonal/main/deploy/provision.sh -o provision.sh
#   sudo bash provision.sh archivum.ejemplo.com
#
# Instala PHP 8.4, PostgreSQL 18, Caddy y Node; crea el usuario archivum, clona Backend (con el submódulo de
# Base de datos) y Web uno al lado del otro, crea los dos roles de la base con contraseñas al azar y escribe el
# único .env de producción sin las llaves de las pasarelas, que se ponen con deploy/secrets.sh.
# Ningún secreto se imprime ni sale del servidor.
#
# ARCHIVUM_BRANCH elige la rama de Backend (main por omisión); release.sh sigue después la rama clonada.
set -euo pipefail

DOMAIN="${1:?Indique el dominio, por ejemplo: sudo bash provision.sh archivum.ejemplo.com}"
BRANCH="${ARCHIVUM_BRANCH:-main}"
API_REPOSITORY="https://github.com/JAguilar4k/ArchivumParfums-Hexagonal.git"
WEB_REPOSITORY="https://github.com/JAguilar4k/ArchivumParfums-Web.git"
HOME_DIR=/srv/archivum
REPO_DIR="$HOME_DIR/ArchivumParfums-Hexagonal"
API_DIR="$REPO_DIR/archivum-api-hexagonal"
WEB_DIR="$HOME_DIR/ArchivumParfums-Web"

if [[ $EUID -ne 0 ]]; then
    echo "Corra este script como root (sudo)." >&2
    exit 1
fi

export DEBIAN_FRONTEND=noninteractive

echo "==> Paquetes del sistema"
apt-get update
apt-get -y upgrade
apt-get install -y ca-certificates curl gnupg git unzip ufw software-properties-common debian-keyring debian-archive-keyring apt-transport-https

echo "==> Repositorios de PHP 8.4, PostgreSQL 18, Caddy y Node 26"
# Ubuntu 24.04 trae PHP 8.3 y PostgreSQL 16; el proyecto exige PHP 8.4 y PostgreSQL 18 (uuidv7()).
add-apt-repository -y ppa:ondrej/php
install -d /usr/share/postgresql-common/pgdg
curl -fsSL https://www.postgresql.org/media/keys/ACCC4CF8.asc -o /usr/share/postgresql-common/pgdg/apt.postgresql.org.asc
echo "deb [signed-by=/usr/share/postgresql-common/pgdg/apt.postgresql.org.asc] https://apt.postgresql.org/pub/repos/apt noble-pgdg main" > /etc/apt/sources.list.d/pgdg.list
curl -fsSL https://dl.cloudsmith.io/public/caddy/stable/gpg.key | gpg --dearmor --yes -o /usr/share/keyrings/caddy-stable-archive-keyring.gpg
curl -fsSL https://dl.cloudsmith.io/public/caddy/stable/debian.deb.txt -o /etc/apt/sources.list.d/caddy-stable.list
curl -fsSL https://deb.nodesource.com/setup_26.x | bash -

apt-get update
apt-get install -y \
    php8.4-fpm php8.4-cli php8.4-pgsql php8.4-intl php8.4-mbstring php8.4-xml php8.4-zip php8.4-bcmath php8.4-curl php8.4-gd \
    postgresql-18 caddy nodejs cron rclone

echo "==> Composer"
EXPECTED="$(curl -fsSL https://composer.github.io/installer.sig)"
curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php
if [[ "$(php -r "echo hash_file('sha384', '/tmp/composer-setup.php');")" != "$EXPECTED" ]]; then
    echo "La firma del instalador de Composer no coincide." >&2
    exit 1
fi
php /tmp/composer-setup.php --quiet --install-dir=/usr/local/bin --filename=composer
rm /tmp/composer-setup.php

echo "==> Memoria de intercambio para compilar la SPA"
if [[ ! -f /swapfile ]]; then
    fallocate -l 2G /swapfile
    chmod 600 /swapfile
    mkswap /swapfile
    swapon /swapfile
    echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi

echo "==> Cortafuegos: solo SSH, HTTP y HTTPS"
ufw allow OpenSSH
ufw allow 80/tcp
ufw allow 443/tcp
ufw --force enable

echo "==> Usuario archivum y código"
id archivum >/dev/null 2>&1 || useradd --system --create-home --home-dir "$HOME_DIR" --shell /bin/bash archivum
chmod 750 "$HOME_DIR"
if [[ ! -d "$REPO_DIR/.git" ]]; then
    sudo -u archivum git clone --recurse-submodules --branch "$BRANCH" "$API_REPOSITORY" "$REPO_DIR"
fi
# Web lee sus variables VITE_ del .env de Backend porque queda clonado a su lado (vite.config.ts de Web).
if [[ ! -d "$WEB_DIR/.git" ]]; then
    sudo -u archivum git clone "$WEB_REPOSITORY" "$WEB_DIR"
fi

echo "==> Roles y base de datos"
if ! sudo -u postgres psql -tAc "SELECT 1 FROM pg_roles WHERE rolname = 'archivum_owner'" | grep -q 1; then
    OWNER_PASSWORD="$(openssl rand -hex 24)"
    APP_PASSWORD="$(openssl rand -hex 24)"
    MAINTENANCE_PASSWORD="$(openssl rand -hex 24)"
    # roles.sql vive en el submódulo de Base de datos; postgres lo lee por la entrada estándar.
    sudo -u postgres psql -v ON_ERROR_STOP=1 -v owner_password="$OWNER_PASSWORD" -v app_password="$APP_PASSWORD" -v maintenance_password="$MAINTENANCE_PASSWORD" < "$API_DIR/database/migrations/roles.sql"
else
    echo "Los roles ya existen; se conservan las contraseñas del .env."
fi

echo "==> .env de producción"
if [[ ! -f "$API_DIR/.env" ]]; then
    REVERB_ID="$(openssl rand -hex 12)"
    REVERB_KEY="$(openssl rand -hex 16)"
    REVERB_SECRET="$(openssl rand -hex 32)"
    cp "$API_DIR/.env.example" "$API_DIR/.env"
    set_env() { sed -i "s|^#\? \?$1=.*|$1=$2|" "$API_DIR/.env"; }
    set_env APP_ENV production
    set_env APP_DEBUG false
    set_env APP_URL "https://$DOMAIN"
    set_env LOG_LEVEL warning
    # Un archivo por día, conservado 14 días (config/logging.php), para que el registro no llene el disco.
    set_env LOG_STACK daily
    set_env DB_PASSWORD "${APP_PASSWORD:?Los roles ya existían: ponga DB_PASSWORD y DB_ADMIN_PASSWORD a mano}"
    set_env DB_ADMIN_PASSWORD "$OWNER_PASSWORD"
    set_env DB_MAINTENANCE_PASSWORD "$MAINTENANCE_PASSWORD"
    set_env ARCHIVUM_DEMO_PASSWORD ""
    set_env ARCHIVUM_PLATFORM_ADMIN_PASSWORD ""
    set_env ARCHIVUM_WEB_ORIGIN "https://$DOMAIN"
    set_env REVERB_APP_ID "$REVERB_ID"
    set_env REVERB_APP_KEY "$REVERB_KEY"
    set_env REVERB_APP_SECRET "$REVERB_SECRET"
    set_env REVERB_HOST "$DOMAIN"
    set_env REVERB_PORT 443
    set_env REVERB_SCHEME https
    set_env PAYMENTS_RETURN_URL "https://$DOMAIN/pagos/procesando"
    set_env PAYMENTS_CANCEL_URL "https://$DOMAIN/cuenta/pedidos"
    # La SPA se compila con este mismo .env: la API queda en el mismo dominio.
    set_env VITE_API_URL "https://$DOMAIN/api/v1"
    set_env VITE_REVERB_APP_KEY '"${REVERB_APP_KEY}"'
    chown archivum:archivum "$API_DIR/.env"
    chmod 600 "$API_DIR/.env"
fi

echo "==> Servicios"
install -m 644 "$REPO_DIR/deploy/php-fpm-archivum.conf" /etc/php/8.4/fpm/pool.d/archivum.conf
install -m 644 "$REPO_DIR/deploy/archivum-worker.service" /etc/systemd/system/archivum-worker.service
install -m 644 "$REPO_DIR/deploy/archivum-reverb.service" /etc/systemd/system/archivum-reverb.service
install -m 644 "$REPO_DIR/deploy/archivum-cron" /etc/cron.d/archivum
# postgres no puede entrar al directorio privado de archivum.
install -d -o postgres -g postgres -m 700 /var/backups/archivum
install -d -o root -g postgres -m 750 /etc/archivum
install -m 755 "$REPO_DIR/deploy/backup.sh" /usr/local/sbin/archivum-backup
install -m 644 "$REPO_DIR/deploy/archivum-backup.cron" /etc/cron.d/archivum-backup
install -m 440 "$REPO_DIR/deploy/sudoers-archivum" /etc/sudoers.d/archivum
visudo -cf /etc/sudoers.d/archivum
install -m 644 "$REPO_DIR/deploy/Caddyfile" /etc/caddy/Caddyfile
mkdir -p /etc/systemd/system/caddy.service.d
printf '[Service]\nEnvironment=ARCHIVUM_DOMAIN=%s\n' "$DOMAIN" > /etc/systemd/system/caddy.service.d/archivum.conf
# Caddy lee la SPA y la carpeta public de la API, nada más.
usermod -aG archivum caddy
systemctl daemon-reload
systemctl enable php8.4-fpm archivum-worker archivum-reverb caddy
systemctl enable --now cron

echo "==> Primera publicación"
sudo -u archivum bash "$REPO_DIR/deploy/release.sh" --first
systemctl restart php8.4-fpm caddy

echo
echo "Listo: https://$DOMAIN"
echo "Falta poner las llaves de las pasarelas y las contraseñas de las cuentas de demostración y de plataforma:"
echo "  sudo -u archivum bash $REPO_DIR/deploy/secrets.sh"
