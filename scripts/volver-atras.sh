#!/usr/bin/env bash
# Vuelve el servidor a la versión que había antes del último despliegue (la guarda desplegar.sh en
# ~/respaldos/ultimo-commit). Uso, en el VPS:
#   bash scripts/volver-atras.sh
#
# Vuelve solo el código. Las migraciones que ya corrieron no se deshacen: si hiciera falta recuperar los datos, el
# respaldo de antes del despliegue está en ~/respaldos (ver docs/despliegue.md).
set -euo pipefail

volver() {
    local raiz
    raiz="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
    cd "$raiz"
    # shellcheck source=scripts/lib-despliegue.sh
    source "$raiz/scripts/lib-despliegue.sh"

    local archivo="$HOME/respaldos/ultimo-commit"
    if [ ! -f "$archivo" ]; then
        echo "No hay una versión anterior guardada (falta $archivo)." >&2
        exit 1
    fi
    local anterior
    anterior="$(cat "$archivo")"

    echo "==> Volviendo a ${anterior:0:7}"
    git checkout "$anterior"
    if levantar "si"; then
        echo "==> Servidor de vuelta en ${anterior:0:7}."
    else
        echo "!! La versión anterior tampoco quedó sana. Revisar: docker compose ... logs api" >&2
        exit 1
    fi
}

volver
exit
