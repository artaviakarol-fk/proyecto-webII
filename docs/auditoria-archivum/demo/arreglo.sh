#!/bin/sh
# Pone o quita el arreglo del PR #364 en la copia de la demo. Uso: sh arreglo.sh poner|quitar
set -e
cd /app/archivum
[ -f /kit/pr-paginar-pedidos.patch ] || { echo "No se encontró docs/auditoria-archivum/pr-paginar-pedidos.patch"; exit 1; }
case "$1" in
  poner)  git apply --check /kit/pr-paginar-pedidos.patch 2>/dev/null && git apply /kit/pr-paginar-pedidos.patch && echo "Arreglo del PR #364 aplicado." || echo "El arreglo ya estaba aplicado." ;;
  quitar) git apply -R --check /kit/pr-paginar-pedidos.patch 2>/dev/null && git apply -R /kit/pr-paginar-pedidos.patch && echo "Arreglo quitado: la copia vuelve a v-avance2." || echo "La copia ya estaba en v-avance2." ;;
esac
