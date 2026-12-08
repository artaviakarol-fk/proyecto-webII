# Caddy con el cliente web adentro: construye la aplicación de Vue y la deja en /srv para que Caddy la sirva.
# Se usa solo en producción (docker-compose.prod.yml). El contexto es la raíz del repositorio.

FROM node:24-alpine AS cliente
WORKDIR /app

COPY client/package.json client/package-lock.json ./
# `install` y no `ci`: así no falla si el package-lock quedó un poco atrás del package.json.
RUN npm install --no-audit --no-fund

COPY client/ ./

# Estas variables se meten en el cliente al construirlo (Vite las lee del entorno, y eso pesa más que cualquier .env).
ARG VITE_REVERB_APP_KEY=clave-local
ARG VITE_REVERB_HOST=localhost
ARG VITE_REVERB_PORT=443
ARG VITE_REVERB_SCHEME=https
ARG VITE_NEGOCIO_ID=
ENV VITE_REVERB_APP_KEY=$VITE_REVERB_APP_KEY \
    VITE_REVERB_HOST=$VITE_REVERB_HOST \
    VITE_REVERB_PORT=$VITE_REVERB_PORT \
    VITE_REVERB_SCHEME=$VITE_REVERB_SCHEME \
    VITE_NEGOCIO_ID=$VITE_NEGOCIO_ID

# Solo se empaqueta; los tipos y las pruebas ya los revisó el CI.
RUN npx vite build

FROM caddy:2
COPY --from=cliente /app/dist /srv
