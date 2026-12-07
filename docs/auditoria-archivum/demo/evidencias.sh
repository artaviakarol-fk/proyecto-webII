#!/usr/bin/env bash
# Repite las mediciones del informe sobre la copia local y guarda una captura de la ventana después de cada una,
# en docs/auditoria-archivum/evidencias/. Se corre con evidencias.bat, con la copia ya preparada. Tarda unos 8 minutos.
# Mientras corre, no cambie de ventana: la captura toma la ventana que está al frente.
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")"
DC="docker compose"
REPO=JAguilar4k/ArchivumParfums-Hexagonal
API=/app/archivum/archivum-api-hexagonal
PSQL="$DC exec -T db psql -U postgres -d archivum_hexagonal"
mkdir -p ../evidencias
CAPTURA=$(cygpath -w "$PWD/captura.ps1")

# Muestra el comando y lo ejecuta.
ejecutar() { printf '\n$ %s\n' "$*"; eval "$*"; }
nueva() { clear; }
capturar() { sleep 2; powershell.exe -NoProfile -ExecutionPolicy Bypass -File "$CAPTURA" "$(cygpath -w "$PWD/../evidencias/$1.png")"; echo "$(date +%T) $1" >> evidencias.log; }
esperar() {
  until $DC exec -T api test -f /app/.datos-listos 2>/dev/null && curl -fs http://localhost:8100/api/v1 > /dev/null 2>&1; do sleep 3; done
}
reiniciar() { $DC restart api > /dev/null; esperar; }
k6() {  # k6 en un contenedor, en la misma red que la copia; muestra la mediana y el p95 de cada ruta y la capacidad
  printf '\n$ docker run --rm -i --network auditoria-archivum_default grafana/k6 run --quiet --summary-trend-stats "med,p(95)" \\\n    -e BASE=http://api:8100/api/v1 -e VUS=%s -e DURACION=30s - < ../carga.js\n' "$1"
  docker run --rm -i --network auditoria-archivum_default grafana/k6 run --quiet --no-color --summary-trend-stats "med,p(95)" \
    -e BASE=http://api:8100/api/v1 -e VUS="$1" -e DURACION=30s - < ../carga.js > k6.txt 2> /dev/null
  grep -E '\{ name:|http_req_failed\.|http_reqs\.|http_req_duration\.' k6.txt
}
_consulta() {
  linea=$($DC logs --no-log-prefix --tail 400 db 2>/dev/null | grep -i 'from "orders"' | grep -iv 'count(' | tail -1 | sed 's/.*execute [^:]*: //; s/.*statement: //')
  echo "$linea" | fold -w 110
}

