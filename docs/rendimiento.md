# Rendimiento de la API

Cómo se mide cuánto tarda la API, qué se encontró y qué se cambió.

## Cómo medir

Con la API corriendo y el `db:seed` hecho, desde la raíz del repositorio:

```bash
bash scripts/medir-rendimiento.sh          # 20 peticiones por ruta contra http://localhost:8000/api/v1
bash scripts/medir-rendimiento.sh 50       # más peticiones, para una medición más estable
```

El script inicia sesión como `admin@teresita.test`, registra un cliente de prueba y llama varias veces a las rutas principales. Por cada ruta muestra:

- **p50 (mediana):** la mitad de las peticiones tardó menos que esto. Es el tiempo "normal".
- **p95:** el 95 % de las peticiones tardó menos que esto. Muestra las peticiones lentas sin que una sola rara cambie el resultado.
- **peor:** la petición más lenta de la medición.

Además, la prueba `tests/Feature/Performance/QueryCountTest.php` corre en el CI y falla si un listado vuelve a hacer una consulta por cada fila.

## Qué se encontró

Medido con la API en un servidor Linux (PostgreSQL 17, PHP 8.4 con OPcache), 20 peticiones por ruta:

| Ruta | Consultas antes | Consultas después | p50 |
|---|---|---|---|
| `GET /clientes` (página de 15) | 5 + 1 por cliente | 6, sin importar cuántos clientes haya | ~25 ms |
| `GET /catalogo` (página de 15) | 5 + 2 por producto | 7, sin importar cuántos productos haya | ~25 ms |
| `GET /productos`, `/ventas`, `/vencidos`, `/reservas`, `/reportes/cierre-diario` | 4 o 5 | sin cambio | 20–30 ms |
| `POST /tokens` (inicio de sesión) | 11 | sin cambio | ~300 ms |

1. **Consultas repetidas por fila ("N+1").** La lista de clientes de fiado pedía las ampliaciones de límite de cada cliente por separado, y el catálogo pedía los vencidos y los reservados de cada producto por separado. Con 15 filas por página eran 15 o 30 consultas extra. Ahora se piden las de toda la página en una sola consulta agrupada (`ofMany` en los contadores del catálogo y `with('activeIncreases')` en los clientes).
2. **`GET /pagos/pasarelas` respondía 500** cuando una pasarela no tenía llaves (por ejemplo, ONVO sin `ONVO_SECRET_KEY`), y cobrar con esa pasarela daba un "error inesperado". Ahora la pasarela aparece como no configurada y cobrar con ella responde `503` con el mensaje "Esa pasarela de pago no está configurada".
3. **El inicio de sesión tarda unos 300 ms a propósito:** casi todo ese tiempo es bcrypt, que hace lenta cada prueba de contraseña para que adivinarla por fuerza bruta sea muy costoso. No se bajó.

## Por qué en Windows tardaba segundos

En la compu, la API corre en Docker con la carpeta `api/` montada desde Windows. Leer archivos de esa carpeta desde Linux es muy lento, y había dos cosas que leían miles de archivos:

1. **Cada arranque revisaba todas las dependencias** (`composer install`). Con la carpeta montada eso tardaba de 5 a 6 minutos, y mientras tanto la página daba "Error 502". Ahora `docker/entrypoint.sh` solo instala cuando falta `vendor/` o cuando cambió `composer.lock`.
2. **Cada petición leía las dependencias de PHP desde Windows.** Ahora `vendor/` vive en un volumen de Docker (`api_vendor`), dentro de Linux, y la carpeta de Windows solo tiene el código del proyecto. OPcache (ya activo) guarda el código compilado en memoria.

La primera vez después de este cambio, Docker llena el volumen con `composer install` (unos minutos). Los arranques siguientes tardan segundos.

> El volumen `api_vendor` es aparte de la carpeta `api/vendor` de Windows. Para que el editor encuentre las clases de Laravel, `api/vendor` de Windows se sigue llenando con `composer install` en la compu, como antes.

## Mejoras del 7 de diciembre: fotos livianas, caché y carga bajo demanda

Medido en la compu de desarrollo (Windows con Docker, la carpeta `api/` montada desde Windows), con `scripts/medir-rendimiento.sh 30`: 30 peticiones por ruta, mediana (p50) en milisegundos.

