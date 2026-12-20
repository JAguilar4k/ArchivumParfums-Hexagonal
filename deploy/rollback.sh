#!/usr/bin/env bash
# Restaura la pareja anterior como archivum. Conserva el esquema de PostgreSQL.
# Si una publicación falló después de mover los clones, restaura la última que respondió en /up.
# Bash lee todo main antes de que Git pueda reemplazar este archivo.
set -euo pipefail
main() {
    local root=/srv/archivum published previous target checkout backend_commit web_commit app_url temporary
    local repo="$root/ArchivumParfums-Hexagonal" web="$root/ArchivumParfums-Web" releases="$root/last-release"
    local pair='^[0-9a-f]{40} [0-9a-f]{40}$'
    [[ "$(id -un)" == archivum ]] || { echo "Ejecutar como archivum." >&2; return 1; }
    exec 9>"$root/.deploy.lock"
    flock -w 600 9 || { echo "No se obtuvo el candado de despliegue." >&2; return 1; }
    if [[ ! -f "$releases" ]]; then
        echo "No hay versiones registradas en $releases." >&2
        return 1
    fi
    published="$(sed -n '1p' "$releases")"
    previous="$(sed -n '2p' "$releases")"
    if [[ ! "$published" =~ $pair ]]; then
        echo "La versión publicada registrada no es válida." >&2
        return 1
    fi
    if [[ -z "$(git -C "$repo" branch --show-current)" || "$(git -C "$web" branch --show-current)" != main ]]; then
        echo "Backend debe estar en una rama y Web en main." >&2
        return 1
    fi
    checkout="$(git -C "$repo" rev-parse HEAD) $(git -C "$web" rev-parse HEAD)"
    if [[ "$checkout" != "$published" ]]; then
        # release.sh movió los clones pero no llegó a confirmar /up: la última versión buena es la primera línea.
        echo "Los clones no coinciden con la última versión publicada. Se restaura esa versión."
        target="$published"
    elif [[ "$previous" =~ $pair ]]; then
        target="$previous"
    else
        echo "No hay una versión anterior válida registrada." >&2
        return 1
    fi
    read -r backend_commit web_commit <<< "$target"
    git -C "$repo" cat-file -e "$backend_commit^{commit}"
    git -C "$web" cat-file -e "$web_commit^{commit}"
    echo "==> Restaurar Backend $backend_commit y Web $web_commit"
    git -C "$repo" reset --hard "$backend_commit"
    git -C "$web" reset --hard "$web_commit"
    git -C "$repo" submodule update --init --recursive
    cd "$repo/archivum-api-hexagonal"
    composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
    php artisan config:cache
    php artisan event:cache
    php artisan route:cache
    (cd "$web" && npm ci --no-audit --no-fund && npm run build)
    php artisan queue:restart
    sudo -n /usr/bin/systemctl reload php8.4-fpm
    sudo -n /usr/bin/systemctl restart archivum-worker
    if systemctl cat archivum-reverb.service >/dev/null 2>&1 && [[ -f vendor/laravel/reverb/composer.json ]]; then
        php artisan reverb:restart
        sudo -n /usr/bin/systemctl restart archivum-reverb
    fi
    app_url="$(grep '^APP_URL=' .env | cut -d= -f2-)"
    curl -fsS --max-time 15 -o /dev/null "${app_url%/}/up"
    # Si se restauró la versión publicada, el registro ya está correcto y conserva la anterior.
    [[ "$target" != "$published" ]] || { echo "La API responde en /up."; return 0; }
    temporary="$(mktemp "$root/.last-release.XXXXXX")"
    printf '%s\n' "$target" > "$temporary"
    mv -f -- "$temporary" "$releases"
    echo "La API responde en /up."
}
main "$@"; exit
