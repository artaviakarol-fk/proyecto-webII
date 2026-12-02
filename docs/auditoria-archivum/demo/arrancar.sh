#!/bin/sh
# Corre dentro del contenedor "api". La primera vez instala ArchivumParfums v-avance2 y carga los datos de prueba;
# las siguientes solo levanta el servidor. Todo queda en volúmenes de Docker, fuera de tus carpetas.
set -e
cd /app
if [ ! -d archivum ]; then
  echo "== Descargando ArchivumParfums v-avance2 =="
  git clone -q --depth 1 --branch v-avance2 https://github.com/JAguilar4k/ArchivumParfums-Hexagonal.git archivum
fi
cd archivum/archivum-api-hexagonal
if [ ! -f /app/.instalado ]; then
  echo "== Instalando dependencias y base de datos (tarda varios minutos) =="
  [ -f .env ] || cp .env.example .env
  sed -i 's/^DB_HOST=.*/DB_HOST=db/; s/^APP_ENV=.*/APP_ENV=local/' .env
  rm -f bootstrap/cache/config.php  # si quedó la configuración en caché de una corrida anterior
  composer install --no-scripts --no-interaction --no-progress
  php artisan package:discover -q
  DB_SUPERUSER_PASSWORD=postgres php artisan archivum:install --no-interaction
  touch /app/.instalado
fi
# Como en producción: sin depuración, con la configuración y las rutas en caché.
sed -i 's/^APP_ENV=.*/APP_ENV=staging/; s/^APP_DEBUG=.*/APP_DEBUG=false/; s/^LOG_LEVEL=.*/LOG_LEVEL=warning/; s#^APP_URL=.*#APP_URL=http://localhost:8100#' .env
php artisan config:cache -q && php artisan route:cache -q
cd public
PHP_CLI_SERVER_WORKERS=4 php -S 0.0.0.0:8100 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php > /tmp/servidor.log 2>&1 &
SERVIDOR=$!
until curl -fs http://127.0.0.1:8100/api/v1 > /dev/null; do sleep 1; done
if [ ! -f /app/.datos-listos ]; then
  echo "== Cargando datos de prueba: 200 perfumes y unos 3.000 pedidos =="
  export PGPASSWORD=postgres
  psql -q -h db -U postgres -d archivum_hexagonal -v ON_ERROR_STOP=1 -f /kit/ampliar-datos.sql
  (cd /kit && python3 -B generar-pedidos-citas.py)
  psql -q -h db -U postgres -d archivum_hexagonal -v ON_ERROR_STOP=1 -f /kit/ampliar-pedidos.sql
  touch /app/.datos-listos
fi
echo "== LISTO: la copia de ArchivumParfums responde en http://localhost:8100/api/v1 =="
wait $SERVIDOR
