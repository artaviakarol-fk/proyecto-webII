# Observabilidad: cómo saber si el sistema y las colas funcionan

Tres herramientas, de la más rápida a la más detallada: la ruta de salud (`/health`), el panel de operación (solo superadmin) y el registro (log) con contexto.

## 1. Ruta de salud

`GET /api/v1/health` responde siempre 200 y no pide sesión. Sirve para una revisión rápida o para que un monitor externo la consulte:

```json
{ "status": "ok", "checks": { "app": "ok", "database": "ok", "queue": "ok" }, "checked_at": "2026-12-03T14:00:00-06:00" }
```

| Campo | Valores | Qué significa |
|---|---|---|
| `status` | `ok` / `degraded` | `degraded` si falla la base de datos o la cola |
| `checks.database` | `ok` / `unavailable` | Si la base de datos responde |
| `checks.queue` | `ok` / `delayed` / `unavailable` | `delayed`: el trabajo más viejo lleva más de 5 minutos esperando, o sea el worker está detenido o no da abasto. `unavailable`: no se pudo leer la cola |

La ruta es pública, así que **no muestra** cuántos trabajos hay ni los errores: eso está en el panel.

## 2. Panel de operación (superadmin)

`GET /api/v1/plataforma/operacion` y la tarjeta «Operación» de la pantalla de Plataforma. Solo la ve la cuenta superadmin; el administrador de un negocio recibe 403 y un visitante 401.

Muestra:

- **Estado del sistema** y de la base de datos.
- **Cola:** trabajos pendientes, fallidos y cuánto lleva esperando el más viejo.
- **Errores recientes:** los últimos 10 trabajos que fallaron, con el nombre del trabajo, su cola, la hora y **solo la primera línea del error**. El contenido del trabajo y la traza completa no salen del servidor.

Se eligió construir el panel dentro de la propia aplicación y no usar Laravel Horizon (necesita Redis, y esta cola usa PostgreSQL) ni Laravel Pulse (agrega un paquete, tablas y una pantalla aparte que no encaja con una API y un cliente en Vue). Lee las mismas tablas de la cola (`jobs` y `failed_jobs`), así que no hay nada nuevo que desplegar ni mantener.

## 3. Registro con contexto

Cuando una petición trae un token válido, cada línea del log de esa petición lleva (con `Log::withContext()`):

| Campo | Contenido |
|---|---|
| `usuario_id` | La cuenta que hizo la petición |
| `negocio_id` | Su negocio (no aparece para el superadmin) |
| `rol` | El rol de la cuenta |
| `metodo` y `ruta` | Por ejemplo `GET` y `api/v1/ventas` |
| `request_id` | El identificador de la petición, el mismo que viaja en el encabezado `X-Request-Id` |

El mismo `usuario_id`, `negocio_id` y `rol` viajan con los trabajos que esa petición pone en la cola. Por eso un error del worker se puede rastrear hasta el negocio que lo provocó.

Un trabajo que se queda sin intentos deja además una línea `Un trabajo de la cola falló.` con su nombre, la cola, los intentos y el mensaje.

Los errores no controlados que llegan al manejador de excepciones salen en el mismo log, con este contexto.

## Cómo revisar el sistema en el servidor

```bash
dc ps                                        # los seis contenedores en Up
curl -s https://DOMINIO/api/v1/health        # status "ok"
dc logs --tail 50 queue                      # lo último que hizo el worker
dc exec api php artisan queue:failed         # trabajos que fallaron
dc exec api tail -n 50 storage/logs/laravel.log   # log de la API, con su contexto
```

Si `checks.queue` dice `delayed`, lo primero es `dc restart queue scheduler` y mirar `dc logs --tail 50 queue`.
