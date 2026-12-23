#!/bin/bash
# Deja la base de datos como en la copia indicada.
# Necesita la clave privada en /clave y que radar y worker estén parados.
set -euo pipefail

dump="/copias/$(basename "${1:?Uso: restaurar radar-<fecha>.dump.age}")"
[[ -f "$dump" ]] || { echo "No existe esa copia. Hay estas:" >&2; ls /copias | grep dump >&2; exit 1; }
[[ -f /clave ]] || { echo "Falta la clave privada: -v /ruta/clave.txt:/clave:ro" >&2; exit 1; }

others="$(psql -tAc "SELECT count(*) FROM pg_stat_activity WHERE datname = current_database() AND pid <> pg_backend_pid()")"
[[ "$others" == 0 ]] || { echo "La base de datos está en uso. Para antes radar y worker." >&2; exit 1; }

# Se descifra y se lee entera antes de tocar nada.
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
age -d -i /clave -o "$work/dump" "$dump"
pg_restore --no-owner --no-privileges -f "$work/sql" "$work/dump"

# En una sola transacción: o queda como la copia, o como estaba.
{ echo 'DROP SCHEMA public CASCADE; CREATE SCHEMA public;'; cat "$work/sql"; } > "$work/todo.sql"
PGOPTIONS="-c client_min_messages=warning" psql -q -v ON_ERROR_STOP=1 --single-transaction -f "$work/todo.sql" > /dev/null
echo "Base de datos restaurada: $(psql -tAc 'SELECT count(*) FROM account') cuentas y $(psql -tAc 'SELECT count(*) FROM product') productos."
