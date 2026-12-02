# Auditoría de rendimiento y costo: ArchivumParfums

Auditoría cruzada de la Investigación 2 (ISW-621), pista 3: Rendimiento y costo.

| Elemento | Información |
|---|---|
| Equipo auditor | Minisúper Teresita: Jania Hernández Dormuz y Karol Artavia |
| Equipo auditado | ArchivumParfums ([JAguilar4k/ArchivumParfums-Hexagonal](https://github.com/JAguilar4k/ArchivumParfums-Hexagonal)) |
| Versión auditada | Etiqueta `v-avance2`, commit `dd2f31c2`, del 17/11/2026 |
| Fecha de la auditoría | 1/12/2026 |
| Issues abiertos | [#361](https://github.com/JAguilar4k/ArchivumParfums-Hexagonal/issues/361), [#362](https://github.com/JAguilar4k/ArchivumParfums-Hexagonal/issues/362) y [#363](https://github.com/JAguilar4k/ArchivumParfums-Hexagonal/issues/363) |
| Pull request de corrección | [#364](https://github.com/JAguilar4k/ArchivumParfums-Hexagonal/pull/364) |
| Archivos para repetir las mediciones | `docs/auditoria-archivum/` |

## 1. Resumen

La API de ArchivumParfums está bien construida para su tamaño. En una copia local con 203 perfumes y 3.015 pedidos ficticios, todas las rutas de la vitrina responden en menos de 130 ms en el percentil 95 con 10 personas usándola a la vez, y ninguna lista tiene el problema N+1: la cantidad de consultas no crece con la cantidad de datos.

Encontramos tres hallazgos, ninguno crítico:

1. **Media.** La lista de pedidos del panel trae de la base de datos todos los pedidos de la tienda y después recorta la página en PHP. Con 3.015 pedidos, mostrar 15 tarda cerca de 1,6 s. Con 30 personas a la vez esa ruta llega a 5,2 s y frena a todas las demás.
2. **Media.** El recomendador con IA envía el catálogo completo al modelo en cada consulta. Con 200 perfumes son unos 20.400 tokens, cerca de US$7 por cada mil recomendaciones.
3. **Baja.** La tabla `order_lines` no tiene índice por pedido, así que cada lectura de las líneas de un pedido recorre la tabla completa.

Enviamos un pull request que corrige el hallazgo 1, con una prueba automatizada que falla antes del arreglo y pasa después. Con ese cambio, la lista de pedidos baja de 1,6 s a unos 70 ms, y con 30 personas la capacidad de la API sube de 48 a 83 peticiones por segundo.

**Recomendación principal:** aceptar el PR #364 y aplicar la misma paginación en la base de datos a las listas del cliente (`cuenta/pedidos` y `cuenta/citas`), que tienen el mismo patrón.

## 2. Alcance y método

### 2.1. Alcance

**Lo que se auditó.** La API `archivum-api-hexagonal` en la etiqueta `v-avance2`, en los cinco temas que pide la pista: percentil 95 bajo carga, consultas por petición y N+1, tamaño de las respuestas, índices y costo por cada mil peticiones.

**Lo que quedó fuera.**

- El despliegue público del equipo. Por las reglas de la investigación, la carga se ejecutó solo sobre una copia propia.
- El cliente web `archivum-web`, que no forma parte de la etiqueta.
- Las pasarelas de pago, WhatsApp y el proveedor de IA. No se llamó a ningún servicio de terceros: el costo de la IA se calculó con el tamaño del prompt, sin ejecutarlo.
- Los temas de seguridad y de preparación para producción, que corresponden a otras pistas.

### 2.2. Entorno y datos

La copia se levanta con Docker en la computadora del equipo auditor, con la carpeta `docs/auditoria-archivum/demo/`. La API se instaló con el instalador del propio proyecto (`php artisan archivum:install`) y se ejecuta como en producción: `APP_DEBUG=false`, configuración y rutas en caché, OPcache activado y 4 procesos de PHP. PostgreSQL registra cada consulta (`log_statement=all`) para poder contarlas.

Los datos de demostración traen solo 4 perfumes y ningún pedido, y con tan pocos datos los problemas de rendimiento no se notan. Por eso se agregaron datos ficticios: 196 perfumes con sus presentaciones, notas y botellas (`ampliar-datos.sql`), 45 pedidos y 18 citas creados por la API como lo haría una persona clienta (`generar-pedidos-citas.py`), y esos pedidos copiados hasta 3.015, con 12.060 líneas (`ampliar-pedidos.sql`).

![Figura 1. Copia local de ArchivumParfums: contenedores, versión auditada, versión de PHP y cantidad de datos.](auditoria-archivum/evidencias/02-entorno.png)

Los tiempos absolutos dependen de la máquina y del registro de consultas, así que son una referencia. Las comparaciones entre "antes" y "después" sí son válidas, porque se midieron en el mismo entorno y el mismo día.

**Herramientas.** `consultas.py` y `n-mas-1.py` cuentan las consultas de cada petición en el registro de PostgreSQL. k6 genera la carga con dos grupos a la vez durante 30 segundos: personas clientas en la vitrina (lista de perfumes, detalle, servicios y disponibilidad) y la dueña en el panel (pedidos, perfumes y botellas), en proporción de 5 a 1 (`carga.js`). Los índices se revisaron con `EXPLAIN ANALYZE`. Todas las capturas de este informe se tomaron con `demo/evidencias.bat`, que repite cada medición.

## 3. Lista de los puntos verificables

| ID | Punto verificable | Veredicto | Evidencia |
|---|---|---|---|
| P01 | Consultas por petición | Cumple | Figura 2 |
| P02 | Detección de N+1 | Cumple | Figura 3 |
| P03 | Percentil 95 bajo carga | Cumple parcialmente | Figuras 4 y 5 |
| P04 | Tamaño de las respuestas | Cumple | Figura 2 |
| P05 | Uso de índices | Cumple parcialmente | Figura 6 |
| P06 | Costo por cada mil peticiones: servidor | Cumple | Figura 5 |
| P07 | Costo por cada mil peticiones: IA | Cumple parcialmente | Figura 7 |

De los siete puntos, cuatro cumplen y tres cumplen parcialmente. De ellos salen tres hallazgos: dos de severidad media y uno de severidad baja.

## 4. Desarrollo y evidencia de los puntos verificables

### 4.1. P01: Consultas por petición

**Verificación:** se pidió cada ruta principal de la API una vez y se contaron las consultas SQL que llegaron a PostgreSQL por esa petición.

**Resultado:** cada petición hace entre 7 y 14 consultas. Cinco de ellas (columna `ctl`) se repiten en todas las rutas: la zona horaria, el `search_path`, el inicio de la transacción, el `set_config` con la tienda que activa la seguridad a nivel de fila, y el cierre. Es un costo razonable a cambio de aislar las tiendas en la base de datos. Las rutas públicas buscan la tienda dos veces, por el *slug* y por el *id*; es una consulta de menos de 1 ms y no se reporta como hallazgo.

![Figura 2. Consultas, tiempo y tamaño de cada ruta, una petición a la vez.](auditoria-archivum/evidencias/03-consultas-por-peticion.png)

**Archivo de referencia:** `docs/auditoria-archivum/consultas.py`.

**Veredicto:** Cumple.

### 4.2. P02: Detección de N+1

**Verificación:** se pidieron las listas de perfumes y de botellas con 5, 20 y 100 elementos por página. Si hubiera N+1, las consultas aumentarían con cada elemento.

**Resultado:** las consultas no cambian con el tamaño de la página: 10 en la vitrina, 13 o 14 en el panel de perfumes y 10 en botellas, ya sean 5 o 100 elementos. La diferencia de una consulta en el panel de perfumes no depende del tamaño de la página. Las relaciones (notas, etiquetas, presentaciones y líneas) se cargan con una sola consulta `IN (...)` por relación.

![Figura 3. Consultas por petición con 5, 20 y 100 elementos por página.](auditoria-archivum/evidencias/04-n-mas-1.png)

**Archivo de referencia:** `docs/auditoria-archivum/n-mas-1.py`.

**Veredicto:** Cumple.

### 4.3. P03: Percentil 95 bajo carga

**Verificación:** se ejecutó k6 durante 30 segundos con 10 personas en la vitrina y 2 en el panel, y después con 30 y 6.

**Resultado:** con 10 personas, el percentil 95 general fue de 116 ms, sin errores, y todas las rutas quedaron por debajo de 130 ms, excepto la lista de pedidos del panel, con 2,25 s. Con 30 personas el servidor llega a 47,7 peticiones por segundo; la lista de pedidos sube a 5,24 s y el percentil 95 general a 873 ms, porque esa sola ruta ocupa los procesos de PHP y hace esperar a la vitrina.

![Figura 4. Carga con 10 personas en la vitrina y 2 en el panel, sin el arreglo.](auditoria-archivum/evidencias/07-k6-10-usuarios-antes.png)

![Figura 5. Carga con 30 personas en la vitrina y 6 en el panel, sin el arreglo.](auditoria-archivum/evidencias/08-k6-30-usuarios-antes.png)

**Archivo de referencia:** `docs/auditoria-archivum/carga.js`.

**Veredicto:** Cumple parcialmente.

**Hallazgo asociado:** H-01, lista de pedidos del panel, severidad media.

**Recomendación:** paginar la lista de pedidos en la base de datos (PR #364).

### 4.4. P04: Tamaño de las respuestas

**Verificación:** se midió el tamaño de cada respuesta en la misma corrida de la figura 2 (columnas `bytes` y `elem`).

**Resultado:** las listas están paginadas y el máximo de `por_pagina` es 100, así que ninguna respuesta crece sin control. Una página de perfumes de la vitrina pesa 11 KB (20 perfumes), la del panel 16 KB, la de botellas 11 KB y la de pedidos 25 KB (15 pedidos con sus líneas). El problema de la lista de pedidos no está en lo que responde, sino en lo que lee de la base para responder eso.

**Archivo de referencia:** `docs/auditoria-archivum/consultas.py`.

**Veredicto:** Cumple.

### 4.5. P05: Uso de índices

**Verificación:** se revisaron los índices de las tablas que se leen en las listas y se ejecutó `EXPLAIN ANALYZE` sobre la lectura de las líneas de una página de pedidos.

**Resultado:** las citas tienen índices por tienda y fecha y una restricción de exclusión para los traslapes; los pedidos tienen índices por cliente y por estado. La excepción es `order_lines`: solo tiene índices en `id` y en `(id, business_id)`. Para devolver las 60 líneas de 15 pedidos, PostgreSQL recorre la tabla completa (*Seq Scan*) y descarta 12.000 filas.

![Figura 6. Índices de order_lines y plan de la consulta de las líneas de 15 pedidos.](auditoria-archivum/evidencias/05-explain-order-lines.png)

**Veredicto:** Cumple parcialmente.

**Hallazgo asociado:** H-03, `order_lines` sin índice por pedido, severidad baja.

**Recomendación:** crear un índice en `order_lines (business_id, order_id)`.

### 4.6. P06: Costo por cada mil peticiones del servidor

**Verificación:** se calculó el costo con la capacidad medida en la figura 5 y el precio del servidor que usa el equipo.

**Resultado:** el equipo despliega en un VPS-1 de OVHcloud (2 vCores, 4 GB de RAM, US$4,54 al mes). Con la capacidad medida de 47,7 peticiones por segundo, un mes de 30 días alcanza para unos 124 millones de peticiones, o sea US$0,00004 por cada mil si el servidor trabaja al máximo. Si trabaja en promedio al 10 %, el costo es de US$0,0004 por cada mil. Con el arreglo del PR la capacidad pasa a 82,8 peticiones por segundo y el costo baja casi a la mitad. En cualquier caso, el servidor es prácticamente gratis por petición.

**Veredicto:** Cumple.

### 4.7. P07: Costo por cada mil peticiones de la IA

**Verificación:** se armó el mismo prompt que usa el recomendador, con el catálogo de la copia, y se midió su tamaño sin enviarlo al proveedor.

**Resultado:** con 200 perfumes, el prompt mide 81.670 caracteres, unos 20.400 tokens. El modelo `gemini-3.5-flash-lite` cuesta US$0,30 por millón de tokens de entrada y US$2,50 por millón de salida. Con unos 400 tokens de respuesta, cada recomendación cuesta cerca de US$0,007, o sea US$7 por cada mil recomendaciones. Una sola recomendación cuesta lo mismo que unas 190.000 peticiones normales al servidor.

![Figura 7. Tamaño del prompt del recomendador con el catálogo de 200 perfumes.](auditoria-archivum/evidencias/06-tamano-del-prompt.png)

**Archivo de referencia:** `docs/auditoria-archivum/medir-prompt.php`.

**Veredicto:** Cumple parcialmente.

**Hallazgo asociado:** H-02, catálogo completo en el prompt, severidad media.

**Recomendación:** filtrar los candidatos antes de enviarlos al modelo.

## 5. Hallazgos

### 5.1. Resumen de los hallazgos

| ID | Hallazgo | Severidad | Punto | Issue |
|---|---|---|---|---|
| H-01 | La lista de pedidos del panel lee todos los pedidos y pagina en PHP | Media | P03 | [#361](https://github.com/JAguilar4k/ArchivumParfums-Hexagonal/issues/361) |
| H-02 | El recomendador envía el catálogo completo al modelo | Media | P07 | [#362](https://github.com/JAguilar4k/ArchivumParfums-Hexagonal/issues/362) |
| H-03 | `order_lines` no tiene índice por pedido | Baja | P05 | [#363](https://github.com/JAguilar4k/ArchivumParfums-Hexagonal/issues/363) |

### 5.2. H-01: La lista de pedidos del panel lee todos los pedidos y pagina en PHP

**Severidad:** Media. Degrada el servicio, pero no compromete datos ni cobros.

**Ubicación:** `GET /api/v1/panel/pedidos`. `EloquentOrderRepository::all()` ejecuta `->get()` sin `LIMIT`, con todas las líneas de cada pedido, y después `BusinessOrderController::index` recorta la página con `array_slice` y cuenta el total con `count()` en PHP. El mismo patrón está en `CustomerOrderController::index` (`cuenta/pedidos`) y en `CustomerAppointmentController::index` (`cuenta/citas`).

**Cómo reproducirlo:**

1. Levantar la copia con `demo/preparar.bat` (la primera vez tarda de 10 a 20 minutos).
2. Ejecutar `demo/antes.bat`, que inicia sesión como `duena@archivumparfums.test` y pide `GET /api/v1/panel/pedidos` tres veces.
3. Revisar la consulta de pedidos que quedó en el registro de PostgreSQL.

**Resultado obtenido:** cada petición tarda entre 1,56 y 1,61 s para devolver 15 de 3.015 pedidos, y la consulta termina en `order by ... desc` **sin `LIMIT`** (figura 8 de la sección 6).

**Impacto:** la respuesta siempre tiene 15 pedidos, pero el trabajo crece con todo el historial de la tienda: la base envía todos los pedidos y PHP construye un objeto por cada pedido y cada línea. Cada mes la pantalla principal de la dueña se vuelve más lenta, aunque no cambie lo que ve. Bajo carga, esa ruta ocupa los procesos de PHP y retrasa también a las personas clientas de la vitrina.

**Recomendación:** paginar en la base con `count()` y `offset()/limit()`, como ya lo hacen `PostgresBottleReader::page()` y `movements()` en el mismo proyecto. Para `cuenta/pedidos` y `cuenta/citas`, que juntan varias tiendas, hacer una sola consulta ordenada con `LIMIT` sobre las tiendas de la persona, o paginar por cursor.

**Reporte:** issue #361. **Corrección propuesta:** pull request #364.

### 5.3. H-02: El recomendador envía el catálogo completo al modelo en cada consulta

**Severidad:** Media. Afecta el costo y la calidad del servicio, no los datos.

**Ubicación:** `POST /api/v1/tiendas/{tienda}/recomendaciones`. `ShowcaseRecommendableCatalog::perfumes()` lee todos los perfumes visibles con `->get()`, sin límite, y `RecommendationAgent::instructions()` los convierte a JSON dentro del prompt.

**Cómo reproducirlo:** con la copia levantada, ejecutar `php artisan tinker --execute="require '/kit/medir-prompt.php';"` dentro del contenedor `api`. El archivo arma el mismo prompt que el agente y mide su tamaño, sin llamar al proveedor (figura 7).

**Resultado obtenido:** `perfumes=200 caracteres=81670 tokens_aprox=20417`.

**Impacto:** el costo y el tiempo de cada recomendación crecen con el catálogo, aunque la persona pida algo muy concreto: unos US$7 por cada mil recomendaciones solo en la entrada. En la capa gratuita de Gemini, un prompt grande agota la cuota más rápido, y entonces el sistema responde con su recomendador por reglas en lugar de la IA. El límite de 10 recomendaciones por minuto por IP evita el abuso, pero no reduce el costo del uso normal.

**Recomendación:** filtrar antes de enviar (por familia, notas o presupuesto si el texto los menciona) y mandar como máximo unos 40 candidatos, solo con los campos que el modelo usa. Registrar los tokens de cada respuesta para medir el costo real.

**Reporte:** issue #362. El equipo ya trabajaba en este cambio en su PR #358, abierto después de la etiqueta; lo reconocimos con un comentario en el issue.

### 5.4. H-03: `order_lines` no tiene índice por pedido

**Severidad:** Baja. Es una mejora recomendable que hoy no afecta el funcionamiento.

**Ubicación:** tabla `order_lines`. Su llave foránea es `(order_id, business_id)`, pero solo tiene índices en `id` y en `(id, business_id)`.

**Cómo reproducirlo:** ejecutar en `psql` el `EXPLAIN ANALYZE` de la figura 6.

**Resultado obtenido:** `Seq Scan on order_lines`, con `Rows Removed by Filter: 12000` para devolver 60 líneas.

**Impacto:** hoy tarda unos pocos milisegundos, pero el costo crece con el total de líneas de la tienda en cada lectura de un pedido: en el detalle, en las listas, en los cambios de estado y en el borrado en cascada desde `orders`.

**Recomendación:** agregar una migración con un índice en `order_lines (business_id, order_id)`. Junto con el arreglo de H-01, conviene también un índice en `orders (business_id, created_at DESC, id DESC)` para el orden de la lista.

**Reporte:** issue #363.

## 6. Prueba de concepto reproducible

### 6.1. Descripción

La prueba de concepto demuestra el hallazgo H-01: para mostrar 15 pedidos, la API trae de la base todos los pedidos de la tienda. Se ejecuta en vivo con la copia local y se repite con el arreglo del PR #364 para comparar.

### 6.2. Configuración del entorno

| Elemento | Configuración |
|---|---|
| Proyecto | ArchivumParfums, API `archivum-api-hexagonal` |
| Versión auditada | Etiqueta `v-avance2` |
| Ambiente | Copia local en Docker: PHP 8.4 y PostgreSQL 18 |
| Servidor | `http://localhost:8100` |
| `APP_DEBUG` | `false` |
| Datos | 203 perfumes, 3.015 pedidos y 12.060 líneas, todos ficticios |
| Usuario | `duena@archivumparfums.test` |
| Petición | `GET /api/v1/panel/pedidos` |

### 6.3. Pasos

1. `demo/preparar.bat`: descarga la versión auditada, la instala y carga los datos. Se hace una sola vez.
2. `demo/antes.bat`: pide la lista de pedidos con el código original y muestra la consulta registrada.
3. `demo/despues.bat`: aplica el arreglo del PR #364, reinicia la API y repite la misma petición.
4. `demo/volver.bat` deja la copia otra vez en `v-avance2`; `demo/apagar.bat` la detiene.

También se puede mostrar con Postman, importando `demo/demo-auditoria.postman_collection.json`: la primera petición inicia sesión y guarda el token, y la segunda pide la lista de pedidos.

### 6.4. Resultado

![Figura 8. Prueba de concepto sin el arreglo: unos 1,6 s por petición y la consulta sin LIMIT.](auditoria-archivum/evidencias/09-prueba-de-concepto-antes.png)

![Figura 9. La misma petición con el arreglo del PR #364: unos 70 ms y la consulta con LIMIT 15 OFFSET 0.](auditoria-archivum/evidencias/10-prueba-de-concepto-despues.png)

| Medida | Sin el arreglo | Con el arreglo |
|---|---|---|
| Tiempo de la petición | 1.555 a 1.607 ms | 68 a 77 ms |
| Pedidos en la respuesta | 15 de 3.015 | 15 de 3.015 |
| Consulta de pedidos | Sin `LIMIT` | Con `LIMIT 15 OFFSET 0` |
| p95 de la lista con 10 personas | 2,25 s | 159 ms |
| p95 de la lista con 30 personas | 5,24 s | 320 ms |
| p95 general con 30 personas | 873 ms | 303 ms |
| Capacidad con 30 personas | 47,7 peticiones por segundo | 82,8 peticiones por segundo |

![Figura 10. Carga con 10 personas en la vitrina y 2 en el panel, con el arreglo.](auditoria-archivum/evidencias/11-k6-10-usuarios-despues.png)

![Figura 11. Carga con 30 personas en la vitrina y 6 en el panel, con el arreglo.](auditoria-archivum/evidencias/12-k6-30-usuarios-despues.png)

## 7. Pull request de corrección

### 7.1. Descripción de la corrección

Se eligió el hallazgo H-01 porque es el que más afecta la capacidad del sistema. La corrección se hizo en una rama de nuestro fork, sin tocar las ramas del equipo auditado.

| Elemento | Información |
|---|---|
| Hallazgo corregido | H-01 (severidad media) |
| Issue asociado | #361 |
| Pull request | #364: *perf(orders): page the owner orders in the database* |
| Rama | `Jania02:perf/paginar-pedidos-panel` |
| Rama destino | `main` |
| Commit | `c2dc079` |
| Archivos modificados | 6 |
| Líneas | 58 agregadas y 8 eliminadas |
| Integración continua | Aprobada (CI/Quality y CI/Web) |
| Estado | Abierto, a la espera de la revisión del equipo |

### 7.2. Solución implementada

El PR corrige solo `panel/pedidos` y sigue la forma que el equipo ya usa para las botellas: el repositorio cuenta los pedidos y pide solo la página con `offset()` y `limit()`, el caso de uso devuelve esa página y el controlador ya no usa `array_slice`.

| Archivo | Cambio |
|---|---|
| `OrderSearch.php` | Método `page()` en el puerto de búsqueda |
| `OrderPage.php` | DTO nuevo con la página y el total |
| `EloquentOrderRepository.php` | `count()` y `offset()/limit()` en la base |
| `ListBusinessOrders.php` | El caso de uso devuelve la página |
| `BusinessOrderController.php` | Ya no recorta la página en PHP |
| `OrderEndpointsTest.php` | Prueba nueva que falla antes y pasa después |

### 7.3. Prueba automatizada

La prueba *reads from the database only the page of owner orders it answers* crea 12 pedidos y pide la página 2 de 5. Verifica el contenido y el orden de la página, `meta.total` y `meta.last_page`, y cuántos pedidos cargó Eloquent, contados con el evento `eloquent.retrieved`. Sin el arreglo falla porque carga los 12 pedidos; con el arreglo pasa porque carga solo 5. En el PR también pasan las 98 pruebas de `tests/Feature/Sales/Orders`, Pint y Larastan.

![Figura 12. La prueba nueva sin el arreglo: falla porque se cargaron 12 pedidos en lugar de 5.](auditoria-archivum/evidencias/13-prueba-automatizada-antes.png)

![Figura 13. La misma prueba con el arreglo: pasa.](auditoria-archivum/evidencias/14-prueba-automatizada-despues.png)

### 7.4. Publicación

Los tres issues y el pull request están publicados en el repositorio del equipo auditado. La integración continua del PR terminó en verde. El PR queda abierto para que el equipo decida si lo incorpora.

![Figura 14. Issues y pull request publicados en el repositorio auditado, con la integración continua aprobada.](auditoria-archivum/evidencias/01-github.png)

## 8. Recomendación al equipo

Aceptar el PR #364 y extender la misma paginación en base de datos a `cuenta/pedidos` y `cuenta/citas` antes de la entrega final. Es el único cambio que mueve la capacidad del sistema de forma medible: de 48 a 83 peticiones por segundo con 30 personas. Después, limitar el catálogo que se envía a la IA, porque ahí está casi todo el costo variable, y agregar el índice de `order_lines`.

También queremos reconocer lo que el sistema hace bien: las cargas con `with()` que evitan el N+1, la paginación en base de datos en la mayoría de las listas, el tope de `por_pagina` y la restricción de exclusión de las citas muestran que el equipo pensó en el rendimiento desde el diseño.