| Ruta | Antes (p50) | Después (p50) | Cambio |
|---|---|---|---|
| `GET /usuario` | 144 | 77 | −47 % |
| `GET /negocio` | 147 | 78 | −47 % |
| `GET /productos` | 144 | 82 | −43 % |
| `GET /clientes` | 149 | 81 | −46 % |
| `GET /ventas` | 148 | 80 | −46 % |
| `GET /vencidos` | 149 | 83 | −44 % |
| `GET /reportes/cierre-diario` | 151 | 87 | −42 % |
| `GET /catalogo` | 151 | 86 | −43 % |
| `GET /reservas` | 141 | 80 | −43 % |
| **Promedio de las 9 rutas** | **147** | **82** | **−44 %** |
| `GET /catalogo/{id}/foto` | 204 | 137 | −33 % |

Las mediciones del "después" son con la configuración y las rutas guardadas en caché (`config:cache`, `route:cache`, `event:cache`), que es lo que ahora hace el arranque de la API en producción (`docker/entrypoint.sh`). En local no se activa, porque ahí el código cambia seguido y la caché mostraría una versión vieja.

### Las fotos

Las fotos reales del catálogo pesaban 5 959 KB en total (30 archivos PNG, 199 KB en promedio y hasta 389 KB). Eran el principal costo de la tienda: cada visita las bajaba todas, sin caché y todas a la vez.

| | Antes | Después |
|---|---|---|
| Peso de las 30 fotos | 5 959 KB | 389 KB (−93 %) |
| Peso promedio de una foto | 199 KB | 13 KB |
| Descarga de las 30 fotos a 10 Mbps (calculado) | ≈ 4,8 s | ≈ 0,3 s |
| Descarga de las 30 fotos a 50 Mbps (calculado) | ≈ 1,0 s | ≈ 0,06 s |
| Foto de ejemplo medida con el script | 349 KB | 32 KB |
| Segunda visita a la tienda | las vuelve a bajar | 0 KB (quedan guardadas) |

Qué se cambió:

1. **Formato y tamaño.** Las fotos se guardan en WebP de hasta 400 px (la tarjeta las muestra a unos 150 px), calidad 80. El seeder reemplaza las fotos pesadas que ya estén en la base y borra el archivo viejo.
2. **Caché del navegador.** La API responde la foto con `Cache-Control: private, max-age=86400`: el navegador la guarda un día y no la pide de nuevo. Es `private` porque la foto solo la puede ver quien inició sesión.
3. **Carga bajo demanda.** `AuthImage.vue` baja una foto solo cuando está a menos de 200 px de entrar en pantalla, y no todo el catálogo de una vez. Las fotos ya descargadas se guardan en memoria, así que volver a la tienda las muestra al instante.
4. **Compresión de la respuesta.** Caddy comprime con zstd además de gzip.

> Los tiempos del "antes" y el "después" incluyen el costo de leer archivos desde la carpeta de Windows. En el VPS (Linux, sin carpeta montada) la API ya respondía en unos 25 ms, así que ahí la mejora que más se nota es la de las fotos.

### Moverse entre pantallas

Al saltar de Ventas a Fiado o a Bodega se notaban dos pausas:

1. **La pantalla se bajaba la primera vez que se abría.** Todas las pantallas se cargan "perezosas" (cada una es un archivo aparte, para que el inicio sea liviano). Ahora, cuando la persona ya entró, el cliente baja en segundo plano y de a una las pantallas que su rol puede abrir (`prefetchScreens` en `router/index.ts`), mientras el navegador está libre. Al llegar a ellas, ya están.
2. **Cada pantalla arrancaba en blanco con "Cargando…".** `useAsync` ahora puede recordar el último dato de cada consulta (`composables/useAsync.ts`): al volver a una pantalla se muestra lo último que se vio y, un instante después, los datos frescos lo reemplazan. Siempre se vuelve a pedir al servidor, así que nada queda desactualizado. Se usa en Caja, Ventas, Fiado, Bodega, Pedidos, Cierre diario y Tienda. Esa memoria se borra al cerrar o abrir sesión, para que una cuenta nunca vea lo que cargó otra.

> En desarrollo (`npm run dev`) Vite prepara cada archivo la primera vez que se pide, y en Windows eso es lento. Para una demostración fluida: `npm run build` y luego `npm run preview` (puerto 4173), que sirve la aplicación ya empaquetada.
