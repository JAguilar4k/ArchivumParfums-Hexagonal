#!/usr/bin/env bash
# Publica en el servidor la última versión de Backend y de Web (#21). Corre como el usuario archivum:
#
#   sudo -u archivum bash /srv/archivum/ArchivumParfums-Hexagonal/deploy/release.sh
#
# Trae la rama clonada de Backend (main salvo que provision.sh recibiera ARCHIVUM_BRANCH) con su submódulo
# de Base de datos y main de Web, instala las dependencias de producción, corre las migraciones con el rol
# dueño, guarda en caché la configuración y las rutas, compila la SPA y reinicia el worker y Reverb.
set -euo pipefail

HOME_DIR=/srv/archivum
REPO_DIR="$HOME_DIR/ArchivumParfums-Hexagonal"
API_DIR="$REPO_DIR/archivum-api-hexagonal"
WEB_DIR="$HOME_DIR/ArchivumParfums-Web"

if [[ "$(id -un)" != "archivum" ]]; then
    echo "Corra este script como archivum: sudo -u archivum bash $0" >&2
    exit 1
fi

echo "==> Código de Backend y Base de datos"
BRANCH="$(git -C "$REPO_DIR" branch --show-current)"
git -C "$REPO_DIR" pull --ff-only origin "$BRANCH"
git -C "$REPO_DIR" submodule update --init --recursive

echo "==> Código de Web"
git -C "$WEB_DIR" pull --ff-only origin main

echo "==> API"
cd "$API_DIR"
# --no-dev hace que composer no llame a archivum:install, que solo prepara equipos de desarrollo.
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
if ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate --force
fi
[[ -L public/storage ]] || php artisan storage:link
php artisan migrate --database=pgsql_admin --force
# La API no tiene vistas, así que se guardan en caché solo la configuración, los eventos y las rutas.
php artisan config:cache
php artisan event:cache
php artisan route:cache

echo "==> SPA"
# vite.config.ts de Web toma las variables VITE_ de $API_DIR/.env porque Backend está clonado al lado.
cd "$WEB_DIR"
npm ci --no-audit --no-fund
npm run build

echo "==> Servicios"
cd "$API_DIR"
php artisan queue:restart
php artisan reverb:restart
sudo /usr/bin/systemctl reload php8.4-fpm
sudo /usr/bin/systemctl restart archivum-worker
# Un servidor preparado antes de #23 no tiene la unidad de Reverb: se publica igual y Reverb queda sin iniciar.
if systemctl cat archivum-reverb.service >/dev/null 2>&1; then
    sudo /usr/bin/systemctl restart archivum-reverb
else
    echo "    archivum-reverb no está instalado; ver docs/deployment.md."
fi

if [[ "${1:-}" != "--first" ]]; then
    APP_URL="$(grep '^APP_URL=' "$API_DIR/.env" | cut -d= -f2-)"
    curl -fsS -o /dev/null "$APP_URL/up" && echo "Publicado: $APP_URL responde en /up."
fi
