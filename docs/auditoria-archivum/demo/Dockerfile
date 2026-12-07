# Copia local de ArchivumParfums v-avance2 para la demo de la auditoría (nunca su despliegue).
FROM php:8.4-cli
RUN apt-get update && apt-get install -y --no-install-recommends git unzip libpq-dev postgresql-client python3 curl \
    && docker-php-ext-install pdo_pgsql opcache \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN printf "opcache.enable_cli=1\nopcache.validate_timestamps=0\nmemory_limit=512M\n" > /usr/local/etc/php/conf.d/demo.ini
WORKDIR /app
CMD ["sh", "/kit/demo/arrancar.sh"]
