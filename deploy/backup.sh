#!/usr/bin/env bash
# Respaldo diario de producción. Corre como postgres por el socket local.
set -euo pipefail
umask 077

BACKUP_DIR=/var/backups/archivum
BACKUP_REMOTE=
export TZ=America/Costa_Rica

if [[ "$(id -un)" != postgres ]]; then
    echo "Corra este script como postgres." >&2
    exit 1
fi

if [[ -e /etc/archivum/backup.env ]]; then
    source /etc/archivum/backup.env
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
fi

echo "Respaldo verificado: $BACKUP"
