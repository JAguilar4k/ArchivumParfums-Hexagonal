#!/usr/bin/env bash
# Respaldo diario de producción. Corre como postgres por el socket local.
set -euo pipefail
umask 077

BACKUP_DIR=/var/backups/archivum
BACKUP_REMOTE=
# Días que se conservan en el destino externo (Database #4). Se puede cambiar en backup.env.
BACKUP_REMOTE_RETENTION_DAYS=30
export TZ=America/Costa_Rica

if [[ "$(id -un)" != postgres ]]; then
    echo "Corra este script como postgres." >&2
    exit 1
fi

if [[ -e /etc/archivum/backup.env ]]; then
    source /etc/archivum/backup.env
fi

if [[ ! "$BACKUP_REMOTE_RETENTION_DAYS" =~ ^[1-9][0-9]*$ ]]; then
    echo "BACKUP_REMOTE_RETENTION_DAYS debe ser un número entero de días mayor que cero." >&2
    exit 1
fi

exec 9>"$BACKUP_DIR/.backup.lock"
flock 9

BACKUP="$BACKUP_DIR/archivum-$(date +%Y%m%d).dump"
TEMP_BACKUP="$(mktemp "$BACKUP_DIR/.archivum-XXXXXXXX")"
trap 'rm -f -- "$TEMP_BACKUP"' EXIT

# FORCE ROW LEVEL SECURITY impide que archivum_owner lea todos los datos.
pg_dump --host=/var/run/postgresql --port=5432 --username=postgres --no-password \
    --dbname=archivum_hexagonal --format=custom --file="$TEMP_BACKUP"
pg_restore --list "$TEMP_BACKUP" >/dev/null
mv -f -- "$TEMP_BACKUP" "$BACKUP"

find "$BACKUP_DIR" -maxdepth 1 -type f -name 'archivum-*.dump' ! -newermt '14 days ago' -delete

if [[ -n "$BACKUP_REMOTE" ]]; then
    rclone copy -- "$BACKUP" "$BACKUP_REMOTE"
    # Retención externa: solo después de una copia exitosa, así siempre queda la del día.
    rclone delete --min-age "${BACKUP_REMOTE_RETENTION_DAYS}d" --include 'archivum-*.dump' -- "$BACKUP_REMOTE"
fi

echo "Respaldo verificado: $BACKUP"
