Auditoría de la Investigación 2, pista 3 (Rendimiento y costo), sobre `v-avance2` (`dd2f31c2`).

**Dónde**

`GET /api/v1/panel/pedidos`:
- `BusinessOrderController::index` → `ListBusinessOrders` → `EloquentOrderRepository::all()`.
- `all()` ejecuta `->get()` sin `LIMIT` y carga todas las líneas de cada pedido.
- Después, el controlador recorta la página con `array_slice` y calcula el total con `count()` en PHP.

El mismo patrón está en `CustomerOrderController::index` (`/cuenta/pedidos`) y en `CustomerAppointmentController::index` (`/cuenta/citas`).

**Cómo reproducirlo** (en una copia local)

1. Tener unos 3.000 pedidos en la tienda de demostración. Los scripts están en `docs/auditoria-archivum/` del repo del equipo auditor.
2. Iniciar sesión como `duena@archivumparfums.test`.
3. Pedir la lista de pedidos:
   ```bash
   curl -s -o /dev/null -w "%{http_code} %{time_total}s %{size_download}B\n" -H "Accept: application/json" -H "Authorization: Bearer $TOKEN" http://127.0.0.1:8100/api/v1/panel/pedidos
   ```
4. Con `log_statement=all`, revisar la consulta de `orders` en el registro de PostgreSQL.

**Resultado**

- `200 0.85s 24951B`, con 15 pedidos y `meta.total = 3015`.
- La consulta de `orders` no tiene `LIMIT`, y después se leen las 12.060 líneas de los 3.015 pedidos.
- Con 45 pedidos, la misma página tarda 40 ms.
- Con k6, el p95 de esta ruta es de 1,23 s con 10 usuarios y de 4,8 s con 30.
- Con 30 usuarios, la capacidad total del servidor baja de 91 a 52 peticiones por segundo, porque esta ruta ocupa los procesos de PHP.

**Impacto**

La pantalla principal de la dueña se vuelve más lenta cada mes, aunque siempre muestre 15 pedidos. Bajo carga, también retrasa a las personas clientas de la vitrina.

**Recomendación**

- Paginar en la base con `count()` y `offset()/limit()`, como ya lo hace `PostgresBottleReader::page()`.
- Para las listas del cliente, que juntan varias tiendas, usar una sola consulta ordenada con `LIMIT` o una paginación por cursor.

Enviamos un PR que corrige `panel/pedidos`, con una prueba que falla antes del arreglo.

---
Informe completo de la auditoría (equipo Minisúper Teresita): https://github.com/artaviakarol-fk/proyecto-webII/blob/develop/docs/auditoria-equipo-archivum.md
