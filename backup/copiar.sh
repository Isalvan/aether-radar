#!/bin/bash
# Copia cifrada de la base de datos: /copias/radar-<fecha>.dump.age
set -euo pipefail
umask 077

target=/copias
days="${BACKUP_RETENTION_DAYS:-14}"
[[ "${BACKUP_AGE_RECIPIENT:-}" == age1* ]] || { echo "BACKUP_AGE_RECIPIENT debe empezar por age1." >&2; exit 1; }
[[ "$days" =~ ^[1-9][0-9]*$ ]] || { echo "BACKUP_RETENTION_DAYS debe ser un número de días." >&2; exit 1; }

# Una sola copia a la vez: la programada y una a mano no se pisan.
exec 9> "$target/.bloqueo"
flock -n 9 || { echo "Ya hay una copia en marcha." >&2; exit 1; }
find "$target" -name '*.parcial' -delete

# Solo recibe su nombre definitivo si la copia y el cifrado acaban bien.
dump="radar-$(date -u +%Y%m%dT%H%M%SZ).dump.age"
pg_dump --format=custom --no-owner --no-privileges | age -r "$BACKUP_AGE_RECIPIENT" > "$target/$dump.parcial"
mv "$target/$dump.parcial" "$target/$dump"

find "$target" -maxdepth 1 -name 'radar-*.dump.age' ! -name "$dump" -mtime "+$days" -delete
touch "$target/ultima"
echo "Copia $dump. Ocupa $(du -h "$target/$dump" | cut -f1)."
