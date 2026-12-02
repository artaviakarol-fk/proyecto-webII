#!/usr/bin/env bash
# Vuelve a instalar la copia y a cargar los datos de prueba, sin descargar nada de nuevo.
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")"
DC="docker compose"
API=/app/archivum/archivum-api-hexagonal
{
echo "== Configuración de pruebas =="
$DC exec -T api sh -c "cd $API && grep -n 'DB_' phpunit.xml; ls -a | grep env; grep -n '^DB_' .env"
$DC exec -T db psql -U postgres -At -c "select datname from pg_database"
echo "== Reinstalando =="
$DC stop api
$DC run --rm --no-deps -T api sh -c "rm -f /app/.instalado /app/.datos-listos; cd /app/archivum && git checkout -q -- . && git clean -qfd archivum-api-hexagonal/src archivum-api-hexagonal/tests"
$DC up -d api
} > reparar.log 2>&1
($DC logs -f --no-log-prefix --since 1s api >> reparar.log 2>&1 &)
until $DC exec -T api test -f /app/.datos-listos 2>/dev/null; do sleep 5; done
$DC exec -T db psql -U postgres -d archivum_hexagonal -c "select (select count(*) from perfumes) perfumes, (select count(*) from orders) pedidos" >> reparar.log 2>&1
echo "== REPARADO ==" >> reparar.log
