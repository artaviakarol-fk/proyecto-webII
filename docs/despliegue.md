# Despliegue en el VPS

La API corre en un VPS con Docker: los mismos contenedores que en local (API y PostgreSQL) más **Caddy**, que recibe el HTTPS con un certificado automático y le pasa las peticiones a la API.

```
Internet ──443──▶ Caddy ──▶ API (Laravel, puerto 8000 interno) ──▶ PostgreSQL (5432 interno)
```

Solo Caddy publica puertos (80 y 443). La API y la base de datos no son accesibles desde internet.

## 1. Preparar el servidor (una sola vez)

Entrar con `ssh ubuntu@IP_DEL_VPS` (o el usuario que indique el correo del proveedor) y ejecutar:

```bash
sudo apt update && sudo apt upgrade -y
sudo ufw allow OpenSSH && sudo ufw allow 80 && sudo ufw allow 443 && sudo ufw --force enable
curl -fsSL https://get.docker.com | sudo sh
sudo usermod -aG docker $USER
exit
```

Volver a entrar con `ssh` para que el permiso de Docker se active.

## 2. Descargar el proyecto y configurarlo

```bash
git clone https://github.com/artaviakarol-fk/proyecto-webII.git
cd proyecto-webII
git checkout main
cp .env.example .env
nano .env
```

En el `.env` de la raíz:

| Variable | Valor |
|---|---|
| `DB_PASSWORD` | Contraseña larga y nueva para el rol de la aplicación |
| `DB_ADMIN_PASSWORD` | Otra contraseña larga y nueva para el dueño del esquema |
| `DOMAIN` | La IP del VPS **con guiones** + `.sslip.io`. Si la IP es `51.79.10.20`: `51-79-10-20.sslip.io` |
| `REVERB_APP_KEY` | Clave pública del tablero en vivo (la usa el navegador). Generar con `openssl rand -hex 16` |
| `REVERB_APP_SECRET` | Secreto de Reverb, nunca se comparte. Generar con `openssl rand -hex 32` |

Guardar con `Ctrl+O`, `Enter` y `Ctrl+X`. Este archivo nunca se sube al repositorio.