paso_01() {
  nueva
  ejecutar "gh issue list -R $REPO --author Jania02 --state all"
  ejecutar "gh pr list -R $REPO --author Jania02 --state all"
  ejecutar "gh pr checks 364 -R $REPO"
  capturar 01-github
}
paso_02() {
  nueva
  ejecutar "$DC ps --format 'table {{.Service}}\t{{.Image}}\t{{.Status}}\t{{.Ports}}'"
  ejecutar "$DC exec -T api git -C /app/archivum describe --tags"
  ejecutar "$DC exec -T api php -r 'echo PHP_VERSION, PHP_EOL;'"
  ejecutar "$PSQL -c \"select (select count(*) from perfumes) as perfumes, (select count(*) from orders) as pedidos, (select count(*) from order_lines) as lineas_de_pedido\""
  capturar 02-entorno
}
paso_03() {  # también hace la 04
  $DC logs -f --no-log-prefix --since 1s db > .pg.log 2>&1 &
  REGISTRO=$!
  sleep 3
  nueva
  ejecutar "$DC exec -T -e PG_LOG=/kit/demo/.pg.log -e PG_LOG_ESPERA=1 api python3 -B /kit/consultas.py"
  capturar 03-consultas-por-peticion
  nueva
  ejecutar "$DC exec -T -e PG_LOG=/kit/demo/.pg.log -e PG_LOG_ESPERA=1 api python3 -B /kit/n-mas-1.py"
  capturar 04-n-mas-1
  kill $REGISTRO 2>/dev/null; rm -f .pg.log
}
paso_05() {
  nueva
  ejecutar "$PSQL -At -c \"select string_agg(indexdef, E'\\\\n') from pg_indexes where tablename = 'order_lines'\""
  ejecutar "$PSQL -c \"explain (analyze, costs off, buffers off) select * from order_lines where order_id = any(array(select id from orders order by created_at desc limit 15))\""
  capturar 05-explain-order-lines
}
paso_06() {
  nueva
  ejecutar "$DC exec -T api sh -c 'cd $API && php artisan tinker --execute=\"require \\\"/kit/medir-prompt.php\\\";\"'"
  capturar 06-tamano-del-prompt
}
paso_07() { nueva; k6 10; capturar 07-k6-10-usuarios-antes; }
paso_08() { nueva; k6 30; capturar 08-k6-30-usuarios-antes; }
paso_09() {
  nueva
  ejecutar "$DC exec -T api python3 -B /kit/demo/medir.py"
  ejecutar "$DC logs --no-log-prefix --tail 400 db | grep 'from \"orders\"' | grep -v 'count(' | tail -1 | fold -w 112"
  capturar 09-prueba-de-concepto-antes
}
paso_10() {  # pone el arreglo
  nueva
  ejecutar "$DC exec -T api sh /kit/demo/arreglo.sh poner"
  ejecutar "$DC restart api"
  esperar
  ejecutar "$DC exec -T api python3 -B /kit/demo/medir.py"
  ejecutar "$DC logs --no-log-prefix --tail 400 db | grep 'from \"orders\"' | grep -v 'count(' | tail -1 | fold -w 112"
  capturar 10-prueba-de-concepto-despues
}
paso_11() { nueva; k6 10; capturar 11-k6-10-usuarios-despues; }
paso_12() { nueva; k6 30; capturar 12-k6-30-usuarios-despues; }
paso_13() {  # también hace la 14
  $DC exec -T api sh /kit/demo/arreglo.sh quitar > /dev/null
  $DC exec -T api git -C /app/archivum apply --include='*OrderEndpointsTest.php' /kit/pr-paginar-pedidos.patch
  nueva
  ejecutar "$DC exec -T api sh -c 'cd $API && APP_CONFIG_CACHE=/tmp/sin-cache.php php artisan test --filter=\"reads from the database only the page\"' | tail -25"
  capturar 13-prueba-automatizada-antes
  $DC exec -T api git -C /app/archivum apply -R --include='*OrderEndpointsTest.php' /kit/pr-paginar-pedidos.patch
  $DC exec -T api sh /kit/demo/arreglo.sh poner > /dev/null
  nueva
  ejecutar "$DC exec -T api sh -c 'cd $API && APP_CONFIG_CACHE=/tmp/sin-cache.php php artisan test --filter=\"reads from the database only the page\"' | tail -12"
  capturar 14-prueba-automatizada-despues
}

paso_15() {  # la recomendación de H-03: el índice se crea, se mide y se borra
  nueva
  ejecutar "$PSQL -c \"create index auditoria_order_lines_pedido on order_lines (business_id, order_id)\""
  ejecutar "$PSQL -c \"explain (analyze, costs off, buffers off) select * from order_lines where order_id = any(array(select id from orders order by created_at desc limit 15))\" | head -4"
  ejecutar "$PSQL -c \"drop index auditoria_order_lines_pedido\""
  capturar 15-explain-con-indice
}
paso_16() {  # la recomendación de H-02: el mismo prompt con 40 candidatos
  nueva
  ejecutar "$DC exec -T api sh -c 'cd $API && php artisan tinker --execute=\"require \\\"/kit/medir-prompt.php\\\";\"'"
  ejecutar "$DC exec -T -e CANDIDATOS=40 api sh -c 'cd $API && php artisan tinker --execute=\"require \\\"/kit/medir-prompt.php\\\";\"'"
  capturar 16-prompt-con-40-candidatos
}

: > evidencias.log
echo "Preparando la copia (versión v-avance2)..."
$DC exec -T api sh /kit/demo/arreglo.sh quitar | grep -q quitado && reiniciar
esperar
docker pull -q grafana/k6 > /dev/null
# Sin argumentos toma todas las capturas; con números, solo esas (por ejemplo: bash evidencias.sh 07 08).
PASOS="${*:-$(cat .pasos 2>/dev/null)}"
PASOS="${PASOS:-01 02 03 05 06 07 08 09 10 11 12 13 15 16}"
rm -f .pasos
for n in $PASOS; do "paso_$n"; done

echo
echo "Dejando la copia como v-avance2 para la demo..."
$DC exec -T api sh /kit/demo/arreglo.sh quitar > /dev/null
reiniciar
rm -f k6.txt
echo "LISTO: las capturas están en docs/auditoria-archivum/evidencias/"
