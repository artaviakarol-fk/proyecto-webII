# Auditoría de rendimiento y costo · ArchivumParfums

Auditoría cruzada de la Investigación 2 (ISW-621), **pista 3: Rendimiento y costo**.

| | |
|---|---|
| Equipo auditor | Minisúper Teresita: Jania Hernández Dormuz y Karol Artavia |
| Equipo auditado | ArchivumParfums ([JAguilar4k/ArchivumParfums-Hexagonal](https://github.com/JAguilar4k/ArchivumParfums-Hexagonal)) |
| Versión auditada | Etiqueta `v-avance2`, commit `dd2f31c2`, del 17/11/2026 |
| Fecha de la auditoría | 1/12/2026 |
| Archivos para repetir las mediciones | [`docs/auditoria-archivum/`](auditoria-archivum/) |

## Resumen

La API de ArchivumParfums responde rápido y está bien construida para su tamaño. En la copia local, con unos 200 perfumes y 3.000 pedidos, casi todas las rutas responden en menos de 80 ms en el percentil 95 con 10 personas usándola a la vez. Ninguna ruta tiene el problema N+1: la cantidad de consultas no crece con la cantidad de datos.

Encontramos tres hallazgos reales, ninguno crítico:

1. **Media.** La lista de pedidos del panel lee de la base **todos** los pedidos de la tienda y después recorta la página en PHP. Con 3.000 pedidos, mostrar 15 tarda 854 ms en lugar de 40 ms. Con 30 personas conectadas, esa ruta llega a 4,8 s y frena a todas las demás: la capacidad del servidor baja de 91 a 52 peticiones por segundo.
2. **Media.** El recomendador con IA envía el catálogo completo al modelo en cada consulta. Con 200 perfumes son unos 20.000 tokens por recomendación, cerca de US$7 por cada mil recomendaciones. Eso es miles de veces más que el costo de servidor de una petición normal.
3. **Baja.** La tabla `order_lines` no tiene índice por pedido. Hoy no se nota, pero cada lectura de líneas recorre la tabla completa.

Enviamos un pull request que corrige el hallazgo 1, con una prueba que falla antes del arreglo y pasa después. Con ese cambio, el percentil 95 de la ruta baja de 1,23 s a 89 ms con 10 personas, y de 4,8 s a 241 ms con 30.

**Recomendación principal:** aplicar el PR y paginar también en la base de datos las listas del cliente (`cuenta/pedidos` y `cuenta/citas`), que tienen el mismo patrón.

## Alcance

**Lo que se auditó.** La API `archivum-api-hexagonal` en la etiqueta `v-avance2`. Se revisaron los cinco puntos que exige la pista:

- percentil 95 bajo carga;
- consultas por petición y detección de N+1;
- tamaño de las respuestas;
- uso de índices con `EXPLAIN`;
- costo por cada mil peticiones.

**Lo que quedó fuera.**

- El despliegue público del equipo. Por las reglas de la investigación, la carga se ejecutó solo sobre una copia propia.
- El cliente web: `archivum-web` no forma parte de la etiqueta.
- Las pasarelas de pago, WhatsApp y el proveedor de IA. No se llamó a ningún servicio de terceros: el costo de la IA se calculó con el tamaño del prompt, sin ejecutarlo.
- Los temas de seguridad y de preparación para producción, que corresponden a otras pistas.

**Corrección del PR.** El arreglo se preparó sobre `main` (commit `a0a860c4`) y no sobre la etiqueta, porque es ahí donde el equipo lo puede fusionar. El código afectado es el mismo en las dos versiones.

## Método

**Entorno.** Máquina Linux con 2 núcleos y 7 GB de RAM, PostgreSQL 18.7 y PHP 8.6. La API se instaló con su propio instalador (`php artisan archivum:install`) y se ejecutó así:

- con `APP_DEBUG=false` y la configuración y las rutas en caché;
- con OPcache activado;
- con el servidor integrado de PHP y 4 procesos en paralelo, en lugar de PHP-FPM.

Por eso, los tiempos absolutos son una referencia. Las comparaciones entre "antes" y "después" sí son válidas, porque se midieron en el mismo entorno.

**Datos.** Los datos de demostración traen solo 4 perfumes visibles y ningún pedido. Con tan pocos datos, el N+1 y la paginación en memoria no se notan, así que se agregaron datos ficticios en la copia local:

- 196 perfumes, cada uno con 3 presentaciones, notas, etiquetas y una botella abierta (`ampliar-datos.sql`);
- 45 pedidos y 16 citas creados **por la API**, como lo haría una persona clienta (`generar-pedidos-citas.py`);
- esos 45 pedidos copiados hasta 3.015, con 12.060 líneas, para simular unos meses de historial (`ampliar-pedidos.sql`).

**Herramientas.**

- **Consultas por petición:** se activó `log_statement=all` en PostgreSQL y se contaron las sentencias de cada petición, una petición a la vez (`consultas.py`). Esto no modifica el código del equipo.
- **Carga:** k6 con dos escenarios en paralelo durante 60 segundos (`carga.js`):
  - **vitrina:** una persona clienta que ve la lista de perfumes, un detalle, los servicios y la disponibilidad;
  - **panel:** la dueña revisando pedidos, perfumes y botellas.
  Se corrió con 10 y con 30 usuarios.
- **Índices:** `EXPLAIN ANALYZE` en PostgreSQL.

## Resultados por punto de la pista

### Consultas por petición y N+1: bien

Cada petición hace entre **7 y 13 consultas**. Cinco de ellas son fijas en todas las rutas:

- la zona horaria;
- el `search_path`;
- el inicio de la transacción;
- `set_config` con la tienda, que activa la seguridad a nivel de fila;
- el cierre de la transacción.

Es un costo razonable por tener el aislamiento entre tiendas en la base de datos.

**No hay N+1.** Las rutas que listan hacen las mismas consultas con 4 perfumes que con 203, y con 0 pedidos que con 3.015:

| Ruta | Con datos de demo | Con datos ampliados |
|---|---|---|
| Vitrina: lista de perfumes | 10 | 10 |
| Panel: perfumes | 13 | 13 |
| Panel: botellas | 11 | 10 |
| Panel: pedidos | 10 | 11 |
| Cliente: mis citas | 9 | 10 |

Las relaciones (notas, etiquetas, presentaciones y líneas de pedido) se cargan con una sola consulta `IN (...)` por relación.

Encontramos una duplicación menor: las rutas públicas buscan la tienda dos veces, primero por el *slug* y después por el *id*. Es una consulta extra de menos de 1 ms; no la reportamos como hallazgo.

### Percentil 95 bajo carga: bien, excepto la lista de pedidos del panel

Con 10 usuarios, el p95 general fue de **70 ms**, sin ningún error. Por ruta:

| Ruta | p95 |
|---|---|
| Vitrina: servicios | 44 ms |
| Vitrina: detalle | 58 ms |
| Vitrina: disponibilidad | 62 ms |
| Vitrina: perfumes | 75 ms |
| Panel: botellas | 47 ms |
| Panel: perfumes | 76 ms |
| **Panel: pedidos** | **1,23 s** |

Con 30 usuarios el servidor se satura en 52 peticiones por segundo. El p95 general sube a 559 ms y el de la lista de pedidos a 4,8 s. Esa sola ruta ocupa los procesos de PHP y hace esperar a todas las demás. Después del arreglo del PR, con 30 usuarios:

- la capacidad sube a **91 peticiones por segundo**;
- el p95 general baja a **211 ms**;
- el p95 de la lista de pedidos baja a **241 ms**;
- sigue sin haber errores.

El inicio de sesión tarda 270 ms porque usa bcrypt con 12 rondas. Es correcto que sea lento: así se frena la adivinación de contraseñas, y además tiene un límite de 10 intentos por minuto.

### Tamaño de las respuestas: bien

Las listas están paginadas y el máximo de `por_pagina` es 100, así que ninguna respuesta puede crecer sin control. Tamaños medidos:

| Ruta | Tamaño por elemento | Tamaño de la página |
|---|---|---|
| Vitrina: perfumes | ≈ 550 B | 11 KB (20 perfumes) |
| Panel: perfumes | ≈ 810 B | 16 KB (20 perfumes) |
| Panel: botellas | ≈ 540 B | 11 KB (20 botellas) |
| Panel: pedidos | ≈ 1,7 KB | 25 KB (15 pedidos de 4 líneas) |

El problema de la lista de pedidos no está en lo que responde, sino en lo que lee de la base para responder eso.

### Índices: bien, con una excepción

Las citas tienen índices por tienda y fecha, por tienda y cliente, y una restricción de exclusión para los traslapes. Los pedidos tienen índices por cliente y por estado y vencimiento. La excepción es `order_lines`, que no tiene índice por `order_id` (hallazgo 3).

### Costo por cada mil peticiones

**Servidor.** El equipo despliega en un VPS de OVHcloud. El VPS-1 tiene 2 vCores y 4 GB de RAM y cuesta US$4,54 al mes, una capacidad comparable con la máquina de la prueba.

- Con la capacidad medida de 52 peticiones por segundo, el costo es de US$0,00003 por cada mil peticiones si el servidor trabaja al máximo todo el mes.
- Si el servidor trabaja en promedio al 10 %, el costo sube a US$0,0003 por cada mil.
- Con el arreglo del PR, la capacidad pasa a 91 peticiones por segundo y el costo baja casi a la mitad.

En cualquier caso, el servidor es prácticamente gratis por petición.

**IA.** El recomendador usa `gemini-3.5-flash-lite`, que cuesta US$0,30 por millón de tokens de entrada y US$2,50 por millón de salida. Con 200 perfumes, el prompt mide 81.670 caracteres, unos 20.400 tokens; cada perfume aporta unos 100 tokens. Suponiendo unos 400 tokens de respuesta, cada recomendación cuesta cerca de US$0,007, o sea **US$7 por cada mil recomendaciones**.

Una sola recomendación cuesta lo mismo que unas 200.000 peticiones normales al servidor. Ahí está casi todo el costo variable del sistema (hallazgo 2).

## Hallazgos

### Hallazgo 1 · Media · La lista de pedidos del panel lee todos los pedidos y pagina en PHP

**Dónde.** `GET /api/v1/panel/pedidos`. El problema está en dos archivos:

- `BusinessOrderController::index` llama a `ListBusinessOrders`, que usa `EloquentOrderRepository::all()`. Ese método ejecuta `->get()` sin `LIMIT`, con todas las líneas de cada pedido.
- Después, el controlador recorta la página con `array_slice` y cuenta el total con `count()` en PHP.

El mismo patrón está en `CustomerOrderController::index` (`cuenta/pedidos`) y en `CustomerAppointmentController::index` (`cuenta/citas`).

**Cómo reproducirlo.**

1. Instalar la API con `archivum:install` y levantarla como se indica en "Método".
2. Crear unos pedidos por la API con `generar-pedidos-citas.py` y multiplicarlos con `ampliar-pedidos.sql` hasta tener unos 3.000.
3. Iniciar sesión como `duena@archivumparfums.test` con `POST /api/v1/sesiones`.
4. Pedir la primera página de pedidos:
   ```bash
   curl -s -o /dev/null -w "%{http_code} %{time_total}s %{size_download}B\n" \
     -H "Accept: application/json" -H "Authorization: Bearer $TOKEN" \
     http://127.0.0.1:8100/api/v1/panel/pedidos
   ```
5. Con `log_statement=all`, revisar en el registro de PostgreSQL la consulta de pedidos.

**Resultado obtenido (prueba de concepto).**

- **Respuesta:** `200 0.85s 24951B`, con 15 pedidos y `meta.total = 3015`.
- **Consulta registrada:**
  ```sql
  select "orders".*, "users"."name" as "customer_name", "businesses"."name" as "business_name"
  from "orders" inner join "customers" ... where ... and "orders"."business_id" = $1
  order by "orders"."created_at" desc, "orders"."id" desc
  ```
  Es decir, **sin `LIMIT`**. Después hay otra consulta que trae las 12.060 líneas de esos 3.015 pedidos.
- **Comparación:** con 45 pedidos, la misma página tarda 40 ms.

**Por qué es un problema.** La respuesta siempre tiene 15 pedidos, pero el trabajo crece con todo el historial de la tienda: la base envía todo y PHP construye un objeto de dominio por cada pedido y cada línea. Cada mes la pantalla principal de la dueña se vuelve más lenta, aunque no cambie nada en lo que ve. Bajo carga, la ruta ocupa los procesos de PHP y retrasa también a las personas clientas de la vitrina.

**Severidad: Media.** Degrada el servicio, pero no compromete datos ni cobros.

**Recomendación.**

- Paginar en la base con `count()` y `offset()`/`limit()`, igual que ya lo hacen `PostgresBottleReader::page()` y `movements()` en el mismo proyecto. Es lo que hace el PR enviado.
- Para `cuenta/pedidos` y `cuenta/citas`, que juntan varias tiendas, hacer una sola consulta ordenada con `LIMIT` sobre las tiendas de la persona, o paginar por cursor.

### Hallazgo 2 · Media · El recomendador envía el catálogo completo al modelo en cada consulta

**Dónde.** `POST /api/v1/tiendas/{tienda}/recomendaciones`.

- `ShowcaseRecommendableCatalog::perfumes()` lee todos los perfumes visibles con `->get()`, sin límite.
- `RecommendationAgent::instructions()` los convierte a JSON dentro del prompt.

**Cómo reproducirlo, sin llamar al proveedor.**

1. Con los datos ampliados (200 perfumes visibles), ejecutar `php artisan tinker --execute="require 'medir-prompt.php';"`.
2. Ese archivo arma el mismo prompt que el agente, con el catálogo de la tienda, y mide su tamaño.

**Resultado obtenido.** `perfumes=200 caracteres=81670 tokens_aprox=20417`.

**Por qué es un problema.** El costo y el tiempo de cada recomendación crecen con el tamaño del catálogo, aunque la persona pida algo muy concreto. Con 200 perfumes son unos US$7 por cada mil recomendaciones solo en entrada. Además, en la capa gratuita de Gemini, un prompt grande agota la cuota más rápido. Cuando se agota, el sistema responde con su recomendador por reglas (R50) en lugar de la IA.

**Severidad: Media.** Afecta el costo y la calidad del servicio, no los datos. El límite de 10 recomendaciones por minuto por IP evita que el costo se dispare por abuso, pero no lo reduce para el uso normal.

**Recomendación.**

- Filtrar antes de enviar: por familia, notas o presupuesto si el texto los menciona, y mandar como máximo unos 40 candidatos.
- Mandar al modelo solo los campos que usa.
- Registrar en el log los tokens de cada respuesta, para medir el costo real.

### Hallazgo 3 · Baja · `order_lines` no tiene índice por pedido

**Dónde.** Tabla `order_lines`. Su llave foránea es `(order_id, business_id)`, pero solo tiene índices en `id` y en `(id, business_id)`.

**Cómo reproducirlo.** Ejecutar en `psql`:

```sql
EXPLAIN ANALYZE
SELECT * FROM order_lines
WHERE business_id = '<tienda>' AND order_id IN (<15 ids>);
```

**Resultado obtenido.** `Seq Scan on order_lines ... rows=60 ... Rows Removed by Filter: 12000`. Para devolver 60 líneas recorre 12.060 filas, en 0,9 ms.

**Por qué es un problema.** Hoy no se nota, pero el costo crece con el total de líneas de la tienda en cada lectura de un pedido: en el detalle, en las listas y en los cambios de estado. Afecta también el borrado en cascada desde `orders`.

**Severidad: Baja.** Es una mejora recomendable que hoy no afecta el funcionamiento.

**Recomendación.** Agregar una migración en el submódulo de base de datos con un índice en `order_lines (business_id, order_id)`. Con el arreglo del hallazgo 1, conviene agregar también un índice en `orders (business_id, created_at DESC, id DESC)` para el orden de la lista.

## Pull request de corrección

El PR corrige solo el hallazgo 1, en `panel/pedidos`. Siguió la forma que el equipo ya usa para las botellas:

- un DTO `OrderPage` en `Application/DTOs`;
- el método `page()` en el puerto `OrderSearch` y en `EloquentOrderRepository`, con `count()` y `offset()/limit()` en la base;
- el caso de uso `ListBusinessOrders` devuelve la página;
- el controlador ya no usa `array_slice`.

La prueba nueva, *reads from the database only the page of owner orders it answers*, crea 12 pedidos y pide la página 2 de 5. Verifica tres cosas:

- el contenido y el orden de la página;
- `meta.total` y `meta.last_page`;
- cuántos `OrderModel` se cargaron, contados con el evento `eloquent.retrieved`.

**Antes del arreglo** falla con `Failed asserting that 12 is identical to 5`. **Después** pasa. También pasan:

- las 98 pruebas de `tests/Feature/Sales/Orders`;
- 772 pruebas de seguridad, pagos y arquitectura;
- Pint;
- Larastan en nivel 8 sobre los archivos tocados.

## Recomendación al equipo

Aplicar el PR y extender la misma paginación en base de datos a `cuenta/pedidos` y `cuenta/citas` antes de la entrega final. Es el único cambio que mueve la capacidad del sistema de forma medible: de 52 a 91 peticiones por segundo en la misma máquina.

Después, limitar el catálogo que se envía a la IA, porque es donde está casi todo el costo variable.

Fuera de esta pista, queremos reconocer lo que el sistema hace bien. Las cargas con `with()`, la paginación en base de datos en la mayoría de las listas, el tope de `por_pagina` y la restricción de exclusión de las citas muestran que el equipo pensó en el rendimiento desde el diseño.
