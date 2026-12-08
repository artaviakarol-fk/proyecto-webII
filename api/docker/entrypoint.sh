#!/bin/sh
set -e

# Dependencias de PHP: solo se instalan cuando faltan o cuando cambió composer.lock.
# Revisarlas en cada arranque tardaba varios minutos con la carpeta montada desde Windows.
LOCK_HASH=$(sha1sum composer.lock | cut -d ' ' -f 1)
if [ ! -f vendor/autoload.php ] || [ "$(cat vendor/.composer-lock-hash 2>/dev/null)" != "$LOCK_HASH" ]; then
    composer install --no-interaction --no-progress
    echo "$LOCK_HASH" > vendor/.composer-lock-hash
fi

# Archivo .env local (no se sube al repositorio)
if [ ! -f .env ]; then
    cp .env.example .env
fi

# Clave de la aplicación, solo si todavía no existe
if ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate --force
fi

# Migraciones contra PostgreSQL
php artisan migrate --database=pgsql_admin --force

# En producción se guardan ya armadas la configuración, las rutas y los eventos, para que cada petición no tenga que
# leerlas de nuevo. En local no: ahí el código cambia seguido y la caché mostraría una versión vieja.
if [ "${APP_ENV:-local}" = "production" ]; then
    php artisan config:cache && php artisan route:cache && php artisan event:cache || echo "caché omitida"
fi

exec "$@"
