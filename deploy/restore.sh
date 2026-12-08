#!/usr/bin/env bash
# Restaura un respaldo en una base nueva del PostgreSQL local. Corre con sudo.
set -euo pipefail

if [[ $# -ne 2 || $EUID -ne 0 ]]; then
    echo "Uso: sudo bash $0 <archivo.dump> <base_nueva>" >&2
    exit 1
fi

API_DIR="$(cd -- "$(dirname -- "$0")/../archivum-api-hexagonal" && pwd)"
BACKUP="$(realpath -- "$1")"
TARGET_DB="$2"

if [[ "$TARGET_DB" == archivum_hexagonal || ! "$TARGET_DB" =~ ^[a-z_][a-z0-9_]{0,62}$ ]]; then
    echo "Indique un nombre de base distinto de archivum_hexagonal, en minúsculas y de hasta 63 caracteres." >&2
    exit 1
fi

cd /
postgres() {
    local command="$1"
    shift
    sudo -H -u postgres -- "$command" --host=/var/run/postgresql --port=5432 --username=postgres --no-password "$@"
}
psql_admin() {
    postgres psql -X -v ON_ERROR_STOP=1 "$@"
}

EXISTS="$(psql_admin --dbname=postgres -At -v target_db="$TARGET_DB" <<'SQL'
SELECT 1 FROM pg_database WHERE datname = :'target_db';
SQL
)"
if [[ -n "$EXISTS" ]]; then
    echo "La base $TARGET_DB ya existe." >&2
    exit 1
fi

pg_restore --list "$BACKUP" >/dev/null

# roles.sql también crea las bases de producción y pruebas. Ejecute solo el CREATE ROLE que falte.
for role in archivum_owner archivum_app archivum_maintenance; do
    EXISTS="$(psql_admin --dbname=postgres -At -c "SELECT 1 FROM pg_roles WHERE rolname = '$role';")"
    if [[ -z "$EXISTS" ]]; then
        ROLE_SQL="$(sed -n "/^CREATE ROLE $role /p" "$API_DIR/database/migrations/roles.sql")"
        [[ -n "$ROLE_SQL" ]] || { echo "Falta la definición de $role en roles.sql." >&2; exit 1; }
        echo "Indique la contraseña de $role que usa la configuración de Laravel."
        printf '%s\n' "SET password_encryption = 'scram-sha-256';" "$ROLE_SQL" |
            psql_admin --dbname=postgres --single-transaction -v owner_password= -v app_password= -v maintenance_password= \
                -f - -c "\\password $role"
    fi
done

echo "==> Restaurando en $TARGET_DB"
postgres createdb --template=template0 --owner=archivum_owner "$TARGET_DB"
psql_admin --dbname=postgres -v target_db="$TARGET_DB" <<'SQL'
REVOKE ALL ON DATABASE :"target_db" FROM PUBLIC;
GRANT CONNECT ON DATABASE :"target_db" TO archivum_app, archivum_maintenance;
SQL

postgres pg_restore --dbname="$TARGET_DB" --no-owner --role=archivum_owner --single-transaction < "$BACKUP"

echo "==> Estado de las migraciones"
cd "$API_DIR"
# Use una ruta de caché inexistente para que Laravel lea DB_DATABASE aunque producción tenga config:cache.
CACHE_DIR="$(mktemp -d)"
trap 'rmdir -- "$CACHE_DIR"' EXIT
sudo -H -u archivum -- env APP_CONFIG_CACHE="$CACHE_DIR/config.php" DB_DATABASE="$TARGET_DB" \
    php artisan migrate:status --database=pgsql_admin

echo "==> Conteo de perfumes por tienda"
psql_admin --dbname="$TARGET_DB" <<'SQL'
SELECT b.id AS business_id, count(p.id) AS perfumes
FROM public.businesses AS b
LEFT JOIN public.perfumes AS p ON p.business_id = b.id
GROUP BY b.id
ORDER BY b.id;
SQL
