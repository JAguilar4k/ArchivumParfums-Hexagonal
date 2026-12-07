#!/usr/bin/env bash
# Publica Backend, su submódulo de Base de datos y Web como el usuario archivum.
# Sin argumentos sigue la rama clonada de Backend. Con --ci usa el SHA aprobado.
# --first omite /up porque provision.sh todavía tiene que iniciar Caddy.
# Bash lee todo main antes de que Git pueda reemplazar este archivo.
set -euo pipefail
install_dependencies() {
    composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
}

prepare_api() {
    if ! grep -q '^APP_KEY=base64:' .env; then
        php artisan key:generate --force || return 1
    fi
    [[ -L public/storage ]] || php artisan storage:link || return 1
    php artisan migrate --database=pgsql_admin --force
}

main() {
    local root=/srv/archivum mode="${1:-}" requested=
    local repo="$root/ArchivumParfums-Hexagonal" web="$root/ArchivumParfums-Web" releases="$root/last-release"
    local api="$repo/archivum-api-hexagonal" branch backend_start backend_target web_start web_target
    local app_url current previous temporary published=
    [[ "$(id -un)" == archivum ]] || { echo "Ejecutar como archivum." >&2; return 1; }
    exec 9>"$root/.deploy.lock"
    flock -w 600 9 || { echo "No se obtuvo el candado de despliegue." >&2; return 1; }

    if [[ "$mode" == --ci ]]; then
        if [[ ! "${SSH_ORIGINAL_COMMAND:-}" =~ ^deploy\ ([0-9a-f]{40})$ ]]; then
            echo "Se esperaba el SHA de Backend aprobado por CI." >&2
            return 1
        fi
        requested="${BASH_REMATCH[1]}"
    elif [[ -n "$mode" && "$mode" != --first ]]; then
        echo "Modo de publicación desconocido." >&2
        return 1
    fi
    branch="$(git -C "$repo" branch --show-current)"
    if [[ -z "$branch" || "$(git -C "$web" branch --show-current)" != main || ( -n "$requested" && "$branch" != main ) ]]; then
        echo "Web debe estar en main y Backend en la rama de publicación (main para CI)." >&2
        return 1
    fi
    git -C "$repo" fetch origin "$branch"
    backend_start="$(git -C "$repo" rev-parse HEAD)"
    backend_target="$(git -C "$repo" rev-parse FETCH_HEAD)"
    if [[ -n "$requested" ]]; then
        if ! git -C "$repo" merge-base --is-ancestor "$requested" "$backend_target"; then
            echo "El SHA aprobado no pertenece a main." >&2
            return 1
        fi
        if git -C "$repo" merge-base --is-ancestor "$requested" "$backend_start"; then
            # El clon puede estar en ese SHA porque una publicación falló a medias: solo cuenta la que respondió en /up.
            [[ ! -f "$releases" ]] || published="$(head -n 1 "$releases" | cut -d' ' -f1)"
            if [[ -n "$published" ]] && git -C "$repo" merge-base --is-ancestor "$requested" "$published"; then
                echo "Ya se publicó el SHA aprobado o uno posterior."
                return 0
            fi
            backend_target="$backend_start"
        else
            backend_target="$requested"
        fi
    fi
    git -C "$web" fetch origin main
    web_start="$(git -C "$web" rev-parse HEAD)"
    web_target="$(git -C "$web" rev-parse FETCH_HEAD)"
    git -C "$repo" merge-base --is-ancestor "$backend_start" "$backend_target"
    git -C "$web" merge-base --is-ancestor "$web_start" "$web_target"
    echo "==> Backend $backend_target y Web $web_target"
    git -C "$repo" merge --ff-only "$backend_target"
    git -C "$repo" submodule update --init --recursive
    git -C "$web" merge --ff-only "$web_target"
    cd "$api"
    if ! install_dependencies || ! prepare_api; then
        echo "Falló la preparación de la API. Se restauran los commits iniciales." >&2
        git -C "$repo" reset --hard "$backend_start"
        git -C "$web" reset --hard "$web_start"
        git -C "$repo" submodule update --init --recursive
        install_dependencies
        return 1
    fi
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

    [[ "$mode" != --first ]] || return 0
    app_url="$(grep '^APP_URL=' .env | cut -d= -f2-)"
    curl -fsS --max-time 15 -o /dev/null "${app_url%/}/up"
    current="$backend_target $web_target"
    previous="$backend_start $web_start"
    [[ ! -f "$releases" ]] || previous="$(head -n 1 "$releases")"
    if [[ "$current" != "$previous" ]]; then
        temporary="$(mktemp "$root/.last-release.XXXXXX")"
        printf '%s\n' "$current" "$previous" > "$temporary"
        mv -f -- "$temporary" "$releases"
    fi
    echo "La API responde en /up."
}
main "$@"; exit
