#!/bin/sh
# Una copia al arrancar y otra cada 24 horas.
trap 'exit 0' TERM INT
while true; do
  copiar || echo "ERROR: la copia ha fallado." >&2
  sleep 86400 &
  wait $!
done