## 3. Levantar todo

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build
docker compose -f docker-compose.yml -f docker-compose.prod.yml logs -f api
```

La primera vez tarda unos minutos: construye la imagen, crea los roles de PostgreSQL, instala dependencias, genera la clave y corre las migraciones. Cuando el log diga `Server running on [http://0.0.0.0:8000]`, salir con `Ctrl+C`.

Cargar los dos negocios de demostración (datos ficticios):

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml exec api php artisan db:seed --force
```

### El cliente web también va en el servidor

Caddy no solo reparte la API: también sirve el **cliente web** (la aplicación de Vue). `Caddy.Dockerfile` lo construye al desplegar (`npm install` y `vite build`) y deja los archivos en `/srv`; el `Caddyfile` manda `/api`, `/docs` y el tablero en vivo a su servicio, y cualquier otra ruta abre `index.html`. Así la aplicación completa queda en `https://<DOMAIN>/` y no hace falta correr nada en la compu para presentar.

- La clave y el dominio del tablero en vivo se toman del `.env` de la raíz (`REVERB_APP_KEY` y `DOMAIN`) al construir; si se cambian, hay que volver a desplegar.
- El primer despliegue tarda unos minutos más porque construye el cliente.
- Los clientes nuevos se registran en el negocio de `NEGOCIO_REGISTRO_ID` (opcional en el `.env`; por defecto, Minisúper Teresita de la demostración).
- WhatsApp (extra) **no** corre en el servidor: usa la sesión QR de una compu.

## 4. Comprobar

Con el dominio del `.env`:

- `https://DOMINIO/api/v1/health` → `"status": "ok"` y `"database": "ok"`
- `https://DOMINIO/docs/api` → la documentación de Scramble

Esa es la **dirección pública** que se entrega.

## Despliegue automatizado

Cuando el CI de `main` termina en verde, el workflow `.github/workflows/deploy.yml` entra al VPS por SSH y corre `scripts/desplegar.sh`. Se puede lanzar también a mano desde la pestaña **Actions** (botón *Run workflow*).

El script hace, en este orden:

1. **Respaldo** de la base en `~/respaldos/minisuper-AAAA-MM-DD-HHMM.sql` (se conservan los 10 últimos).
2. **Código nuevo:** `git fetch`, `git checkout main` y `git merge --ff-only`. Guarda en `~/respaldos/ultimo-commit` la versión que había antes.
3. **Reconstruye** las imágenes y **recrea la API**, que corre las migraciones al arrancar.
4. Espera a que `/api/v1/health` diga `"status":"ok"`. Si no lo dice en 90 segundos, **vuelve solo a la versión anterior**.
5. **Recrea el worker de la cola, el scheduler y Reverb**, para que tomen el código nuevo (ese es el reinicio del worker).
6. **Recrea Caddy** solo si cambió el `Caddyfile`: el contenedor sigue viendo el archivo viejo aunque git lo haya reemplazado.

Para correrlo a mano en el servidor: `bash scripts/desplegar.sh` (o `bash scripts/desplegar.sh develop` para probar otra rama).

### Secretos del workflow

En GitHub: *Settings > Secrets and variables > Actions > New repository secret*.

| Secreto | Valor |
|---|---|
| `VPS_HOST` | La IP del servidor |
| `VPS_USER` | El usuario de SSH del servidor |
| `VPS_SSH_KEY` | La llave **privada** de despliegue, completa |

La llave de despliegue es una llave nueva, solo para esto: se crea con `ssh-keygen -t ed25519 -C "despliegue-github" -f despliegue` (sin contraseña), la parte pública (`despliegue.pub`) se agrega a `~/.ssh/authorized_keys` del servidor y la privada se pega en el secreto. Los archivos de la llave no se suben al repositorio ni se comparten por chat.

### Volver a la versión anterior

```bash
bash scripts/volver-atras.sh
```

Pone el servidor en el commit que había antes del último despliegue y reconstruye todo. Vuelve **solo el código**: las migraciones que ya corrieron no se deshacen. Para recuperar los datos de antes del despliegue hay un respaldo en `~/respaldos`:

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml exec -T db psql -U postgres -d minisuper < ~/respaldos/minisuper-AAAA-MM-DD-HHMM.sql
```

(Eso se hace solo para recuperar datos, sobre una base vacía o creada de nuevo: el respaldo trae las tablas completas.)

## Actualizar a mano después de un cambio

```bash
cd proyecto-webII
git pull
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build
```

## Si algo falla

| Síntoma | Qué revisar |
|---|---|
| El navegador no abre el dominio | `docker compose ... ps`: los tres contenedores deben decir `running`. `sudo ufw status` debe permitir 80 y 443 |
| Error de certificado | Caddy tarda hasta un minuto la primera vez. Ver `docker compose ... logs caddy` |
| `database: unavailable` | `docker compose ... logs db`. Si se cambiaron las contraseñas después del primer arranque, hay que borrar el volumen: `docker compose ... down -v` y volver a levantar (se pierden los datos) |
| Error 500 | `docker compose ... logs api` |

## Pagos en el servidor

Además de las llaves de prueba, el `api/.env` del servidor necesita:

| Variable | Valor |
|---|---|
| `PAYPAL_RETURN_URL` | `https://<dominio>/pago/estado` |
| `PAYPAL_CANCEL_URL` | `https://<dominio>/pago` |
| `PAYPAL_WEBHOOK_ID` | El id del webhook creado en la app del sandbox |
| `ONVO_WEBHOOK_SECRET` | El secreto del webhook creado en el panel de ONVO |

Sin las dos primeras, el pago con PayPal se queda cargando. Sin las dos últimas, las notificaciones se rechazan con `401`.

Después de cambiar el `.env` se recrea la API, siempre con los dos archivos de Compose (sin el de producción quedan puertos abiertos y no se usa `APP_ENV=production`):

```bash
sudo docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --no-deps --force-recreate api
```

## Cola de trabajos y scheduler

Además de la API, Docker levanta dos contenedores con el mismo código:

| Servicio | Qué hace |
|---|---|
| `queue` | Worker de la cola (`php artisan queue:work`). Corre los recordatorios de pedidos a proveedores, el vencimiento de las reservas a los 15 minutos y el de las ofertas de la lista de espera. Cada trabajo se reintenta hasta 5 veces (a los 10 s, 1 min y 5 min) y, si se agotan los intentos, queda en `failed_jobs` y el recordatorio queda como `fallido` con su error. |
| `scheduler` | Corre `php artisan schedule:work`, que cada 5 minutos ejecuta `cola:revisar-pendientes`: la red de seguridad que entrega los recordatorios atrasados y vence las reservas si el worker estuvo detenido. |

La cola usa la tabla `jobs` de PostgreSQL (`QUEUE_CONNECTION=database`), así que no hace falta Redis.

Para revisarlos en el servidor:

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml ps            # queue y scheduler en "running"
docker compose -f docker-compose.yml -f docker-compose.prod.yml logs -f queue # lo que procesa el worker
docker compose -f docker-compose.yml -f docker-compose.prod.yml exec api php artisan queue:failed   # trabajos que fallaron
```

Después de cada despliegue hay que reiniciar el worker para que tome el código nuevo:

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml restart queue scheduler reverb
```

## Tablero en vivo (Reverb)

El contenedor `reverb` corre `php artisan reverb:start`, el servidor de websockets del tablero en vivo. Cuando pasa algo en un negocio (una venta cobrada o anulada, una entrada de mercadería, una reserva, un abono o venta a fiado), Laravel le pasa el evento a Reverb por la red interna (`http://reverb:8080`) y Reverb se lo manda a los navegadores del personal que escuchan el canal privado `negocio.{id}`.

| Dónde | Cómo llega el navegador a Reverb |
|---|---|
| Local | `ws://localhost:8080` (puerto publicado por Docker; se cambia con `REVERB_FORWARD_PORT`) |
| Servidor | `wss://DOMAIN` por el 443: Caddy manda `/app/*` y `/apps/*` al contenedor `reverb` |

El canal es privado: para escucharlo, el navegador pide la firma a `POST /api/v1/broadcasting/auth` con el token de la sesión, y la API solo la da al personal activo de ese negocio. Un cliente de la tienda u otro negocio reciben 403.

El cliente web necesita la misma clave en su `.env` (`VITE_REVERB_APP_KEY`, `VITE_REVERB_HOST`, `VITE_REVERB_PORT`, `VITE_REVERB_SCHEME`). Sin la clave, el tablero funciona igual pero solo se actualiza al recargar.

Para revisarlo:

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml logs -f reverb
```


## Google Calendar de los pedidos (extra #36)

Cada negocio puede conectar su propio Google Calendar desde la pantalla **Pedidos**. Cuando agenda un pedido a un proveedor, el worker de la cola crea dos eventos de día completo: el día de hacer el pedido y el de la entrega. Si el pedido se marca como recibido, los eventos quedan con ✔; si se cancela, se borran. Google nunca se llama dentro de la petición: si no responde, el pedido se agenda igual, la cola reintenta y la pantalla muestra "No llegó".

El sistema escribe con **una cuenta de servicio de Google**, que es la misma para todos los negocios. Su llave es un archivo JSON que **nunca se sube al repositorio**.

| Dónde | Ruta de la llave |
|---|---|
| Local | `api/storage/app/google/calendario.json` |
| Servidor | La misma ruta dentro de la carpeta del proyecto en el VPS |

Para subir la llave al VPS desde la compu (Git Bash):

```bash
ssh <usuario>@<ip-del-vps> "mkdir -p proyecto-webII/api/storage/app/google"
scp calendario.json <usuario>@<ip-del-vps>:proyecto-webII/api/storage/app/google/calendario.json
```

La carpeta `api` está montada en los contenedores `api`, `queue` y `scheduler`, así que no hace falta reconstruir la imagen; basta con reiniciar el worker:

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml restart queue
```

Sin la llave, la pantalla de Pedidos dice que Google Calendar no está configurado y todo lo demás funciona igual.

Para conectar el calendario de un negocio:

1. El dueño crea un calendario en Google Calendar.
2. Lo comparte con el correo de la cuenta de servicio, que aparece en la pantalla de Pedidos, con el permiso **"Hacer cambios en los eventos"**.
3. Pega el **ID del calendario** (en "Integrar el calendario") en la pantalla de Pedidos. La API le pregunta a Google si de verdad puede escribir antes de guardarlo.

El scheduler (`cola:revisar-pendientes`, cada 5 minutos) vuelve a encolar los pedidos que esperaron más de 10 minutos y los que fallaron hace más de una hora.
