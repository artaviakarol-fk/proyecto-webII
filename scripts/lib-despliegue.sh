#!/usr/bin/env bash
# Funciones que comparten desplegar.sh y volver-atras.sh. Se ejecutan en el VPS, dentro de la carpeta del proyecto.

# docker compose con los dos archivos de producción. Se usa sudo porque el usuario del servidor no está en el grupo docker.
dc() {
    sudo docker compose -f docker-compose.yml -f docker-compose.prod.yml "$@"
}

# Espera a que /api/v1/health diga "ok" (hasta 90 segundos): la API tarda en instalar dependencias y migrar al arrancar.
# Se consulta desde el servidor por la dirección pública (DOMAIN del .env), así se prueba también Caddy. No se usa
# `docker compose exec ... | grep`: en este servidor compose exec se queda colgado cuando su salida va a un pipe.
esperar_salud() {
    local dominio intento
    dominio="$(grep '^DOMAIN=' .env | cut -d= -f2)"
    for intento in $(seq 1 30); do
        if curl -fsS -m 5 "https://$dominio/api/v1/health" 2>/dev/null | grep -q '"status":"ok"'; then
            return 0
        fi
        sleep 3
    done
    return 1
}

# Recrea la API y espera su salud; después recrea el worker de la cola, el scheduler y Reverb para que tomen el código
# nuevo (recrear el worker es el reinicio que la cola necesita). Caddy se recrea cuando cambió su Caddyfile (o si se pide),
# porque el contenedor sigue viendo el archivo viejo aunque git lo haya reemplazado.
levantar() {
    local recrear_caddy="$1"
    dc build
    dc up -d --no-deps --force-recreate api
    if ! esperar_salud; then
        return 1
    fi
    dc up -d --no-deps --force-recreate queue scheduler reverb
    if [ "$recrear_caddy" = "si" ]; then
        dc up -d --no-deps --force-recreate caddy
    fi
    dc ps
}
