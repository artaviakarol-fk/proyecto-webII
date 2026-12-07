#!/usr/bin/env bash
# Demo en vivo de la auditoría a ArchivumParfums (Investigación 2, pista 3). Se corre en Git Bash:
#   bash demo.sh preparar   la primera vez, antes de la clase (tarda de 10 a 20 minutos)
#   bash demo.sh antes      la prueba de concepto: la lista de pedidos sin el arreglo
#   bash demo.sh despues    la misma petición con el arreglo del PR #364
#   bash demo.sh volver     deja la copia otra vez como v-avance2, lista para repetir la demo
#   bash demo.sh apagar     apaga los contenedores (los datos se conservan)
set -e
# Sin esto, Git Bash cambia las rutas que empiezan con / (por ejemplo /kit/...) antes de pasarlas a Docker.
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")"
DC="docker compose"

esperar() {
  printf "Esperando a que la copia de ArchivumParfums esté lista"
  until $DC exec -T api test -f /app/.datos-listos 2>/dev/null && curl -fs http://localhost:8100/api/v1 > /dev/null 2>&1; do
    printf "."; sleep 5
  done
  echo " lista."
}

consulta() {
  echo
  echo "== La consulta de pedidos que llegó a PostgreSQL =="
  linea=$($DC logs --no-log-prefix --tail 300 db 2>/dev/null | grep -i 'from "orders"' | grep -iv 'count(' | tail -1 | sed 's/.*execute [^:]*: //; s/.*statement: //')
  echo "$linea" | cut -c1-120
  echo "  ...$(echo "$linea" | grep -io 'order by.*' | cut -c1-120)"
  if echo "$linea" | grep -iq ' limit '; then
    echo "  >> Tiene LIMIT: la base solo envía la página que se muestra."
  else
    echo "  >> NO tiene LIMIT: la base envía TODOS los pedidos de la tienda, aunque se muestren 15."
  fi
}

case "$1" in
  preparar)
    docker info > /dev/null 2>&1 || { echo "Abre Docker Desktop y vuelve a intentar."; exit 1; }
    $DC up -d --build
    # Copia el avance de la instalación a preparar-api.log, para revisarlo sin abrir otra ventana.
    ($DC logs -f --no-log-prefix api > preparar-api.log 2>&1 &)
    echo "La primera vez tarda de 10 a 20 minutos. Para ver el avance: docker compose logs -f api"
    esperar ;;
  antes)
    esperar
    echo "== Prueba de concepto: GET /api/v1/panel/pedidos como la dueña (versión v-avance2) =="
    $DC exec -T api python3 -B /kit/demo/medir.py
    consulta ;;
  despues)
    esperar
    $DC exec -T api sh /kit/demo/arreglo.sh poner
    $DC restart api > /dev/null && esperar
    echo "== La misma petición con el arreglo del PR #364 =="
    $DC exec -T api python3 -B /kit/demo/medir.py
    consulta ;;
  volver)
    $DC exec -T api sh /kit/demo/arreglo.sh quitar
    $DC restart api > /dev/null && esperar ;;
  apagar)
    $DC stop ;;
  *)
    sed -n '2,8p' "$0" ;;
esac
