# Textos de los issues y del pull request para ArchivumParfums

Se publican en el repositorio del equipo auditado: [JAguilar4k/ArchivumParfums-Hexagonal](https://github.com/JAguilar4k/ArchivumParfums-Hexagonal). Ninguno es crítico, así que se pueden publicar directamente. Aun así, la regla 5 de la investigación pide avisar al equipo antes de la presentación.

---

## Issue 1

**Título:** `[Media] La lista de pedidos del panel lee todos los pedidos y pagina en PHP`

**Cuerpo:**

> Auditoría de la Investigación 2, pista 3 (Rendimiento y costo), sobre `v-avance2` (`dd2f31c2`).
>
> **Dónde**
>
> `GET /api/v1/panel/pedidos`:
> - `BusinessOrderController::index` → `ListBusinessOrders` → `EloquentOrderRepository::all()`.
> - `all()` ejecuta `->get()` sin `LIMIT` y carga todas las líneas de cada pedido.
> - Después, el controlador recorta la página con `array_slice` y calcula el total con `count()` en PHP.
>
> El mismo patrón está en `CustomerOrderController::index` (`/cuenta/pedidos`) y en `CustomerAppointmentController::index` (`/cuenta/citas`).
>
> **Cómo reproducirlo** (en una copia local)
>
> 1. Tener unos 3.000 pedidos en la tienda de demostración. Los scripts están en `docs/auditoria-archivum/` del repo del equipo auditor.
> 2. Iniciar sesión como `duena@archivumparfums.test`.
> 3. Pedir la lista de pedidos:
>    ```bash
>    curl -s -o /dev/null -w "%{http_code} %{time_total}s %{size_download}B\n" -H "Accept: application/json" -H "Authorization: Bearer $TOKEN" http://127.0.0.1:8100/api/v1/panel/pedidos
>    ```
> 4. Con `log_statement=all`, revisar la consulta de `orders` en el registro de PostgreSQL.
>
> **Resultado**
>
> - `200 0.85s 24951B`, con 15 pedidos y `meta.total = 3015`.
> - La consulta de `orders` no tiene `LIMIT`, y después se leen las 12.060 líneas de los 3.015 pedidos.
> - Con 45 pedidos, la misma página tarda 40 ms.
> - Con k6, el p95 de esta ruta es de 1,23 s con 10 usuarios y de 4,8 s con 30.
> - Con 30 usuarios, la capacidad total del servidor baja de 91 a 52 peticiones por segundo, porque esta ruta ocupa los procesos de PHP.
>
> **Impacto**
>
> La pantalla principal de la dueña se vuelve más lenta cada mes, aunque siempre muestre 15 pedidos. Bajo carga, también retrasa a las personas clientas de la vitrina.
>
> **Recomendación**
>
> - Paginar en la base con `count()` y `offset()/limit()`, como ya lo hace `PostgresBottleReader::page()`.
> - Para las listas del cliente, que juntan varias tiendas, usar una sola consulta ordenada con `LIMIT` o una paginación por cursor.
>
> Enviamos un PR que corrige `panel/pedidos`, con una prueba que falla antes del arreglo.

---

## Issue 2

**Título:** `[Media] El recomendador envía el catálogo completo al modelo en cada consulta`

**Cuerpo:**

> Auditoría de la Investigación 2, pista 3 (Rendimiento y costo), sobre `v-avance2` (`dd2f31c2`).
>
> **Dónde**
>
> `POST /api/v1/tiendas/{tienda}/recomendaciones`:
> - `ShowcaseRecommendableCatalog::perfumes()` lee todos los perfumes visibles, sin límite.
> - `RecommendationAgent::instructions()` los pone en JSON dentro del prompt.
>
> **Cómo reproducirlo** (sin llamar al proveedor)
>
> 1. Tener 200 perfumes visibles en la copia local.
> 2. Armar el prompt igual que el agente y medirlo, con `medir-prompt.php` del repo del equipo auditor.
>
> **Resultado**
>
> `perfumes=200 caracteres=81670 tokens_aprox=20417`. Cada perfume agrega unos 100 tokens.
>
> **Impacto**
>
> Con `gemini-3.5-flash-lite` (US$0,30 por millón de tokens de entrada y US$2,50 por millón de salida), cada recomendación cuesta cerca de US$0,007: unos **US$7 por cada mil recomendaciones**. Eso equivale a unas 200.000 peticiones normales al VPS.
>
> En la capa gratuita, un prompt grande agota la cuota antes. Cuando eso pasa, se usa el recomendador por reglas (R50) en lugar de la IA.
>
> **Recomendación**
>
> - Filtrar candidatos antes de llamar al modelo, por notas, familia o presupuesto, con un máximo de unos 40.
> - Enviar solo los campos que el modelo usa.
> - Registrar en el log los tokens de cada respuesta.

---

## Issue 3

**Título:** `[Baja] order_lines no tiene índice por pedido`

**Cuerpo:**

> Auditoría de la Investigación 2, pista 3 (Rendimiento y costo), sobre `v-avance2` (`dd2f31c2`).
>
> **Dónde**
>
> Tabla `order_lines`. La llave foránea `(order_id, business_id)` no tiene un índice que la respalde; solo hay índices en `id` y en `(id, business_id)`.
>
> **Cómo reproducirlo**
>
> ```sql
> EXPLAIN ANALYZE
> SELECT * FROM order_lines
> WHERE business_id = '<tienda>' AND order_id IN (<15 ids>);
> ```
>
> **Resultado**
>
> `Seq Scan on order_lines ... rows=60 ... Rows Removed by Filter: 12000`. Recorre 12.060 filas para devolver 60, en 0,9 ms.
>
> **Impacto**
>
> Hoy no se nota. El costo crece con el total de líneas de la tienda en cada lectura de un pedido y en el borrado en cascada desde `orders`.
>
> **Recomendación**
>
> - Crear un índice en `order_lines (business_id, order_id)` con una migración en ArchivumParfums-Database.
> - Junto con la paginación del issue 1, crear también uno en `orders (business_id, created_at DESC, id DESC)`.

---

## Pull request

**Rama:** `perf/paginar-pedidos-panel`, desde `main` (`a0a860c4`). Va desde un fork, porque no tenemos permiso de escritura.

**Título:** `perf(orders): page the owner orders in the database`

**Cuerpo:**

> Corrige el hallazgo «[Media] La lista de pedidos del panel lee todos los pedidos y pagina en PHP» (issue #N) de la auditoría de rendimiento de la Investigación 2.
>
> ## Qué cambia
>
> - Nuevo DTO `OrderPage` y nuevo método `OrderSearch::page()`, implementado en `EloquentOrderRepository` con `count()` y `offset()/limit()` en la base. Sigue la misma forma que `PostgresBottleReader::page()`.
> - `ListBusinessOrders` devuelve la página y `BusinessOrderController::index` ya no usa `array_slice`.
> - El contrato HTTP no cambia: los mismos `pagina`, `por_pagina`, `estado` y `meta`.
>
> ## Prueba
>
> La prueba nueva, *reads from the database only the page of owner orders it answers*, crea 12 pedidos y pide la página 2 de 5. Verifica el contenido, el orden, `meta.total` y `meta.last_page`, y que solo se carguen 5 `OrderModel`.
>
> - **Antes:** falla con `Failed asserting that 12 is identical to 5`.
> - **Después:** pasa.
>
> Además:
>
> - `tests/Feature/Sales/Orders`: 98 pruebas en verde.
> - Seguridad, pagos y arquitectura: 772 pruebas en verde.
> - Pint en verde.
> - Larastan en nivel 8, sin errores en los archivos tocados.
>
> ## Medición en una copia local con 3.015 pedidos
>
> | | Antes | Después |
> |---|---|---|
> | `panel/pedidos`, una petición | 854 ms | 36 ms |
> | p95 de la ruta con 10 usuarios | 1,23 s | 89 ms |
> | p95 de la ruta con 30 usuarios | 4,8 s | 241 ms |
> | Capacidad total con 30 usuarios | 52 peticiones/s | 91 peticiones/s |
>
> No toca `cuenta/pedidos` ni `cuenta/citas`, para que el PR siga siendo pequeño. El issue explica cómo hacerlo en esas dos rutas.

**Commit** (Conventional Commits, en inglés):

```
perf(orders): page the owner orders in the database

The owner order list loaded every order of the store with its lines and
sliced the page in PHP, so its time grew with the whole history. It now
counts and reads only the requested page in PostgreSQL.
```
