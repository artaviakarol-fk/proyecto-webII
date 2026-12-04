#!/usr/bin/env bash
# Despliegue en el VPS. Uso, desde la carpeta del proyecto en el servidor:
#   bash scripts/desplegar.sh [rama]        (por defecto, main)
#
# 1. Respalda la base de datos en ~/respaldos (se conservan los 10 últimos).
# 2. Trae el código de la rama y guarda cuál era la versión anterior.
# 3. Reconstruye las imágenes y recrea la API (que corre las migraciones al arrancar), el worker, el scheduler y Reverb.
# 4. Comprueba /api/v1/health. Si no responde "ok", vuelve solo a la versión anterior.
#
# Todo va dentro de una función que se llama al final: bash lee el archivo completo antes de ejecutar, así que el script
# puede actualizarse a sí mismo con el git pull sin romper la ejecución.
set -euo pipefail

desplegar() {
    local rama="${1:-main}"
    local raiz
    raiz="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
    cd "$raiz"
    # shellcheck source=scripts/lib-despliegue.sh
    source "$raiz/scripts/lib-despliegue.sh"

    mkdir -p "$HOME/respaldos"
    local anterior
    anterior="$(git rev-parse HEAD)"

    echo "==> Respaldo de la base de datos"
    local archivo="$HOME/respaldos/minisuper-$(date +%F-%H%M).sql"
    dc exec -T db sh -c 'pg_dump -U postgres -w -f /tmp/respaldo.sql minisuper'
    sudo docker cp "$(dc ps -q db):/tmp/respaldo.sql" "$archivo"
    dc exec -T db rm -f /tmp/respaldo.sql
    sudo chown "$USER" "$archivo"
    ls -1t "$HOME"/respaldos/minisuper-*.sql | tail -n +11 | xargs -r rm -f
    echo "Respaldo: $archivo ($(du -h "$archivo" | cut -f1))"

    echo "==> Código de la rama $rama"
    git fetch --tags origin
    git checkout "$rama"
    git merge --ff-only "origin/$rama"
    echo "$anterior" > "$HOME/respaldos/ultimo-commit"
    local nuevo
    nuevo="$(git rev-parse HEAD)"
    echo "Versión anterior: ${anterior:0:7}  ->  nueva: ${nuevo:0:7}"

    local caddy="no"
    if ! git diff --quiet "$anterior" "$nuevo" -- Caddyfile; then
        caddy="si"
    fi

    echo "==> Reconstruir y levantar"
    if ! levantar "$caddy"; then
        echo "!! La API no quedó sana. Se vuelve a la versión anterior." >&2
        bash "$raiz/scripts/volver-atras.sh"
        exit 1
    fi

    echo "==> Listo: ${nuevo:0:7} desplegado y sano."
}

desplegar "$@"
exit
