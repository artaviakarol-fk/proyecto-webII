# Archivos de la auditoría a ArchivumParfums (pista 3)

Scripts y resultados para repetir las mediciones del informe [`../auditoria-equipo-archivum.md`](../auditoria-equipo-archivum.md). Todo se ejecuta sobre una **copia local** de la etiqueta `v-avance2`, nunca contra el despliegue del equipo.

## Preparar la copia

1. Clonar la etiqueta e instalar la API como dice su README. Hace falta PostgreSQL 18, porque las migraciones usan `uuidv7()`.
   ```bash
   git clone --branch v-avance2 https://github.com/JAguilar4k/ArchivumParfums-Hexagonal.git
   cd ArchivumParfums-Hexagonal/archivum-api-hexagonal
   composer install    # corre php artisan archivum:install
   ```
2. Ponerla en modo parecido a producción, sin el redireccionamiento a HTTPS:
   - en `.env`: `APP_ENV=staging`, `APP_DEBUG=false`, `LOG_LEVEL=warning` y `APP_URL=http://127.0.0.1:8100`;
   - después: `php artisan config:cache && php artisan route:cache`.
3. Levantarla con 4 procesos y OPcache:
   ```bash
   cd public && PHP_CLI_SERVER_WORKERS=4 php -d opcache.enable_cli=1 -S 127.0.0.1:8100 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
   ```
4. Cargar los datos de prueba, todos ficticios y solo en la copia, en este orden:
   ```bash
   psql -U postgres -d archivum_hexagonal -f ampliar-datos.sql   # 196 perfumes más
   python3 generar-pedidos-citas.py                              # 45 pedidos y citas por la API
   psql -U postgres -d archivum_hexagonal -f ampliar-pedidos.sql # unos 3.000 pedidos
   ```

## Medir

| Qué | Cómo |
|---|---|
| Consultas, tiempo y tamaño por ruta | Activar `log_statement='all'` en PostgreSQL. Después: `python3 consultas.py <etiqueta>`. Lee el registro de PostgreSQL; ajustar `LOG` al archivo de registro propio. |
| Carga (p95 por ruta) | Desactivar `log_statement`. Después: `k6 run -e VUS=10 -e DURACION=60s carga.js`, y repetir con `VUS=30`. |
| Tamaño del prompt de la IA | `php artisan tinker --execute="require 'medir-prompt.php';"`. No llama al proveedor. |
| Índice faltante | `EXPLAIN ANALYZE` de la consulta de líneas que está en el hallazgo 3 del informe. |

## Resultados guardados

En [`resultados/`](resultados/):

- `consultas-*.json`: una medición por cada estado de los datos.
- `k6-*.json`: resumen de cada prueba de carga, antes y después del arreglo.
- `arreglo-paginacion.patch`: el cambio de código del PR, que se aplicó a la copia para medir el "después".
